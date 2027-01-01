<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * The report runtime in lib/funct_runtime.php: parsing rrdtool fetch output
 * (issue #121), the daily shift windows of working-hours reports across
 * daylight saving changes (issue #173), and handing a report to the report
 * queue for its notifications.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../lib/funct_compat.php';
	require_once __DIR__ . '/../../lib/funct_shared.php';
	require_once __DIR__ . '/../../lib/const_runtime.php';
	require_once __DIR__ . '/../../lib/funct_runtime.php';
});

beforeEach(function () {
	$this->timezone = date_default_timezone_get();

	date_default_timezone_set('UTC');
});

afterEach(function () {
	date_default_timezone_set($this->timezone);
});

/**
 * The shift windows get_type_of_request() returns, as local start times and
 * lengths in hours.
 */
function reportit_test_shifts(string $timezone, string $from, string $to, string $start = '08:00', int $hours = 9, int $first_day = 1, int $last_day = 5): array {
	$saved = date_default_timezone_get();

	date_default_timezone_set($timezone);

	$f_sp   = strtotime("$from $start");
	$l_sp   = strtotime("$to $start");
	$rrd_sp = $f_sp - 86400;
	$result = get_type_of_request($first_day, $last_day, $f_sp, $l_sp, 0, $hours * 3600, $rrd_sp, $l_sp + 3 * 86400, 300, 1, true);
	$shifts = [];

	foreach ($result['index'] as $index => $steps) {
		$shifts[] = date('D m-d H:i', $rrd_sp + ($index - 1) * 300) . ' ' . ($steps * 300 / 3600) . 'h';
	}

	date_default_timezone_set($saved);

	return $shifts;
}

describe('data items a run does not use', function () {
	it('has no data items when they cannot be read', function () {
		$GLOBALS['__test_db_fetch_row_prepared']   = fn ($sql, $params) => ['id' => '3', 'template_id' => '2', 'data_template_id' => '1', 'ds_type' => '1', 'maximum' => '100'];
		$GLOBALS['__test_db_fetch_assoc_prepared'] = fn ($sql, $params) => strpos($sql, 'plugin_reportit_data_items') !== false ? false : [];

		$definitions = get_report_definitions(3);

		unset($GLOBALS['__test_db_fetch_row_prepared'], $GLOBALS['__test_db_fetch_assoc_prepared']);

		expect($definitions['data_items'])->toBe([])
			->and($definitions['high_counters'])->toBe([]);
	});

	it('takes them out of every list that is read by position', function () {
		$definitions = reportit_skip_data_items([
			'report'        => ['id' => 3],
			'data_items'    => [['id' => '11', 'maxValue' => 1], ['id' => '12', 'maxValue' => 2], ['id' => '13', 'maxValue' => 3]],
			'high_counters' => [['id' => '11', 'maxHighValue' => 1], ['id' => '12', 'maxHighValue' => 2], ['id' => '13', 'maxHighValue' => 3]],
			'maxRRDValues'  => [[['id' => '11', 'maxRRDValue' => 1], ['id' => '12', 'maxRRDValue' => 2], ['id' => '13', 'maxRRDValue' => 3]], [['id' => '12', 'maxRRDValue' => 5], ['id' => '13', 'maxRRDValue' => 6]]],
		], [12]);

		expect($definitions)->toBe([
			'report'        => ['id' => 3],
			'data_items'    => [['id' => '11', 'maxValue' => 1], ['id' => '13', 'maxValue' => 3]],
			'high_counters' => [['id' => '11', 'maxHighValue' => 1], ['id' => '13', 'maxHighValue' => 3]],
			'maxRRDValues'  => [[['id' => '11', 'maxRRDValue' => 1], ['id' => '13', 'maxRRDValue' => 3]], [['id' => '13', 'maxRRDValue' => 6]]],
		]);
	});

	it('gives them no row in the result table', function (array $skipped, string $expected) {
		$GLOBALS['__test_db_calls'] = [];

		create_result_table(3, $skipped);

		expect(trim((string) preg_replace('/\s+/', ' ', end($GLOBALS['__test_db_calls'])['sql'])))->toEndWith($expected);
	})->with([
		'none' => [[], 'WHERE report_id = ?'],
		'two'  => [[12, 13], 'WHERE report_id = ? AND id NOT IN (12,13)'],
	]);
});

