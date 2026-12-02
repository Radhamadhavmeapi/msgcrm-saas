<?php

use App\Support\Flows\SafeHttp;

afterEach(fn () => SafeHttp::fakeResolver(null));

test('only public addresses pass: private, loopback, link-local, CGNAT and IPv6 local are refused', function () {
    foreach (['127.0.0.1', '10.1.2.3', '172.16.0.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '::1', 'fe80::1', 'fd00::1', '::ffff:127.0.0.1', '64:ff9b::7f00:1'] as $ip) {
        expect(SafeHttp::publicIp($ip))->toBeFalse("{$ip} must be blocked");
    }
    foreach (['8.8.8.8', '1.1.1.1', '2606:4700:4700::1111'] as $ip) {
        expect(SafeHttp::publicIp($ip))->toBeTrue("{$ip} is public");
    }
});

test('a host with any private A or AAAA record is refused (IPv6 bypass)', function () {
    SafeHttp::fakeResolver(fn ($h) => match ($h) {
        'mixed.example' => ['93.184.216.34', '::1'],
        'cgnat.example' => ['100.100.1.1'],
        'good.example' => ['93.184.216.34', '2606:2800:220:1::1'],
        default => [],
    });
    expect(SafeHttp::allowed('https://mixed.example/x'))->toBeFalse()
        ->and(SafeHttp::allowed('https://cgnat.example/'))->toBeFalse()
        ->and(SafeHttp::allowed('https://nxdomain.example/'))->toBeFalse()
        ->and(SafeHttp::allowed('ftp://good.example/'))->toBeFalse()
        ->and(SafeHttp::allowed('https://user:pw@good.example/'))->toBeFalse()
        ->and(SafeHttp::allowed('https://good.example/hook'))->toBeTrue();
});

test('requests are pinned to the vetted address so DNS rebinding cannot redirect them', function () {
    $answers = [['93.184.216.34'], ['127.0.0.1']]; // first lookup public, any later lookup would rebind
    SafeHttp::fakeResolver(function () use (&$answers) {
        return array_shift($answers) ?? ['127.0.0.1'];
    });
    $opts = SafeHttp::pin('https://rebind.example:8443/x');

    expect($opts['allow_redirects'])->toBeFalse()
        ->and($opts['curl'][CURLOPT_RESOLVE])->toBe(['rebind.example:8443:93.184.216.34']);
    expect(fn () => SafeHttp::pin('https://rebind.example/x'))->toThrow(RuntimeException::class);
});

test('fetch refuses bodies over the cap', function () {
    SafeHttp::fakeResolver(fn () => ['93.184.216.34']);
    Http::fake(['big.example/*' => fn () => Http::response(str_repeat('x', 5000), 200, ['Content-Type' => 'text/plain'])]);
    expect(SafeHttp::fetch('https://big.example/f', 10000)['body'])->toHaveLength(5000);
    expect(fn () => SafeHttp::fetch('https://big.example/f', 1000))->toThrow(RuntimeException::class, 'too_large');
});
