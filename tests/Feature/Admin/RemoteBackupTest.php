<?php

use App\Jobs\RunRemoteBackup;
use App\Models\AdminRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Backups\RemoteBackup;
use App\Support\Backups\S3Client;
use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->admin = User::factory()->create(['is_super_admin' => true, 'password' => bcrypt('secret-pass-1')]);
    config(['msgsaas.backup.key' => str_repeat('k', 43)]);
});

test('SigV4 matches the AWS documentation example (GET object with range)', function () {
    // docs.aws.amazon.com/AmazonS3/latest/API/sig-v4-header-based-auth.html, "Example: GET Object"
    $c = new S3Client('https://s3.amazonaws.com', 'us-east-1', 'examplebucket', 'AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY');
    $h = $c->sign('GET', 'examplebucket.s3.amazonaws.com', '/test.txt', '', ['range' => 'bytes=0-9'], hash('sha256', ''), '20130524T000000Z');

    expect($h['authorization'])->toBe('AWS4-HMAC-SHA256 Credential=AKIAIOSFODNN7EXAMPLE/20130524/us-east-1/s3/aws4_request, SignedHeaders=host;range;x-amz-content-sha256;x-amz-date, Signature=f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41');
});

test('client: path-style for R2/B2, virtual-hosted for AWS, list follows continuation tokens', function () {
    $history = [];
    $mock = new MockHandler([
        new Response(200, [], '<ListBucketResult><IsTruncated>true</IsTruncated><NextContinuationToken>T2</NextContinuationToken><Contents><Key>p/a</Key><Size>3</Size></Contents></ListBucketResult>'),
        new Response(200, [], '<ListBucketResult><IsTruncated>false</IsTruncated><Contents><Key>p/b c</Key><Size>5</Size></Contents></ListBucketResult>'),
        new Response(200),
        new Response(403, [], '<Error><Code>AccessDenied</Code></Error>'),
    ]);
    $stack = HandlerStack::create($mock);
    $stack->push(Middleware::history($history));
    $r2 = new S3Client('https://acc.r2.cloudflarestorage.com', 'auto', 'bk', 'K', 'S', new Client(['handler' => $stack, 'http_errors' => false]));

    expect($r2->list('p/'))->toBe([['key' => 'p/a', 'size' => 3], ['key' => 'p/b c', 'size' => 5]]);
    expect((string) $history[0]['request']->getUri())->toBe('https://acc.r2.cloudflarestorage.com/bk/?list-type=2&max-keys=1000&prefix=p%2F');
    expect((string) $history[1]['request']->getUri())->toContain('continuation-token=T2');

    $r2->putString('p/x y.enc', 'data');
    expect((string) $history[2]['request']->getUri())->toBe('https://acc.r2.cloudflarestorage.com/bk/p/x%20y.enc');
    expect($history[2]['request']->getHeaderLine('x-amz-content-sha256'))->toBe('UNSIGNED-PAYLOAD');

    expect(fn () => $r2->putString('p/z', 'x'))->toThrow(RuntimeException::class, 'AccessDenied');

    $aws = new S3Client('https://s3.ap-south-1.amazonaws.com', 'ap-south-1', 'bk', 'K', 'S');
    $url = (fn () => $this->url('a/b'))->call($aws)[0];
    expect($url)->toBe('https://bk.s3.ap-south-1.amazonaws.com/a/b');

    expect(fn () => new S3Client('http://evil.example.com', 'auto', 'b', 'k', 's'))->toThrow(RuntimeException::class);
});

test('retention keeps 7 daily, 4 weekly and 3 monthly snapshots', function () {
    $now = CarbonImmutable::parse('2026-12-31 22:00', 'UTC');
    $stamps = [];
    for ($i = 0; $i < 120; $i++) {
        $stamps[] = $now->subDays($i)->format('Ymd').'-214000';
    }
    $keep = RemoteBackup::keep($stamps, $now);
    sort($keep);

    // 7 newest days
    foreach (range(0, 6) as $i) {
        expect($keep)->toContain($now->subDays($i)->format('Ymd').'-214000');
    }
    // newest of December, November, October (monthly); one per recent ISO week
    expect($keep)->toContain('20261130-214000')->toContain('20261031-214000');
    expect(count($keep))->toBeLessThanOrEqual(14)->toBeGreaterThanOrEqual(9);
    // older than 4 months: gone
    expect(collect($keep)->filter(fn ($s) => $s < '20260901')->all())->toBe([]);
});

test('files are encrypted with AES-256 and only the key decrypts them', function () {
    $dir = sys_get_temp_dir().'/rb-'.uniqid();
    mkdir($dir);
    file_put_contents("{$dir}/plain", str_repeat("customer data\n", 1000));
    $rb = new RemoteBackup;

    $rb->encrypt("{$dir}/plain", "{$dir}/enc");
    expect(file_get_contents("{$dir}/enc"))->toStartWith('Salted__')->not->toContain('customer data');

    $rb->decrypt("{$dir}/enc", "{$dir}/back");
    expect(hash_file('sha256', "{$dir}/back"))->toBe(hash_file('sha256', "{$dir}/plain"));

    config(['msgsaas.backup.key' => str_repeat('x', 43)]);
    expect(fn () => $rb->decrypt("{$dir}/enc", "{$dir}/bad"))->toThrow(RuntimeException::class);
    array_map('unlink', glob("{$dir}/*"));
    rmdir($dir);
});