describe('working-hours shifts', function () {
	it('keeps the local shift times after a spring change on a weekend', function () {
		$shifts = reportit_test_shifts('America/New_York', '2026-03-02', '2026-03-13');

		expect($shifts)->toHaveCount(10)
			->and($shifts[5])->toBe('Mon 03-09 08:00 9h')
			->and($shifts[9])->toBe('Fri 03-13 08:00 9h');
	});

	it('keeps the local shift times after an autumn change', function () {
		$shifts = reportit_test_shifts('America/New_York', '2026-10-26', '2026-11-06');

		expect($shifts)->toHaveCount(10)
			->and(array_unique(array_map(fn ($shift) => substr($shift, 10), $shifts)))->toBe(['08:00 9h']);
	});

	it('lengthens or shortens a shift spanning the change', function () {
		expect(reportit_test_shifts('Europe/Berlin', '2026-03-28', '2026-03-29', '00:00', 6, 1, 7))->toBe(['Sat 03-28 00:00 6h', 'Sun 03-29 00:00 5h'])
			->and(reportit_test_shifts('Europe/Berlin', '2026-10-24', '2026-10-25', '00:00', 6, 1, 7))->toBe(['Sat 10-24 00:00 6h', 'Sun 10-25 00:00 7h']);
	});

	it('steps whole days without daylight saving support', function () {
		$f_sp   = gmmktime(8, 0, 0, 3, 2, 2026);
		$result = get_type_of_request(6, 1, $f_sp, $f_sp + 7 * 86400, 17, 9 * 3600, $f_sp, $f_sp + 10 * 86400, 3600, 1, false);

		expect($result['index'])->toBe([1 => 9.0, 121 => 9.0, 145 => 9.0, 169 => 9.0]);
	});

	it('stops a shift at the end of the data', function () {
		$f_sp   = gmmktime(8, 0, 0, 3, 2, 2026);
		$result = get_type_of_request(1, 7, $f_sp, $f_sp + 86400, 17, 9 * 3600, $f_sp, $f_sp + 86400 + 3600, 3600, 1, false);

		expect($result['index'])->toBe([1 => 9.0, 25 => 1.0]);
	});

	it('returns false when no day of the period is included', function () {
		$monday = gmmktime(8, 0, 0, 3, 2, 2026);

		expect(get_type_of_request(6, 7, $monday, $monday + 86400, 17, 9 * 3600, $monday, $monday + 86400, 3600, 1, false))->toBeFalse();
	});
});

describe('parsing rrdtool fetch output', function () {
	it('reads the header and the samples whatever the line endings', function (string $eol) {
		$fetch    = "                 traffic_in          traffic_out$eol$eol" .
			"1700000300: 1.0000000000e+02 2.0000000000e+02$eol" .
			"1700000600: -nan 4,5$eol";
		$rrd_data = [];
		$template = [];

		transform($fetch, $rrd_data, $template);

		expect($rrd_data['ds_namv'])->toBe(['traffic_in', 'traffic_out'])
			->and($rrd_data['ds_cnt'])->toBe(2)
			->and($rrd_data['start'])->toBe(1700000000)
			->and($rrd_data['end'])->toBe(1700000600)
			->and($rrd_data['step'])->toBe(300)
			->and($rrd_data['data'][0])->toBe(100.0)
			->and(is_nan($rrd_data['data'][2]))->toBeTrue()
			->and($rrd_data['data'][3])->toBe(4.5);
	})->with(['unix' => "\n", 'windows' => "\r\n"]);

	it('returns false when rrdtool returned no samples', function () {
		$rrd_data = [];
		$template = [];

		expect(transform("traffic_in\n", $rrd_data, $template))->toBeFalse();
	});
});

/**
 * Gives every report one stored result.
 */
function reportit_test_store_result(): void {
	$GLOBALS['__test_db_fetch_assoc'] = fn ($sql) => strpos($sql, 'plugin_reportit_results_') !== false ? [['id' => '11']] : [];
}

