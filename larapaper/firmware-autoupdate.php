<?php

// Point every TRMNL device at the newest firmware LaraPaper knows for its model, as the UI's
// Devices > Update Firmware action does with "download" ticked. Run by
// larapaper-firmware-autoupdate.service, which pipes this file to `php` inside the larapaper
// container. Prints one line per device; exits non-zero when a download fails or anything throws.

declare(strict_types=1);

use App\Enums\FirmwareModel;
use App\Jobs\FirmwareDownloadJob;
use App\Models\Device;
use App\Models\Firmware;
use Illuminate\Contracts\Console\Kernel;

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$failed = false;

foreach (Device::query()->with('deviceModel')->orderBy('id')->get() as $device) {
    $name = $device->name ?? ('device ' . $device->id);
    $model = FirmwareModel::forDevice($device);
    $current = $device->last_firmware_version;
    $firmware = Firmware::getLatest($model);

    if ($firmware === null) {
        echo "{$name}: skipped (no firmware known for model {$model->value})\n";
        continue;
    }

    $latest = $firmware->version_tag;

    if ($device->update_firmware_id !== null) {
        echo "{$name}: skipped (an update is already assigned, firmware id {$device->update_firmware_id})\n";
        continue;
    }

    if ($current === null || $current === '') {
        echo "{$name}: skipped (current version unknown, device has not reported one)\n";
        continue;
    }

    if ($current === $latest) {
        echo "{$name}: up to date ({$current})\n";
        continue;
    }

    if (version_compare($latest, $current, '<=')) {
        echo "{$name}: skipped (device {$current} is not older than latest {$latest}; never downgrade)\n";
        continue;
    }

    // The IoT VLAN cannot reach TRMNL's CDN, so the device must fetch the binary from LaraPaper.
    if ($firmware->needsDownload()) {
        FirmwareDownloadJob::dispatchSync($firmware);
        $firmware->refresh();
    }

    if ($firmware->storage_location === null) {
        echo "{$name}: FAILED (could not download firmware {$latest} into local storage; see the larapaper log)\n";
        $failed = true;
        continue;
    }

    $device->update(['update_firmware_id' => $firmware->id]);
    echo "{$name}: {$current} -> {$latest}\n";
}

exit($failed ? 1 : 0);
