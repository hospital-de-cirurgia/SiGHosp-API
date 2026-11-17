<?php

namespace Tests\Feature;

use Tests\TestCase;

class AppReleaseTest extends TestCase
{
    public function test_android_release_is_public(): void
    {
        config([
            'app_release.android.min_version_code' => 9,
            'app_release.android.latest_version_code' => 10,
            'app_release.android.url' => 'https://example.com/sighosp.apk',
            'app_release.android.message' => 'Atualize o SIGHosp.',
        ]);

        $this->getJson('/api/v1/app/release?platform=android')
            ->assertOk()
            ->assertJsonPath('data.platform', 'android')
            ->assertJsonPath('data.min_version_code', 9)
            ->assertJsonPath('data.latest_version_code', 10)
            ->assertJsonPath('data.url', 'https://example.com/sighosp.apk')
            ->assertJsonPath('data.message', 'Atualize o SIGHosp.');
    }

    public function test_latest_version_is_never_below_the_minimum(): void
    {
        config([
            'app_release.android.min_version_code' => 12,
            'app_release.android.latest_version_code' => 4,
            'app_release.android.url' => '',
            'app_release.android.message' => '',
        ]);

        $this->getJson('/api/v1/app/release')
            ->assertOk()
            ->assertJsonPath('data.min_version_code', 12)
            ->assertJsonPath('data.latest_version_code', 12)
            ->assertJsonPath('data.url', null)
            ->assertJsonPath('data.message', null);
    }
}
