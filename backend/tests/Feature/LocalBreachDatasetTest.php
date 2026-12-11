<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Security\HibpBreachChecker;
use App\Application\Security\LocalBreachDataset;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class LocalBreachDatasetTest extends TestCase
{
    private const PASSWORD = 'Synthetic-Breach-Range-99';

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/cbms-range-'.bin2hex(random_bytes(12));
        mkdir($this->directory, 0700);
        $this->freezeTime();
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    public function test_qualified_local_range_is_used_only_when_primary_is_unavailable(): void
    {
        $digest = strtoupper(sha1(self::PASSWORD));
        $url = 'https://api.pwnedpasswords.com/range/'.substr($digest, 0, 5);
        $dataset = $this->dataset(substr($digest, 5).":2\n");
        Http::fake([$url => Http::sequence()->push(str_repeat('A', 35).':0')->push('', 503)]);
        $checker = new HibpBreachChecker($dataset);

        $this->assertFalse($checker->isBreached(self::PASSWORD));
        $this->assertTrue($checker->isBreached(self::PASSWORD));
    }

    public function test_signed_local_range_can_prove_absence_and_tampering_fails_closed(): void
    {
        $dataset = $this->dataset(str_repeat('A', 35).":1\n");
        $prefix = substr(strtoupper(sha1(self::PASSWORD)), 0, 5);
        Http::fake(['https://api.pwnedpasswords.com/range/'.$prefix => Http::response('', 503)]);
        $checker = new HibpBreachChecker($dataset);
        $this->assertFalse($checker->isBreached(self::PASSWORD));
        file_put_contents($this->directory.'/'.$prefix.'.txt', '');

        $this->expectException(RuntimeException::class);
        $checker->isBreached(self::PASSWORD);
    }

    public function test_expiry_and_wrong_signer_cannot_confirm_absence(): void
    {
        $dataset = $this->dataset(str_repeat('A', 35).":1\n", expiryOffset: 1);
        $this->assertFalse($dataset->isBreached(self::PASSWORD));
        $untrustedKey = sodium_crypto_sign_publickey(sodium_crypto_sign_keypair());
        $this->assertUnavailable(new LocalBreachDataset($this->directory, $untrustedKey, 600));
        $this->travel(1)->seconds();

        $this->assertUnavailable($dataset);
    }

    public function test_missing_overage_and_duplicate_ranges_fail_closed(): void
    {
        $dataset = $this->dataset(str_repeat('A', 35).":1\n".str_repeat('A', 35).":0\n");
        $this->assertUnavailable($dataset);

        $dataset = $this->dataset('', issueOffset: -601);
        $this->assertUnavailable($dataset);

        $prefix = substr(strtoupper(sha1(self::PASSWORD)), 0, 5);
        unlink($this->directory.'/'.$prefix.'.manifest');
        $this->assertUnavailable($dataset);
    }

    private function assertUnavailable(LocalBreachDataset $dataset): void
    {
        try {
            $dataset->isBreached(self::PASSWORD);
            $this->fail('Unqualified range was accepted.');
        } catch (RuntimeException $error) {
            $this->assertSame('Local breach range unavailable.', $error->getMessage());
        }
    }

    private function dataset(string $body, int $issueOffset = -10, int $expiryOffset = 60): LocalBreachDataset
    {
        $keys = sodium_crypto_sign_keypair();
        $prefix = substr(strtoupper(sha1(self::PASSWORD)), 0, 5);
        $at = now()->getTimestamp();
        $manifest = "CBMS-BREACH-RANGE-V1\n".$prefix."\n".hash('sha256', $body)."\n".($at + $issueOffset)."\n".($at + $expiryOffset)."\n";
        file_put_contents($this->directory.'/'.$prefix.'.manifest', $manifest);
        file_put_contents($this->directory.'/'.$prefix.'.sig', sodium_crypto_sign_detached($manifest, sodium_crypto_sign_secretkey($keys)));
        file_put_contents($this->directory.'/'.$prefix.'.txt', $body);

        return new LocalBreachDataset($this->directory, sodium_crypto_sign_publickey($keys), 600);
    }
}
