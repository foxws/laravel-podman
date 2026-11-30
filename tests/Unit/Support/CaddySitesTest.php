<?php

declare(strict_types=1);

use Foxws\Podman\Support\CaddySites;

it('renders a reverse proxy site block per host', function () {
    $config = CaddySites::render([
        'ws.example.test' => 'systemd-app-reverb:6001',
        'mail.example.test' => 'systemd-app-mailpit:8025',
    ], 8000);

    expect($config)->toBe(<<<'CADDY'
    http://ws.example.test:8000 {
    	reverse_proxy systemd-app-reverb:6001
    }

    http://mail.example.test:8000 {
    	reverse_proxy systemd-app-mailpit:8025
    }
    CADDY);
});

it('skips sites with an empty host or upstream', function () {
    $config = CaddySites::render([
        '' => 'systemd-app-reverb:6001',
        'mail.example.test' => '',
        'ws.example.test' => 'systemd-app-reverb:6001',
    ], 8000);

    expect($config)->toBe("http://ws.example.test:8000 {\n\treverse_proxy systemd-app-reverb:6001\n}");
});

it('returns an empty string when no sites are given', function () {
    expect(CaddySites::render([], 8000))->toBe('');
});

it('defaults to the http scheme', function () {
    $config = CaddySites::render(['ws.example.test' => 'systemd-app-reverb:6001'], 8000);

    expect($config)->toStartWith('http://ws.example.test:8000');
});

it('accepts a custom scheme', function () {
    $config = CaddySites::render(['ws.example.test' => 'systemd-app-reverb:6001'], 8000, 'https');

    expect($config)->toBe("https://ws.example.test:8000 {\n\treverse_proxy systemd-app-reverb:6001\n}");
});

it('extracts the host from a url', function () {
    expect(CaddySites::hostFromUrl('https://s3.example.test/bucket'))->toBe('s3.example.test');
});

it('returns an empty host for an empty url', function () {
    expect(CaddySites::hostFromUrl(''))->toBe('');
});

it('extracts host and port from a url', function () {
    expect(CaddySites::hostPortFromUrl('http://minio:9000'))->toBe('minio:9000');
});

it('returns an empty string when the url has no port', function () {
    expect(CaddySites::hostPortFromUrl('https://s3.amazonaws.com/bucket'))->toBe('');
});

it('returns an empty string when the url is empty', function () {
    expect(CaddySites::hostPortFromUrl(''))->toBe('');
});

it('builds a host:port pair', function () {
    expect(CaddySites::hostPort('reverb', 6001))->toBe('reverb:6001');
});

it('returns an empty string when the host is missing', function () {
    expect(CaddySites::hostPort(null, 6001))->toBe('');
    expect(CaddySites::hostPort('', 6001))->toBe('');
});

it('returns an empty string when the port is missing', function () {
    expect(CaddySites::hostPort('reverb', null))->toBe('');
    expect(CaddySites::hostPort('reverb', ''))->toBe('');
});

it('renders a route per path that strips the prefix', function () {
    $config = CaddySites::routes(['/ws' => 'systemd-app-reverb:6001']);

    expect($config)->toBe(<<<'CADDY'
    redir /ws /ws/

    handle_path /ws/* {
    	reverse_proxy systemd-app-reverb:6001
    }
    CADDY);
});

it('keeps the path prefix when asked', function () {
    $config = CaddySites::routes(['mail/' => 'systemd-app-mailpit:8025'], stripPrefix: false);

    expect($config)->toContain("handle /mail/* {\n\treverse_proxy systemd-app-mailpit:8025\n}");
});

it('skips routes for the root path or with an empty upstream', function () {
    expect(CaddySites::routes(['/' => 'systemd-app:8000', '/ws' => '']))->toBe('');
});