describe('storing the report results', function () {
	beforeEach(function () {
		reportit_test_store_result();
	});

	afterEach(function () {
		unset($GLOBALS['__test_db_fetch_assoc']);
	});

	it('sends nothing, plans no retry and logs the reason when no result may be sent', function (string $owner, string $message) {
		$GLOBALS['__test_db_fetch_assoc']         = fn ($sql) => [];
		$GLOBALS['__test_db_fetch_row_prepared']  = fn ($sql, $params) => strpos($sql, 'user_auth') !== false ? [] : ['id' => 3, 'user_id' => '7', 'graph_permission' => 'on', 'name' => 'Traffic', 'template_id' => 1, 'start_date' => '2026-01-01', 'end_date' => '2026-01-31', 'email_subject' => '', 'email_body' => '', 'email_format' => 'None'];
		$GLOBALS['__test_db_fetch_cell_prepared'] = fn ($sql, $params) => $owner;
		$GLOBALS['__test_db_calls']               = [];
		$GLOBALS['__test_cacti_log']              = [];
		$GLOBALS['__test_sql_saves']              = [];

		$result = reportit_prepare_store_report_results(3, 8, time());

		$GLOBALS['__test_db_fetch_row_prepared'] = null;

		unset($GLOBALS['__test_db_fetch_cell_prepared']);

		$writes = array_filter($GLOBALS['__test_db_calls'], fn ($call) => $call['fn'] === 'db_execute_prepared');

		expect($result)->toBe('')
			->and($GLOBALS['__test_sql_saves'])->toBe([])
			->and(end($writes)['sql'])->toContain('SET retry_count = 0, retry_time = 0')
			->and($GLOBALS['__test_cacti_log'])->toBe([$message]);
	})->with([
		'the owner may view none of them' => ['7', 'NOTE: ReportIt Report 3 was not sent, because it has no results that its owner may view. No retry is planned.'],
		'the owner was deleted'           => ['', 'NOTE: Report 3 was not run or sent, because its owner, the user with the id 7, was deleted. A report manager has to take ownership of it or give it another owner.'],
	]);

	it('hands the report to the report queue for its notifications', function () {
		if (!defined('CACTI_VERSION')) {
			define('CACTI_VERSION', '1.2.32');
		}

		$saved = $GLOBALS['config']['cacti_version'];

		$GLOBALS['config']['cacti_version'] = '1.2.32';
		$GLOBALS['__test_sql_saves']        = [];

		$GLOBALS['__test_db_fetch_row_prepared'] = function ($sql, $params) {
			if (strpos($sql, 'user_auth') !== false) {
				return [];
			}

			if (strpos($sql, 'reports_queued') !== false) {
				return ['name' => 'Traffic', 'notification' => '', 'request_type' => 1, 'requested_by' => 'system', 'requested_id' => -1];
			}

			return ['id' => 3, 'name' => 'Traffic', 'template_id' => 1, 'start_date' => '2026-01-01', 'end_date' => '2026-01-31', 'email_subject' => '', 'email_body' => '', 'email_format' => 'None'];
		};

		ob_start();
		$result = reportit_prepare_store_report_results(3, 8, time());
		ob_end_clean();

		$GLOBALS['__test_db_fetch_row_prepared'] = null;
		$GLOBALS['config']['cacti_version']      = $saved;

		expect($result)->toBe('')
			->and($GLOBALS['__test_sql_saves'][0]['table'])->toBe('reports_log')
			->and($GLOBALS['__test_sql_saves'][0]['row'])->toMatchArray(['name' => 'Traffic', 'source' => 'reportit', 'source_id' => 3]);
	});
});

