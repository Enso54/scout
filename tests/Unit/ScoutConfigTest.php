<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ScoutConfigTest extends TestCase
{
    protected function tearDown(): void
    {
        // Blank again, as phpunit.xml sets it. Unset, the tests after this one would load the real value from .env.
        $this->meta('');
        $this->google('');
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

    public function test_google_customer_ids_lose_their_dashes_and_the_version_has_a_default(): void
    {
        $google = $this->google('493-182-3592, 1234567890');
        $this->assertSame(['4931823592', '1234567890'], $google['ad_account_ids']);
        $this->assertSame(['v26', 2000], [$google['api_version'], $google['daily_cap']]);
    }

    private function google(string $customerIds): array
    {
        putenv("GOOGLE_ADS_CUSTOMER_IDS={$customerIds}");
        $_ENV['GOOGLE_ADS_CUSTOMER_IDS'] = $_SERVER['GOOGLE_ADS_CUSTOMER_IDS'] = $customerIds;

        return (require __DIR__.'/../../config/scout.php')['google'];
    }

    private function meta(string $accountIds): array
    {
        putenv("META_AD_ACCOUNT_IDS={$accountIds}");
        $_ENV['META_AD_ACCOUNT_IDS'] = $_SERVER['META_AD_ACCOUNT_IDS'] = $accountIds;

        return (require __DIR__.'/../../config/scout.php')['meta'];
    }
}
