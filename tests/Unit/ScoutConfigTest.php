<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ScoutConfigTest extends TestCase
{
    protected function tearDown(): void
    {
        // Blank again, as phpunit.xml sets it. Unset, the tests after this one would load the real value from .env.
        $this->meta('');
        parent::tearDown();
    }

    public function test_ad_account_ids_are_split_on_commas_and_trimmed(): void
    {
        $this->assertSame(['act_111', 'act_222'], $this->meta(' act_111, act_222 ,,')['ad_account_ids']);
    }

    public function test_no_ad_account_ids_gives_an_empty_list(): void
    {
        $this->assertSame([], $this->meta('')['ad_account_ids']);
    }

    private function meta(string $accountIds): array
    {
        putenv("META_AD_ACCOUNT_IDS={$accountIds}");
        $_ENV['META_AD_ACCOUNT_IDS'] = $_SERVER['META_AD_ACCOUNT_IDS'] = $accountIds;

        return (require __DIR__.'/../../config/scout.php')['meta'];
    }
}
