<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Storage\ObjectStorageAccessAuthorizer;
use App\Application\Storage\ObjectStorageAccessRequest;
use App\Application\Storage\ObjectStorageAdapter;
use App\Application\Storage\ObjectStorageAdapterDefinition;
use App\Application\Storage\ObjectStorageCapability;
use App\Application\Storage\ObjectStorageCapabilityGuard;
use App\Application\Storage\ObjectStorageContentScanner;
use App\Application\Storage\ObjectStorageContentScanResult;
use App\Application\Storage\ObjectStorageContentScanState;
use App\Application\Storage\ObjectStorageFileName;
use App\Application\Storage\ObjectStorageObjectKind;
use App\Application\Storage\ObjectStorageOperationResult;
use App\Application\Storage\ObjectStorageOperationState;
use App\Application\Storage\ObjectStoragePutCoordinator;
use App\Application\Storage\ObjectStoragePutRequest;
use App\Application\Storage\ObjectStorageReference;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ObjectStoragePutCoordinatorTest extends TestCase
{
    public function test_put_requires_a_passed_scan_before_calling_the_adapter(): void
    {
        $reference = $this->reference();
        $adapter = new PutAdapter($this->operationResult(ObjectStorageOperationState::Committed, $reference));
        $scanner = new PutScanner(new ObjectStorageContentScanResult(
            ObjectStorageContentScanState::Rejected,
            'scan:01JPUT',
            'malware_detected',
        ));

        $this->expectExceptionMessage('Object storage content validation unavailable.');

        $this->coordinator($adapter, $scanner)->put(
            $this->accessRequest($reference),
            $this->request($reference),
            ObjectStorageFileName::fromString('invoice.pdf'),
            'application/pdf',
        );
        self::assertSame(0, $adapter->putCalls);
        self::assertSame(1, $scanner->scanCalls);
    }

    public function test_committed_put_returns_only_after_authorization_scan_and_capability_checks(): void
    {
        $reference = $this->reference();
        $adapter = new PutAdapter($this->operationResult(ObjectStorageOperationState::Committed, $reference));
        $scanner = new PutScanner($this->passedScan());
        $coordinator = $this->coordinator($adapter, $scanner);

        $result = $coordinator->put(
            $this->accessRequest($reference),
            $this->request($reference),
            ObjectStorageFileName::fromString('invoice.pdf'),
            'application/pdf',
        );

        self::assertSame(ObjectStorageOperationState::Committed, $result->state);
        self::assertSame(1, $adapter->putCalls);
        self::assertSame(1, $scanner->scanCalls);
    }

    public function test_uncertain_put_is_reconciled_before_success(): void
    {
        $reference = $this->reference();
        $adapter = new PutAdapter(
            $this->operationResult(ObjectStorageOperationState::Uncertain, $reference),
            $this->operationResult(ObjectStorageOperationState::Committed, $reference),
        );

        $result = $this->coordinator($adapter, new PutScanner($this->passedScan()))->put(
            $this->accessRequest($reference),
            $this->request($reference),
            ObjectStorageFileName::fromString('invoice.pdf'),
            'application/pdf',
        );

        self::assertSame(ObjectStorageOperationState::Committed, $result->state);
        self::assertSame(1, $adapter->reconcileCalls);
    }

    public function test_unresolved_put_outcome_is_rejected(): void
    {
        $reference = $this->reference();
        $adapter = new PutAdapter($this->operationResult(ObjectStorageOperationState::Uncertain, $reference));

        $this->expectExceptionMessage('Object storage write unavailable.');

        $this->coordinator($adapter, new PutScanner($this->passedScan()))->put(
            $this->accessRequest($reference),
            $this->request($reference),
            ObjectStorageFileName::fromString('invoice.pdf'),
            'application/pdf',
        );
    }

    public function test_archive_put_requires_retention_and_lifecycle_capabilities(): void
    {
        $reference = $this->reference();
        $adapter = new PutAdapter(
            $this->operationResult(ObjectStorageOperationState::Committed, $reference),
            capabilities: [
                ObjectStorageCapability::Create,
                ObjectStorageCapability::Integrity,
                ObjectStorageCapability::OutcomeReconciliation,
            ],
        );

        $this->expectExceptionMessage('Required object storage capability unavailable.');

        $this->coordinator($adapter, new PutScanner($this->passedScan()))->put(
            $this->accessRequest($reference),
            $this->request($reference, ObjectStorageObjectKind::Archive),
            ObjectStorageFileName::fromString('archive.pdf'),
            'application/pdf',
        );
    }

    public function test_access_and_put_references_must_match(): void
    {
        $requested = $this->reference('object:01JPUT');
        $other = $this->reference('object:01OTHER');
        $adapter = new PutAdapter($this->operationResult(ObjectStorageOperationState::Committed, $requested));

        $this->expectExceptionMessage('Object storage write reference mismatch.');

        $this->coordinator($adapter, new PutScanner($this->passedScan()))->put(
            $this->accessRequest($requested),
            $this->request($other),
            ObjectStorageFileName::fromString('invoice.pdf'),
            'application/pdf',
        );
    }

    private function coordinator(PutAdapter $adapter, PutScanner $scanner): ObjectStoragePutCoordinator
    {
        return new ObjectStoragePutCoordinator(
            $adapter,
            new class implements ObjectStorageAccessAuthorizer
            {
                public function authorize(ObjectStorageAccessRequest $request): void {}
            },
            $scanner,
            new ObjectStorageCapabilityGuard,
        );
    }

    private function accessRequest(ObjectStorageReference $reference): ObjectStorageAccessRequest
    {
        return new ObjectStorageAccessRequest(
            $reference,
            CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(),
            'storage.create',
        );
    }

    private function request(
        ObjectStorageReference $reference,
        ObjectStorageObjectKind $kind = ObjectStorageObjectKind::Original,
    ): ObjectStoragePutRequest {
        return new ObjectStoragePutRequest(
            $reference,
            $kind,
            128,
            str_repeat('a', 64),
            'object.v1',
            false,
        );
    }

    private function reference(string $stableId = 'object:01JPUT'): ObjectStorageReference
    {
        return ObjectStorageReference::fromStrings('main.portal', $stableId);
    }

    private function passedScan(): ObjectStorageContentScanResult
    {
        return new ObjectStorageContentScanResult(ObjectStorageContentScanState::Passed, 'scan:01JPUT', 'clean');
    }

    private function operationResult(ObjectStorageOperationState $state, ObjectStorageReference $reference): ObjectStorageOperationResult
    {
        return new ObjectStorageOperationResult($state, $reference, CanonicalIdentifier::generate());
    }
}

