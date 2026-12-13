<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 |                                                                         |
 | This program is free software; you can redistribute it and/or           |
 | modify it under the terms of the GNU General Public License             |
 | as published by the Free Software Foundation; either version 2          |
 | of the License, or (at your option) any later version.                  |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

/*
 * The plugin's minimum PHP version is declared as `php` in INFO and enforced
 * by setup.php. Cacti reads no
 * PHP requirement from INFO, but it honours a false return from
 * plugin_reportit_install() (the plugin is left needing configuration with its
 * hooks disabled) and from plugin_reportit_check_config() (enable is refused).
 */

beforeAll(function () {
	require_once __DIR__ . '/../../setup.php';
});

beforeEach(function () {
	$GLOBALS['__test_db_calls']          = [];
	$GLOBALS['__test_registered_hooks']  = [];
	$GLOBALS['__test_registered_realms'] = [];
	$GLOBALS['__test_cacti_log']         = [];
	$GLOBALS['__test_cacti_log_stdout']  = [];
	$GLOBALS['__test_messages']          = [];
	$_SERVER['PHP_SELF']                 = '/graphs.php';
});

it('reports every PHP release below 8.1 as unsupported', function (int $version_id) {
	expect(reportit_php_supported($version_id))->toBeFalse();
})->with([
	'PHP 7.4.33' => [70433],
	'PHP 8.0.30' => [80030],
	'PHP 8.0.99' => [80099],
]);

it('reports PHP 8.1 and later as supported', function (int $version_id) {
	expect(reportit_php_supported($version_id))->toBeTrue();
})->with([
	'PHP 8.1.0'  => [80100],
	'PHP 8.2.36' => [80236],
	'PHP 8.6.0'  => [80600],
]);

it('checks the running interpreter when no version is given', function () {
	expect(reportit_php_supported())->toBe(PHP_VERSION_ID >= 80100);
});

it('words the message as a PHP requirement', function () {
	$message = reportit_php_unsupported_message(80030);

	expect($message)->toContain('ReportIt requires PHP')->toContain('8.1')->toContain('8.0.30');
});

it('declares the same minimum in INFO as the code enforces', function () {
	$info     = parse_ini_file(dirname(__DIR__, 2) . '/INFO', true);

	expect($info['info']['php'] ?? null)->toBe('8.1');
	expect(reportit_php_supported(80100))->toBeTrue();
	expect(reportit_php_supported(80099))->toBeFalse();
});

it('leaves the Cacti floor as the maintainers set it', function () {
	$info = parse_ini_file(dirname(__DIR__, 2) . '/INFO', true);

	expect($info['info']['compat'])->toBe('1.2.32');
});

it('refuses to install on an unsupported PHP before touching anything', function () {
	expect(plugin_reportit_install(80030))->toBeFalse();
	expect($GLOBALS['__test_registered_hooks'])->toBeEmpty();
	expect($GLOBALS['__test_registered_realms'])->toBeEmpty();
	expect($GLOBALS['__test_db_calls'])->toBeEmpty();
	expect($GLOBALS['__test_cacti_log'])->toHaveCount(1);
	expect($GLOBALS['__test_cacti_log_stdout'])->toBe([true]);
	expect($GLOBALS['__test_messages'])->toBeEmpty();
	expect($GLOBALS['__test_cacti_log'][0])->toContain('ReportIt requires PHP');
});

it('refuses to be enabled on an unsupported PHP and logs why', function () {
	expect(plugin_reportit_check_config(70433))->toBeFalse();
	expect($GLOBALS['__test_db_calls'])->toBeEmpty();
	expect($GLOBALS['__test_cacti_log'])->toHaveCount(1);
	expect($GLOBALS['__test_cacti_log_stdout'])->toBe([true]);
	expect($GLOBALS['__test_messages'])->toBeEmpty();
});

it('refuses to upgrade on an unsupported PHP before touching anything', function () {
	expect(plugin_reportit_upgrade(80030))->toBeFalse();
	expect($GLOBALS['__test_db_calls'])->toBeEmpty();
	expect($GLOBALS['__test_cacti_log'])->toHaveCount(1);
	expect($GLOBALS['__test_cacti_log_stdout'])->toBe([true]);
	expect($GLOBALS['__test_messages'])->toBeEmpty();
});

