<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * reportit_poller_bottom() drops the expired temporary report tables and
 * deletes their cache rows. The cache ids come from table names, so they
 * must reach the database as bound parameters, one placeholder per id.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../setup.php';

	// The hook only needs the two core files it requires to exist.
	$library = sys_get_temp_dir() . '/reportit-poller-bottom-lib-' . getmypid();

	if (!is_dir($library)) {
		mkdir($library);
		touch($library . '/api_scheduler.php');
		touch($library . '/reports.php');
	}

	if (!defined('CACTI_PATH_LIBRARY')) {
		define('CACTI_PATH_LIBRARY', $library);
	}

	if (!function_exists('reports_log')) {
		function reports_log($message, $force = false, $type = '', $level = 0) {
		}
	}

	if (!function_exists('exec_background')) {
		function exec_background($command, $args = '') {
		}
	}
});

beforeEach(function () {
	$GLOBALS['__test_db_calls'] = [];

	$GLOBALS['__test_read_config_option'] = fn ($name) => $name === 'reportit_lastrun' ? '1' : '';
});

afterEach(function () {
	$GLOBALS['__test_db_fetch_assoc']     = null;
	$GLOBALS['__test_read_config_option'] = null;
});

function reportit_test_expired_tables(array $names): void {
	$GLOBALS['__test_db_fetch_assoc'] = function ($sql) use ($names) {
		if (strpos($sql, 'SHOW TABLE STATUS') === false) {
			return [];
		}

		return array_map(fn ($name) => ['Name' => $name], $names);
	};
}

function reportit_test_cache_deletes(): array {
	return array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => $call['fn'] === 'db_execute_prepared'));
}

describe('reportit_poller_bottom cache cleanup', function () {
	it('deletes the cache rows of every expired table through bound ids', function () {
		reportit_test_expired_tables(['plugin_reportit_tmp_12', 'plugin_reportit_tmp_ab', 'plugin_reportit_tmp_7']);

		reportit_poller_bottom();

		$ids = ['12', 'ab', '7'];

		expect(array_map(fn ($call) => [$call['sql'], $call['params']], reportit_test_cache_deletes()))->toBe([
			['DELETE FROM plugin_reportit_cache_reports WHERE `cache_id` IN (?,?,?)', $ids],
			['DELETE FROM plugin_reportit_cache_variables WHERE `cache_id` IN (?,?,?)', $ids],
			['DELETE FROM plugin_reportit_cache_measurands WHERE `cache_id` IN (?,?,?)', $ids],
		]);

		$drops = array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], 'DROP TABLE') !== false));

		expect($drops)->toHaveCount(1)
			->and($drops[0]['sql'])->toBe('DROP TABLE IF EXISTS plugin_reportit_tmp_12, plugin_reportit_tmp_ab, plugin_reportit_tmp_7');
	});

	it('binds an id that looks like SQL instead of executing it', function () {
		reportit_test_expired_tables(["plugin_reportit_tmp_1') OR ('1'='1"]);

		reportit_poller_bottom();

		expect(reportit_test_cache_deletes())->toHaveCount(3);

		foreach (reportit_test_cache_deletes() as $call) {
			expect($call['sql'])->toEndWith('IN (?)')
				->and($call['params'])->toBe(["1') OR ('1'='1"]);
		}
	});

	it('uses a single placeholder for a single expired table', function () {
		reportit_test_expired_tables(['plugin_reportit_tmp_3']);

		reportit_poller_bottom();

		expect(reportit_test_cache_deletes()[0]['sql'])->toBe('DELETE FROM plugin_reportit_cache_reports WHERE `cache_id` IN (?)')
			->and(reportit_test_cache_deletes()[0]['params'])->toBe(['3']);
	});

	it('ignores tables that are not report temporaries', function () {
		reportit_test_expired_tables(['plugin_reportit_other', 'unrelated']);

		reportit_poller_bottom();

		expect($GLOBALS['__test_db_calls'])->toBeEmpty();
	});

	it('runs no statement when there is nothing to expire', function () {
		reportit_test_expired_tables([]);

		reportit_poller_bottom();

		expect($GLOBALS['__test_db_calls'])->toBeEmpty();
	});
});

