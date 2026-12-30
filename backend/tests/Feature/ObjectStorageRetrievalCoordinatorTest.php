<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Storage\ObjectStorageAccessAuthorizer;
use App\Application\Storage\ObjectStorageAccessRequest;
use App\Application\Storage\ObjectStorageAdapter;
use App\Application\Storage\ObjectStorageAdapterDefinition;
use App\Application\Storage\ObjectStorageCapability;
use App\Application\Storage\ObjectStorageCapabilityGuard;
use App\Application\Storage\ObjectStorageOperationResult;
use App\Application\Storage\ObjectStorageOperationState;
use App\Application\Storage\ObjectStoragePutRequest;
use App\Application\Storage\ObjectStorageReference;
use App\Application\Storage\ObjectStorageRetrievalCoordinator;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ObjectStorageRetrievalCoordinatorTest extends TestCase
{
    public function test_committed_retrieval_requires_authority_and_declared_capabilities(): void
    {
        $reference = ObjectStorageReference::fromStrings('main.portal', 'object:01JRETRIEVE');
        $adapter = new RetrievalAdapter(new ObjectStorageOperationResult(
            ObjectStorageOperationState::Committed,
            $reference,
            CanonicalIdentifier::generate(),
            'version:01JRETRIEVE',
            'evidence:01JRETRIEVE',
        ));
        $authorized = false;
        $coordinator = new ObjectStorageRetrievalCoordinator(
            $adapter,
            new class($authorized) implements ObjectStorageAccessAuthorizer
            {
                public function __construct(private bool &$authorized) {}

                public function authorize(ObjectStorageAccessRequest $request): void
                {
                    $this->authorized = true;
                }
            },
            new ObjectStorageCapabilityGuard,
        );

        $result = $coordinator->retrieve($this->request($reference));

        self::assertTrue($authorized);
        self::assertSame(ObjectStorageOperationState::Committed, $result->state);
        self::assertSame(1, $adapter->inspectCalls);
        self::assertSame(0, $adapter->reconcileCalls);
    }

    public function test_uncertain_retrieval_is_reconciled_before_success(): void
    {
        $reference = ObjectStorageReference::fromStrings('main.portal', 'object:01JRETRIEVE');
        $adapter = new RetrievalAdapter(
            new ObjectStorageOperationResult(ObjectStorageOperationState::Uncertain, $reference, CanonicalIdentifier::generate()),
            new ObjectStorageOperationResult(
                ObjectStorageOperationState::Committed,
                $reference,
                CanonicalIdentifier::generate(),
                'version:01JRETRIEVE',
                'evidence:01JRETRIEVE',
            ),
        );
        $coordinator = $this->coordinator($adapter);

        $result = $coordinator->retrieve($this->request($reference));

        self::assertSame(ObjectStorageOperationState::Committed, $result->state);
        self::assertSame(1, $adapter->inspectCalls);
        self::assertSame(1, $adapter->reconcileCalls);
    }

    public function test_uncertain_retrieval_that_remains_uncertain_is_rejected(): void
    {
        $reference = ObjectStorageReference::fromStrings('main.portal', 'object:01JRETRIEVE');
        $coordinator = $this->coordinator(new RetrievalAdapter(
            new ObjectStorageOperationResult(ObjectStorageOperationState::Uncertain, $reference, CanonicalIdentifier::generate()),
        ));

        $this->expectExceptionMessage('Object storage retrieval unavailable.');

        $coordinator->retrieve($this->request($reference));
    }

    public function test_noncommitted_retrieval_is_rejected(): void
    {
        $reference = ObjectStorageReference::fromStrings('main.portal', 'object:01JRETRIEVE');
        $coordinator = $this->coordinator(new RetrievalAdapter(
            new ObjectStorageOperationResult(ObjectStorageOperationState::NotFound, $reference, CanonicalIdentifier::generate()),
        ));

        $this->expectExceptionMessage('Object storage retrieval unavailable.');

        $coordinator->retrieve($this->request($reference));
    }

    public function test_provider_result_for_another_reference_is_rejected(): void
    {
        $requested = ObjectStorageReference::fromStrings('main.portal', 'object:01JRETRIEVE');
        $returned = ObjectStorageReference::fromStrings('main.portal', 'object:01OTHER');
        $coordinator = $this->coordinator(new RetrievalAdapter(
            new ObjectStorageOperationResult(ObjectStorageOperationState::Committed, $returned, CanonicalIdentifier::generate()),
        ));

        $this->expectExceptionMessage('Object storage retrieval reference mismatch.');

        $coordinator->retrieve($this->request($requested));
    }

    public function test_missing_adapter_capability_blocks_before_inspection(): void
    {
        $reference = ObjectStorageReference::fromStrings('main.portal', 'object:01JRETRIEVE');
        $adapter = new RetrievalAdapter(
            new ObjectStorageOperationResult(ObjectStorageOperationState::Committed, $reference, CanonicalIdentifier::generate()),
            capabilities: [ObjectStorageCapability::Retrieve, ObjectStorageCapability::Integrity],
        );

        $this->expectExceptionMessage('Required object storage capability unavailable.');

        $this->coordinator($adapter)->retrieve($this->request($reference));
        self::assertSame(0, $adapter->inspectCalls);
    }

    private function coordinator(RetrievalAdapter $adapter): ObjectStorageRetrievalCoordinator
    {
        return new ObjectStorageRetrievalCoordinator(
            $adapter,
            new class implements ObjectStorageAccessAuthorizer
            {
                public function authorize(ObjectStorageAccessRequest $request): void {}
            },
            new ObjectStorageCapabilityGuard,
        );
    }

    private function request(ObjectStorageReference $reference): ObjectStorageAccessRequest
    {
        return new ObjectStorageAccessRequest(
            $reference,
            CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(),
            'storage.retrieve',
        );
    }
}

final class RetrievalAdapter implements ObjectStorageAdapter
{
    public int $inspectCalls = 0;

    public int $reconcileCalls = 0;

    /** @param list<ObjectStorageCapability>|null $capabilities */
    public function __construct(
        private readonly ObjectStorageOperationResult $inspection,
        private readonly ?ObjectStorageOperationResult $reconciliation = null,
        ?array $capabilities = null,
    ) {
        $this->definition = new ObjectStorageAdapterDefinition(
            'test.retrieval',
            1,
            $capabilities ?? [
                ObjectStorageCapability::Retrieve,
                ObjectStorageCapability::Integrity,
                ObjectStorageCapability::OutcomeReconciliation,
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
        throw new InvalidArgumentException('Not used by retrieval test adapter.');
    }

    public function inspect(ObjectStorageReference $reference): ObjectStorageOperationResult
    {
        $this->inspectCalls++;

        return $this->inspection;
    }

    public function reconcile(ObjectStorageReference $reference): ObjectStorageOperationResult
    {
        $this->reconcileCalls++;

        return $this->reconciliation ?? $this->inspection;
    }

    public function remove(ObjectStorageReference $reference): ObjectStorageOperationResult
    {
        throw new InvalidArgumentException('Not used by retrieval test adapter.');
    }
}