it('does not refuse a supported PHP', function () {
	expect(plugin_reportit_upgrade(80100))->toBeTrue();
	expect($GLOBALS['__test_cacti_log'])->toBeEmpty();
});

it('queues a visible error for each refused lifecycle action in a web request', function () {
	$listener = stream_socket_server('tcp://127.0.0.1:0');
	expect($listener)->not->toBeFalse();
	$address = stream_socket_get_name($listener, false);
	$url     = 'http://127.0.0.1:' . parse_url('tcp://' . $address, PHP_URL_PORT) . '/';
	fclose($listener);

	$router = tempnam(sys_get_temp_dir(), 'reportit-floor-');
	$log    = tempnam(sys_get_temp_dir(), 'reportit-floor-log-');
	$root   = dirname(__DIR__, 2);
	$script = <<<'PHP'
<?php
require BOOTSTRAP;
if (function_exists('xdebug_start_code_coverage')) {
	xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE);
} elseif (function_exists('pcov\start')) {
	\pcov\start();
}
require SOURCE;
$results = [];
foreach (['plugin_reportit_install', 'plugin_reportit_check_config', 'plugin_reportit_upgrade'] as $hook) {
	$GLOBALS['__test_messages'] = [];
	$GLOBALS['__test_db_calls'] = [];
	$GLOBALS['__test_registered_hooks'] = [];
	$GLOBALS['__test_registered_realms'] = [];
	$results[] = [
		'result' => $hook(80030),
		'messages' => $GLOBALS['__test_messages'],
		'db' => $GLOBALS['__test_db_calls'],
		'hooks' => $GLOBALS['__test_registered_hooks'],
		'realms' => $GLOBALS['__test_registered_realms'],
	];
}
$coverage = [];
if (function_exists('xdebug_get_code_coverage')) {
	$coverage = xdebug_get_code_coverage();
} elseif (function_exists('pcov\collect')) {
	$coverage = \pcov\collect();
}
header('Content-Type: application/json');
print json_encode(['sapi' => PHP_SAPI, 'results' => $results, 'coverage' => array_intersect_key($coverage, [SOURCE => true])], JSON_THROW_ON_ERROR);
PHP;
	file_put_contents($router, str_replace(
		['BOOTSTRAP', 'SOURCE'],
		[var_export($root . '/tests/bootstrap-unit.php', true), var_export($root . '/setup.php', true)],
		$script
	));
	$process = proc_open([
		PHP_BINARY, '-d', 'xdebug.mode=coverage', '-d', 'pcov.enabled=1',
		'-d', 'pcov.directory=' . $root, '-S', $address, $router,
	], [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes);

	try {
		expect(is_resource($process))->toBeTrue();
		fclose($pipes[0]);
		$context = stream_context_create(['http' => ['timeout' => 1]]);
		$body    = false;

		for ($attempt = 0; $attempt < 100; $attempt++) {
			set_error_handler(static fn () => true);

			try {
				$body = file_get_contents($url, false, $context);
			} finally {
				restore_error_handler();
			}

			if ($body !== false) {
				break;
			}
			usleep(50000);
		}
		expect($body)->not->toBeFalse();
		$response = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
		expect($response['sapi'])->toBe('cli-server');
		expect($response['results'])->toHaveCount(3);

		foreach ($response['results'] as $result) {
			expect($result['result'])->toBeFalse();
			expect($result['messages'])->toBe([[
				'id'    => 'reportit_php_version',
				'text'  => reportit_php_unsupported_message(80030),
				'level' => MESSAGE_LEVEL_ERROR,
			]]);
			expect($result['db'])->toBeEmpty();
			expect($result['hooks'])->toBeEmpty();
			expect($result['realms'])->toBeEmpty();
		}

		$collector = \PHPUnit\Runner\CodeCoverage::instance();

		if ($collector->isActive()) {
			expect($response['coverage'])->not->toBeEmpty();
			$collector->codeCoverage()->append(
				\SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData::fromXdebugWithoutPathCoverage($response['coverage']),
				'web PHP floor refusal'
			);
		}
	} finally {
		if (is_resource($process)) {
			proc_terminate($process);
			proc_close($process);
		}
		unlink($router);
		unlink($log);
	}
});