describe('reportit_poller_bottom scheduling', function () {
	it('returns to the poller on its first run instead of ending it', function () {
		$GLOBALS['__test_read_config_option'] = fn ($name) => '';

		reportit_poller_bottom();

		expect(true)->toBeTrue();
	});

	it('queues a due report with its recipients and the addresses typed into the report', function () {
		$saved = $GLOBALS['config']['cacti_version'];

		$GLOBALS['config']['cacti_version'] = '1.2.32';
		$GLOBALS['__test_sql_saves']        = [];
		$GLOBALS['__test_sql_save_return']  = 9;

		$GLOBALS['__test_db_fetch_assoc'] = function ($sql) {
			if (strpos($sql, 'plugin_reportit_reports') === false) {
				return [];
			}

			return [[
				'id'          => 3,
				'name'        => 'Traffic',
				'sched_type'  => 2,
				'recur_every' => 1,
				'start_at'    => '2020-01-01 00:00:00',
				'next_start'  => '2020-01-02 00:00:00',
				'notify_list' => 0,
				'email'       => 'typed@x, other@x',
				'bcc'         => 'hidden@x',
			]];
		};

		reportit_test_set_db_fetch_assoc_return([['email' => 'listed@x', 'name' => 'Listed']]);

		reportit_poller_bottom();

		reportit_test_set_db_fetch_assoc_return([]);

		unset($GLOBALS['__test_sql_save_return']);

		$GLOBALS['config']['cacti_version'] = $saved;

		$queued       = $GLOBALS['__test_sql_saves'][0]['row'];
		$notification = json_decode($queued['notification'], true);

		expect($queued)->toMatchArray(['name' => 'Traffic', 'source' => 'reportit', 'source_id' => 3, 'request_type' => 1])
			->and($notification['email']['to_email'])->toBe([['email' => 'listed@x', 'name' => 'Listed'], 'typed@x', 'other@x'])
			->and($notification['email']['bcc_email'])->toBe(['hidden@x']);
	});

	it('queues a report whose retry is due once, and starts over when its schedule is due', function () {
		$saved = $GLOBALS['config']['cacti_version'];

		$GLOBALS['config']['cacti_version'] = '1.2.32';
		$GLOBALS['__test_sql_saves']        = [];
		$GLOBALS['__test_sql_save_return']  = 9;

		$report = ['sched_type' => 2, 'recur_every' => 1, 'start_at' => '2020-01-01 00:00:00', 'notify_list' => 0, 'email' => 'a@x', 'bcc' => '', 'retry_count' => 1];

		$GLOBALS['__test_db_fetch_assoc'] = function ($sql) use ($report) {
			if (strpos($sql, 'plugin_reportit_reports') === false) {
				return [];
			}

			return [
				$report + ['id' => 3, 'name' => 'Retry', 'next_start' => date('Y-m-d H:i:s', time() + 86400), 'retry_time' => 1700000000, 'last_started' => '2026-12-16 06:00:00'],
				$report + ['id' => 4, 'name' => 'Waiting', 'next_start' => date('Y-m-d H:i:s', time() + 86400), 'retry_time' => time() + 600],
				$report + ['id' => 5, 'name' => 'Scheduled', 'next_start' => '2020-01-02 00:00:00', 'retry_time' => time() + 600],
			];
		};

		reportit_poller_bottom();

		unset($GLOBALS['__test_sql_save_return']);

		$GLOBALS['config']['cacti_version'] = $saved;

		$writes = array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => $call['fn'] === 'db_execute_prepared' && strpos($call['sql'], 'retry_') !== false));
		$rows   = array_column($GLOBALS['__test_sql_saves'], 'row');

		expect(array_column($rows, 'source_id'))->toBe([3, 5])
			->and($rows[0]['run_command'])->toEndWith('/plugins/reportit/poller_reportit.php --retry=' . strtotime('2026-12-16 06:00:00'))
			->and($rows[1]['run_command'])->toEndWith('/plugins/reportit/poller_reportit.php')
			->and(array_map(fn ($call) => [preg_replace('/\s+/', ' ', $call['sql']), $call['params']], $writes))->toBe([
				['UPDATE plugin_reportit_reports SET retry_time = 0 WHERE id = ? AND retry_time = ?', [3, 1700000000]],
				['UPDATE plugin_reportit_reports SET retry_count = 0, retry_time = 0 WHERE id = ?', [5]],
			]);
	});

	it('keeps a retry due when it could not be queued', function () {
		$saved = $GLOBALS['config']['cacti_version'];

		$GLOBALS['config']['cacti_version'] = '1.2.32';
		$GLOBALS['__test_sql_save_return']  = 0;

		$GLOBALS['__test_db_fetch_assoc'] = fn ($sql) => strpos($sql, 'plugin_reportit_reports') === false ? [] : [[
			'id'         => 3, 'name' => 'Retry', 'sched_type' => 2, 'recur_every' => 1, 'start_at' => '2020-01-01 00:00:00', 'notify_list' => 0, 'email' => 'a@x', 'bcc' => '',
			'next_start' => date('Y-m-d H:i:s', time() + 86400), 'retry_count' => 1, 'retry_time' => time() - 1,
		]];

		reportit_poller_bottom();

		unset($GLOBALS['__test_sql_save_return']);

		$GLOBALS['config']['cacti_version'] = $saved;

		expect(array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], 'retry_') !== false))->toBeEmpty();
	});
});
