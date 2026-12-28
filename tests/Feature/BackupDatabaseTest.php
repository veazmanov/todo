<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->workspace = sys_get_temp_dir().'/todo-backup-'.uniqid();
    File::ensureDirectoryExists($this->workspace);
    $this->app->useStoragePath($this->workspace);
    touch($this->workspace.'/source.sqlite');
    config(['database.connections.source' => ['driver' => 'sqlite', 'database' => $this->workspace.'/source.sqlite', 'prefix' => '']]);
    DB::connection('source')->statement('CREATE TABLE notes (body TEXT)');
    DB::connection('source')->table('notes')->insert(['body' => 'Keep me']);
});

afterEach(function () {
    DB::purge('source');
    File::deleteDirectory($this->workspace);
});

test('backups are complete private copies and only the newest fourteen per label are kept', function () {
    $this->artisan('backup:database', ['--connection' => 'source', '--label' => 'deploy'])->assertSuccessful();
    foreach (range(1, 15) as $day) {
        $this->travel(1)->day();
        $this->artisan('backup:database', ['--connection' => 'source'])->assertSuccessful();
    }
    $nightly = File::glob($this->workspace.'/app/private/backups/nightly-*.sqlite');
    expect($nightly)->toHaveCount(14)
        ->and(File::glob($this->workspace.'/app/private/backups/deploy-*.sqlite'))->toHaveCount(1)
        ->and(fileperms($nightly[13]) & 0777)->toBe(0600)
        ->and((new PDO('sqlite:'.$nightly[13]))->query('SELECT body FROM notes')->fetchColumn())->toBe('Keep me');
});

test('a failed backup reports failure and leaves nothing behind', function () {
    config(['database.connections.missing' => ['driver' => 'sqlite', 'database' => $this->workspace.'/none.sqlite', 'prefix' => '']]);
    $this->artisan('backup:database', ['--connection' => 'missing'])->assertFailed();
    expect(File::files($this->workspace.'/app/private/backups'))->toBeEmpty();
});