describe('retrying a report whose mail failed', function () {
	afterEach(function () {
		unset($GLOBALS['__test_db_fetch_assoc']);
	});

	beforeEach(function () {
		reportit_test_store_result();

		$GLOBALS['__test_db_calls']  = [];
		$GLOBALS['__test_cacti_log'] = [];
	});

	function reportit_test_retry_writes(): array {
		return array_values(array_map(fn ($call) => [preg_replace('/\s+/', ' ', $call['sql']), $call['params']],
			array_filter($GLOBALS['__test_db_calls'], fn ($call) => $call['fn'] === 'db_execute_prepared')));
	}

	it('sends a retry under the report lock, drops a cleared or replaced one and defers one that finds the report running', function () {
		if (!function_exists('register_process_start')) {
			function register_process_start($tasktype, $taskname, $taskid = 0, $timeout = 300) {
				$GLOBALS['__test_locks'][] = "lock $tasktype $taskname $taskid";

				return $GLOBALS['__test_lock_free'];
			}

			function unregister_process($tasktype, $taskname, $taskid = 0, $pid = -1) {
				$GLOBALS['__test_locks'][] = "unlock $tasktype $taskname $taskid";

				return true;
			}
		}

		if (!defined('CACTI_VERSION')) {
			define('CACTI_VERSION', '1.2.32');
		}

		$saved = $GLOBALS['config']['cacti_version'];

		$GLOBALS['config']['cacti_version'] = '1.2.32';
		$GLOBALS['__test_sql_saves']        = [];
		$GLOBALS['__test_locks']            = [];
		$GLOBALS['__test_lock_free']        = true;

		$retries    = 0;
		$started    = '2026-12-16 06:00:00';
		$generation = strtotime($started);

		$GLOBALS['__test_db_fetch_row_prepared'] = function ($sql, $params) use (&$retries, &$started) {
			if (strpos($sql, 'user_auth') !== false) {
				return [];
			}

			if (strpos($sql, 'SELECT retry_count, last_started') !== false) {
				return ['retry_count' => $retries, 'last_started' => $started];
			}

			if (strpos($sql, 'reports_queued') !== false) {
				return ['name' => 'Traffic', 'notification' => '', 'request_type' => 1, 'requested_by' => 'system', 'requested_id' => -1];
			}

			return ['id' => 3, 'name' => 'Traffic', 'template_id' => 1, 'start_date' => '2026-01-01', 'end_date' => '2026-01-31', 'email_subject' => '', 'email_body' => '', 'email_format' => 'None'];
		};

		ob_start();
		$cleared = reportit_send_retry(3, 8, time(), $generation);

		$retries = 2;

		$sent = reportit_send_retry(3, 8, time(), $generation);

		// a newer run that failed as well has its own retries
		$started = '2026-12-17 06:00:00';

		$replaced = reportit_send_retry(3, 8, time(), $generation);

		// a save between reading the retry and claiming it
		$started = '2026-12-16 06:00:00';

		$GLOBALS['__test_db_affected_rows'] = 0;

		$raced = reportit_send_retry(3, 8, time(), $generation);

		unset($GLOBALS['__test_db_affected_rows']);
		ob_end_clean();

		$GLOBALS['__test_lock_free'] = false;
		$GLOBALS['__test_db_calls']  = [];

		$deferred = reportit_send_retry(3, 8, time(), $generation);

		$GLOBALS['__test_db_fetch_row_prepared'] = null;
		$GLOBALS['config']['cacti_version']      = $saved;

		$writes = reportit_test_retry_writes();

		expect([$cleared, $sent, $replaced, $raced, $deferred])->toBe([false, true, false, false, false])
			->and($GLOBALS['__test_locks'])->toBe([
				'lock reportit report 3', 'unlock reportit report 3',
				'lock reportit report 3', 'unlock reportit report 3',
				'lock reportit report 3', 'unlock reportit report 3',
				'lock reportit report 3', 'unlock reportit report 3',
				'lock reportit report 3',
			])
			->and(array_column($GLOBALS['__test_sql_saves'], 'table'))->toBe(['reports_log'])
			->and($writes)->toBe([[
				'UPDATE plugin_reportit_reports SET retry_time = ? WHERE id = ? AND retry_count > 0 AND retry_time = 0 AND last_started = ?',
				[$writes[0][1][0], 3, '2026-12-16 06:00:00'],
			]]);
	});

	it('reads the generation of a report from the start of its last calculation', function () {
		expect(reportit_run_generation(['last_started' => '2026-12-16 06:00:00']))->toBe(strtotime('2026-12-16 06:00:00'))
			->and(reportit_run_generation(['last_started' => '0000-00-00 00:00:00']))->toBe(0)
			->and(reportit_run_generation([]))->toBe(0);
	});

	it('tries three more times, after 5, 15 and 45 minutes, and then waits for the next run', function () {
		$now    = 1700000000;
		$report = ['id' => 3, 'name' => 'Traffic', 'next_start' => date('Y-m-d H:i:s', $now + 86400)];

		foreach ([0, 1, 2, 3] as $retries) {
			reportit_plan_retry($report + ['retry_count' => $retries], $now);
		}

		$plan  = 'UPDATE plugin_reportit_reports SET retry_count = ?, retry_time = ? WHERE id = ? AND retry_time = ?';
		$clear = 'UPDATE plugin_reportit_reports SET retry_count = 0, retry_time = 0 WHERE id = ?';

		expect(reportit_test_retry_writes())->toBe([
			[$plan, [1, $now + 300, 3, REPORTIT_RETRY_SENDING]],
			[$plan, [2, $now + 900, 3, REPORTIT_RETRY_SENDING]],
			[$plan, [3, $now + 2700, 3, REPORTIT_RETRY_SENDING]],
			[$clear, [3]],
		])
			->and($GLOBALS['__test_cacti_log'][0])->toBe("NOTE: ReportIt Report 'Traffic' was not sent. Retry 1 of 3 is due at " . date('Y-m-d H:i:s', $now + 300) . '.')
			->and($GLOBALS['__test_cacti_log'][3])->toBe("WARNING: ReportIt Report 'Traffic' was not sent. Attempts: 4. Its next run is due at " . date('Y-m-d H:i:s', $now + 86400) . '.');
	});

	it('waits for the next run when it comes before the retry', function () {
		$now = 1700000000;

		reportit_plan_retry(['id' => 3, 'name' => 'Traffic', 'retry_count' => 1, 'next_start' => date('Y-m-d H:i:s', $now + 600)], $now);

		expect(reportit_test_retry_writes())->toBe([['UPDATE plugin_reportit_reports SET retry_count = 0, retry_time = 0 WHERE id = ?', [3]]])
			->and($GLOBALS['__test_cacti_log'][0])->toContain('Attempts: 2.');
	});

	it('retries a report without a next run', function () {
		reportit_plan_retry(['id' => 3, 'name' => 'Traffic', 'retry_count' => 0, 'next_start' => '0000-00-00 00:00:00'], 1700000000);

		expect(reportit_test_retry_writes()[0][1])->toBe([1, 1700000300, 3, REPORTIT_RETRY_SENDING]);
	});

	it('plans no retry for a report that was saved while its mail was sent', function () {
		$GLOBALS['__test_db_affected_rows'] = 0;

		reportit_plan_retry(['id' => 3, 'name' => 'Traffic', 'retry_count' => 1, 'next_start' => '0000-00-00 00:00:00'], 1700000000);

		unset($GLOBALS['__test_db_affected_rows']);

		expect($GLOBALS['__test_cacti_log'])->toBe(["NOTE: ReportIt Report 'Traffic' was not sent, and was changed while it was sent, so no retry is planned."]);
	});

	it('does not see a report whose mail is being sent as a due retry', function () {
		expect(reportit_retry_is_due(['retry_time' => REPORTIT_RETRY_SENDING], 1700000000))->toBeFalse()
			->and(reportit_retry_is_due(['retry_time' => 1699999999], 1700000000))->toBeTrue()
			->and(reportit_retry_is_due(['retry_time' => 0], 1700000000))->toBeFalse();
	});

	it('plans a retry when the mail server refuses the report, and starts over once it is sent', function () {
		if (!defined('CACTI_VERSION')) {
			define('CACTI_VERSION', '1.2.32');
		}

		$saved = $GLOBALS['config']['cacti_version'];

		$GLOBALS['config']['cacti_version'] = '1.2.32';

		$retry_count = 0;
		$queued      = true;
		$no_data     = false;

		$GLOBALS['__test_db_fetch_row_prepared'] = function ($sql, $params) use (&$retry_count, &$queued, &$no_data) {
			if (strpos($sql, 'user_auth') !== false || ($no_data && strpos($sql, 'template_name') !== false)) {
				return [];
			}

			if (strpos($sql, 'reports_queued') !== false) {
				return $queued && $params === [8] ? ['name' => 'Traffic', 'notification' => json_encode(['email' => ['to_email' => 'a@x']]), 'request_type' => 1, 'requested_by' => 'system', 'requested_id' => -1] : [];
			}

			return ['id' => 3, 'name' => 'Traffic', 'template_id' => 1, 'start_date' => '2026-01-01', 'end_date' => '2026-01-31', 'email_subject' => '', 'email_body' => '', 'email_format' => 'None', 'retry_count' => $retry_count, 'next_start' => date('Y-m-d H:i:s', time() + 86400)];
		};

		$GLOBALS['__test_mailer_error'] = 'SMTP Error: 550 refused';

		ob_start();
		reportit_prepare_store_report_results(3, 8, time());

		unset($GLOBALS['__test_mailer_error']);

		$refused = reportit_test_retry_writes();

		// a run that is not queued has no retry to plan or forget
		$GLOBALS['__test_db_calls'] = [];

		reportit_prepare_store_report_results(3, 0, time());

		$manual = reportit_test_retry_writes();

		// a queued run whose mail result is not known only drops its mark
		$GLOBALS['__test_db_calls'] = [];

		$queued = false;

		reportit_prepare_store_report_results(3, 8, time());

		$unknown = reportit_test_retry_writes();

		// a queued run without data to send drops its mark as well
		$GLOBALS['__test_db_calls'] = [];

		$queued  = true;
		$no_data = true;

		$export_failed = reportit_prepare_store_report_results(3, 8, time());

		$empty = reportit_test_retry_writes();

		$GLOBALS['__test_db_calls'] = [];

		$no_data     = false;
		$retry_count = 2;

		reportit_prepare_store_report_results(3, 8, time());
		ob_end_clean();

		$GLOBALS['__test_db_fetch_row_prepared'] = null;
		$GLOBALS['config']['cacti_version']      = $saved;

		$mark   = 'UPDATE plugin_reportit_reports SET retry_time = ? WHERE id = ? AND retry_count = ? AND retry_time <> ?';
		$unmark = ['UPDATE plugin_reportit_reports SET retry_time = 0 WHERE id = ? AND retry_time = ?', [3, REPORTIT_RETRY_SENDING]];

		expect($refused[0])->toBe([$mark, [REPORTIT_RETRY_SENDING, 3, 0, REPORTIT_RETRY_SENDING]])
			->and($refused[1][0])->toBe('UPDATE plugin_reportit_reports SET retry_count = ?, retry_time = ? WHERE id = ? AND retry_time = ?')
			->and($refused[1][1][0])->toBe(1)
			->and($manual)->toBeEmpty()
			->and($unknown)->toBe([$refused[0], $unmark])
			->and($export_failed)->toBe('Export Failed')
			->and($empty)->toBe([$refused[0], $unmark])
			->and(reportit_test_retry_writes())->toBe([
				[$mark, [REPORTIT_RETRY_SENDING, 3, 2, REPORTIT_RETRY_SENDING]],
				['UPDATE plugin_reportit_reports SET retry_count = 0, retry_time = 0 WHERE id = ?', [3]],
			]);
	});
});

describe('report and template states', function () {
	afterEach(function () {
		$GLOBALS['__test_db_fetch_cell_prepared'] = null;
	});

	it('reads a locked template as 1 and an unlocked one as 0', function () {
		foreach (['on' => 1, '1' => 1, '' => 0, false => 0] as $locked => $status) {
			$GLOBALS['__test_db_fetch_cell_prepared'] = fn ($sql, $params) => $locked;

			expect(get_template_status(1))->toBe($status);
		}
	});

	it('reads the state of a report, 0 when it is gone', function () {
		$GLOBALS['__test_db_fetch_cell_prepared'] = fn ($sql, $params) => '2';
		expect(stat_process(1))->toBe(2);

		$GLOBALS['__test_db_fetch_cell_prepared'] = fn ($sql, $params) => '';
		expect(stat_process(1))->toBe(0);
	});
});