final class PutScanner implements ObjectStorageContentScanner
{
    public int $scanCalls = 0;

    public function __construct(private readonly ObjectStorageContentScanResult $result) {}

    public function scan(
        ObjectStorageReference $reference,
        ObjectStorageFileName $fileName,
        string $declaredMediaType,
        int $contentLength,
        string $sha256,
    ): ObjectStorageContentScanResult {
        $this->scanCalls++;

        return $this->result;
    }
}

final class PutAdapter implements ObjectStorageAdapter
{
    public int $putCalls = 0;

    public int $reconcileCalls = 0;

    /** @param list<ObjectStorageCapability>|null $capabilities */
    public function __construct(
        private readonly ObjectStorageOperationResult $putResult,
        private readonly ?ObjectStorageOperationResult $reconciliation = null,
        ?array $capabilities = null,
    ) {
        $this->definition = new ObjectStorageAdapterDefinition(
            'test.put',
            1,
            $capabilities ?? [
                ObjectStorageCapability::Create,
                ObjectStorageCapability::Integrity,
                ObjectStorageCapability::OutcomeReconciliation,
                ObjectStorageCapability::LifecycleRestrictions,
                ObjectStorageCapability::RetentionHold,
            ],
        );
    }

    private readonly ObjectStorageAdapterDefinition $definition;

    public function definition(): ObjectStorageAdapterDefinition
    {
        return $this->definition;
    }

    public function put(ObjectStoragePutRequest $request): ObjectStorageOperationResult
    {
        $this->putCalls++;

        return $this->putResult;
    }

    public function inspect(ObjectStorageReference $reference): ObjectStorageOperationResult
    {
        throw new InvalidArgumentException('Not used by put test adapter.');
    }

    public function reconcile(ObjectStorageReference $reference): ObjectStorageOperationResult
    {
        $this->reconcileCalls++;

        return $this->reconciliation ?? $this->putResult;
    }

    public function remove(ObjectStorageReference $reference): ObjectStorageOperationResult
    {
        throw new InvalidArgumentException('Not used by put test adapter.');
    }
}
