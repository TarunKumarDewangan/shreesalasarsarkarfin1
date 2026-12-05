<?php

use App\Models\User;
use App\Services\Backup;
use App\Services\DataStore;
use App\Services\Notify;
use App\Support\SiteSwitch;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Emergency switch from the server's terminal (works when nobody can sign in at /power)
Artisan::command('site:on', function () {
    SiteSwitch::set(false, null, null);
    $this->info('The site is ON.');
})->purpose('Switch the whole site on');

Artisan::command('site:off {message? : What everyone sees}', function (?string $message = null) {
    SiteSwitch::set(true, $message, null);
    $this->warn('The site is OFF. Only the power admin can open it (at /power). Turn it on with: php artisan site:on');
})->purpose('Switch the whole site off');

// The power admin: signs in at /power and switches the site. Not shown on the Users page; admins cannot change it.
Artisan::command('site:poweradmin {email}', function (string $email) {
    $email = mb_strtolower(trim($email));
    $u = User::where('email', $email)->first();
    if (! $u) {
        $name = $this->ask('Name', 'Power Admin');
        $password = $this->secret('Password (12+ characters)');
        if (mb_strlen((string) $password) < 12 || $password !== $this->secret('Password again')) {
            return $this->error('The passwords are shorter than 12 characters or do not match. Nothing was saved.');
        }
        $u = User::create(['email' => $email, 'password' => $password, 'full_name' => $name, 'role' => 'admin', 'active' => true, 'permissions' => []]);
    }
    $u->forceFill(['is_poweradmin' => true, 'role' => 'admin', 'active' => true, 'archived_at' => null])->save();
    $this->info("{$u->email} is the power admin. Sign in at /power.");
})->purpose('Make (or create) the power admin login');

// Safe point before an update (deploy.sh runs it): a restore point (Settings → Data → Restore) plus a backup file of its own
// in storage/app/backups (predeploy-*, the last 10 kept; the nightly backup never overwrites it). Each step goes to
// storage/logs/deploy.log with the code version, so an update can be undone: code with rollback.sh, data with the restore point.
Artisan::command('sss:safepoint {reason? : Why (shown on Settings → Data)}', function (?string $reason = null) {
    $commit = function_exists('exec') && @exec('git -C '.escapeshellarg(base_path('..')).' rev-parse --short HEAD', $out) !== false
        ? preg_replace('/[^0-9a-f]/', '', (string) ($out[0] ?? '')) : '';
    $commit = $commit ?: 'nogit';
    $reason = mb_substr(trim((string) $reason) ?: "Before update (code $commit)", 0, 200);
    $point = DataStore::makePoint($reason);

    $dir = storage_path('app/backups');
    if (! is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    $bytes = Backup::zip();
    $name = 'predeploy-'.now()->format('Y-m-d-His').'-'.$commit.'.zip';
    $pass = (string) config('services.backup.password');
    if ($pass !== '') {
        $bytes = Backup::encrypt($bytes, $pass);
        $name .= '.enc';
    }
    if (@file_put_contents("$dir/$name", $bytes) !== strlen($bytes)) {
        $this->error("Could not write the backup file $dir/$name. Restore point #$point was made.");

        return 1;
    }
    $files = glob("$dir/predeploy-*") ?: [];
    rsort($files);
    foreach (array_slice($files, 10) as $old) {
        @unlink($old);
    }
    $line = now()->format('Y-m-d H:i:s')." SAFEPOINT code=$commit restore_point=$point file=$name size=".strlen($bytes).' reason="'.$reason.'"';
    file_put_contents(storage_path('logs/deploy.log'), $line.PHP_EOL, FILE_APPEND | LOCK_EX);
    $this->info("Restore point #$point and backup $name saved.");

    return 0;
})->purpose('Restore point + backup file before an update (logged in storage/logs/deploy.log)');

// The hosting's cron runs the scheduler every minute:  * * * * * php /path/to/artisan schedule:run
Schedule::call(fn () => Notify::hourly())->hourly()->name('notifications')->withoutOverlapping();
Schedule::call(fn () => Backup::nightly())->dailyAt('22:00')->name('backup')->withoutOverlapping();