test('backups page and remote actions are super-admin only', function () {
    $role = AdminRole::create(['name' => 'Ops', 'permissions' => ['overview.view', 'overview.manage', 'users.view', 'users.manage', 'system.view', 'system.manage', 'settings.view', 'settings.manage']]);
    $sub = User::factory()->create(['admin_role_id' => $role->id]);
    $customer = User::factory()->withWorkspace()->create();

    foreach ([$sub, $customer] as $u) {
        $this->actingAs($u)->get('/admin/backups')->assertForbidden();
        $this->actingAs($u)->put('/admin/backups/remote', ['endpoint' => 'https://x.r2.cloudflarestorage.com', 'bucket' => 'abc', 'key' => 'k'])->assertForbidden();
        $this->actingAs($u)->post('/admin/backups/remote/run')->assertForbidden();
        $this->actingAs($u)->post('/admin/backups/key', ['password' => 'x'])->assertForbidden();
    }
})->skip(fn () => ! class_exists(AdminRole::class));

test('saving remote storage validates, encrypts the secret and keeps it when left empty', function () {
    $this->actingAs($this->admin)->put('/admin/backups/remote', ['endpoint' => 'http://insecure.example.com', 'bucket' => 'b', 'key' => 'k'])->assertSessionHasErrors(['endpoint', 'bucket']);

    $this->actingAs($this->admin)->put('/admin/backups/remote', [
        'enabled' => true, 'endpoint' => 'https://acc.r2.cloudflarestorage.com/', 'region' => 'auto', 'bucket' => 'msgcrm-backups', 'key' => 'AKID', 'secret' => 'top-secret', 'prefix' => 'prod',
    ])->assertSessionHasNoErrors();
    expect(Settings::get('backup.s3_endpoint'))->toBe('https://acc.r2.cloudflarestorage.com')
        ->and(Settings::get('backup.s3_secret'))->toBe('top-secret')
        ->and(RemoteBackup::configured())->toBeTrue();
    expect(DB::table('settings')->where('key', 'backup.s3_secret')->value('value'))->not->toContain('top-secret');

    $r = $this->actingAs($this->admin)->put('/admin/backups/remote', ['enabled' => true, 'endpoint' => 'https://acc.r2.cloudflarestorage.com', 'bucket' => 'msgcrm-backups', 'key' => 'AKID2', 'secret' => '']);
    $r->assertRedirect();
    expect(Settings::get('backup.s3_secret'))->toBe('top-secret')->and(Settings::get('backup.s3_key'))->toBe('AKID2');
    expect(AuditLog::where('action', 'admin.remote_backup_settings')->count())->toBe(2);
});

test('run now queues one job and needs remote storage set up', function () {
    Queue::fake();
    $this->actingAs($this->admin)->post('/admin/backups/remote/run');
    Queue::assertNothingPushed();

    Settings::set(['backup.remote_enabled' => true, 'backup.s3_endpoint' => 'https://a.r2.cloudflarestorage.com', 'backup.s3_bucket' => 'bkt', 'backup.s3_key' => 'k', 'backup.s3_secret' => 's']);
    $this->actingAs($this->admin)->post('/admin/backups/remote/run');
    $this->actingAs($this->admin)->post('/admin/backups/remote/run');
    Queue::assertPushed(RunRemoteBackup::class, 1);
});

test('the encryption key is shown once, after the password, and audited', function () {
    $this->actingAs($this->admin)->post('/admin/backups/key', ['password' => 'wrong'])->assertSessionHasErrors('password');
    expect(Settings::get('backup.key_revealed_at'))->toBeNull();

    $this->actingAs($this->admin)->post('/admin/backups/key', ['password' => 'secret-pass-1'])->assertSessionHasNoErrors();
    expect(Settings::get('backup.key_revealed_at'))->not->toBeNull();
    expect(AuditLog::where('action', 'admin.backup_key_revealed')->exists())->toBeTrue();
    expect(json_encode(AuditLog::latest('id')->first()->metadata))->not->toContain(str_repeat('k', 43));

    $this->actingAs($this->admin)->post('/admin/backups/key', ['password' => 'secret-pass-1'])->assertSessionHasErrors('password');
});

test('page shows remote status without secrets', function () {
    Settings::set(['backup.s3_secret' => 'top-secret', 'backup.s3_key' => 'AKID']);
    $this->actingAs($this->admin)->get('/admin/backups')->assertOk()
        ->assertInertia(fn ($p) => $p->where('remote.settings.has_secret', true)->where('remote.key.present', true)->missing('remote.settings.secret'))
        ->assertDontSee('top-secret')->assertDontSee(str_repeat('k', 43));
});
