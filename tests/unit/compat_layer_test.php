<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * The Cacti 1.2 compatibility layer in lib/funct_compat.php: the copies of
 * the Cacti 1.3 scheduler and report queue, and the reportit_* functions that
 * pick between them and core.
 *
 * This file sorts before the other unit tests on purpose: the first test loads
 * setup.php, so its top-level code is measured inside a test.
 */

function reportit_test_cacti_version(string $version): void {
	$GLOBALS['config']['cacti_version'] = $version;
}

function reportit_test_db_writes(): array {
	return array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => in_array($call['fn'], ['db_execute', 'db_execute_prepared'], true)));
}

beforeEach(function () {
	$GLOBALS['__reportit_cacti_version'] ??= $GLOBALS['config']['cacti_version'];

	$GLOBALS['__test_db_calls']   = [];
	$GLOBALS['__test_messages']   = [];
	$GLOBALS['__test_sql_saves']  = [];
	$GLOBALS['__test_mails']      = [];
	$GLOBALS['__test_commands']   = [];

	// queued without a signed in user unless a test signs one in
	unset($_SESSION['sess_user_id']);

	reportit_test_cacti_version('1.2.32');
});

afterEach(function () {
	$GLOBALS['config']['cacti_version'] = $GLOBALS['__reportit_cacti_version'];

	unset($GLOBALS['__test_sql_save_return']);

	$_SESSION['sess_user_id'] = 1;

	$GLOBALS['__test_db_fetch_row_prepared']  = null;
	$GLOBALS['__test_db_fetch_cell_prepared'] = null;
	$GLOBALS['__test_db_column_exists']       = null;
	$GLOBALS['__test_db_fetch_assoc']         = null;
	$GLOBALS['__test_read_config_option']     = null;
});

describe('loading', function () {
	it('loads the compatibility layer with setup.php and keeps the core path constants', function () {
		require_once __DIR__ . '/../../setup.php';

		expect(function_exists('reportit_cacti_pre13'))->toBeTrue()
			->and(CACTI_PATH_BASE)->toBe($GLOBALS['config']['base_path'])
			->and(defined('CACTI_PATH_URL'))->toBeTrue();
	});

	it('works the core path constants out of the Cacti 1.2 configuration', function () {
		expect(reportit_core_path_constants(['base_path' => '/var/www/cacti/', 'url_path' => '/cacti/', 'library_path' => '/var/www/cacti/lib']))->toBe([
			'CACTI_PATH_BASE'    => '/var/www/cacti',
			'CACTI_PATH_URL'     => '/cacti/',
			'CACTI_PATH_LIBRARY' => '/var/www/cacti/lib',
		]);

		$defaults = reportit_core_path_constants([]);

		expect($defaults['CACTI_PATH_BASE'])->toBe(dirname(__DIR__, 4))
			->and($defaults['CACTI_PATH_URL'])->toBe('/')
			->and($defaults['CACTI_PATH_LIBRARY'])->toBe(dirname(__DIR__, 4) . '/lib');
	});
});

describe('reportit_cacti_pre13', function () {
	it('follows the configured Cacti version', function () {
		reportit_test_cacti_version('1.2.32');
		expect(reportit_cacti_pre13())->toBeTrue();

		reportit_test_cacti_version('1.3.0');
		expect(reportit_cacti_pre13())->toBeFalse();
	});

	it('falls back to CACTI_VERSION, and to Cacti 1.3 when neither is known', function () {
		reportit_test_cacti_version('');

		if (!defined('CACTI_VERSION')) {
			expect(reportit_cacti_pre13())->toBeFalse();

			define('CACTI_VERSION', '1.2.32');
		}

		expect(reportit_cacti_pre13())->toBe(version_compare(CACTI_VERSION, '1.3', '<'));
	});
});

describe('dispatch', function () {
	it('uses the ReportIt copies on Cacti 1.2', function () {
		expect(reportit_scheduler_form())->toHaveKeys(['sched_type', 'start_at', 'recur_every', 'run_limit', 'orig_start_at'])
			->and(reportit_scheduler_form()['sched_type']['array'])->toBe(reportit_schedule_types());

		expect(reportit_scheduler_augment_save(['name' => 'r'], ['sched_type' => '1', 'start_at' => '']))->toMatchArray(['sched_type' => '1'])
			->and(reportit_scheduler_is_time_to_start(['id' => 1, 'sched_type' => 1, 'start_at' => '', 'next_start' => '']))->toBeFalse()
			->and(reportit_reports_run(9))->toBeFalse()
			->and(reportit_get_notification_emails(0))->toBe('');

		$GLOBALS['__test_sql_save_return'] = 5;

		expect(reportit_reports_queue('r', 1, 'reportit', 3, 'php poller_reportit.php', []))->toBe(5);

		$raw  = [];
		$text = '';

		reportit_reports_log_and_notify(9, time(), 'html', 'reportit', 3, 's', $raw, $text, $text, $text);

		expect($GLOBALS['__test_sql_saves'])->toHaveCount(1);

		ob_start();
		reportit_scheduler_javascript();
		expect(ob_get_clean())->toContain('setSchedule');
	});

	it('uses the Cacti 1.3 scheduler from Cacti 1.3 on', function () {
		global $sched_types, $heartbeats;

		if (!is_file(CACTI_PATH_BASE . '/lib/api_scheduler.php')) {
			$this->markTestSkipped('Cacti 1.2 has no scheduler of its own.');
		}

		if (!defined('SCHEDULE_MANUAL')) {
			define('SCHEDULE_MANUAL', 1);
		}

		$sched_types = ['core'];
		$heartbeats  = [];

		reportit_test_cacti_version('1.3.0');

		expect(reportit_scheduler_form()['sched_type']['array'])->toBe(['core']);
	});
});

describe('the scheduler form', function () {
	it('offers the Cacti 1.3 schedule types and fields', function () {
		global $heartbeats;

		$heartbeats = [20 => '20 Seconds'];

		$form = reportit_compat_scheduler_form();

		expect(array_keys(reportit_schedule_types()))->toBe([1, 6, 2, 3, 4, 5])
			->and($form['day_of_month']['array'][31])->toBe('31')
			->and($form['day_of_month']['array'][32])->toBe('Last')
			->and($form['recur_every']['array'])->toBe([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5', 6 => '6', 7 => '7'])
			->and($form['run_limit']['array'])->toBe([20 => '20 Seconds']);

		$heartbeats = null;

		expect(reportit_compat_scheduler_form()['run_limit']['array'])->toBe([]);
	});

	it('prints the JavaScript of the scheduler fields with JSON encoded labels', function () {
		ob_start();
		reportit_compat_scheduler_javascript();
		$script = ob_get_clean();

		expect($script)->toContain('"day_of_week":[7,"Select the days(s) of the week",54,90,385]')
			->toContain('{"2":"Rerun Every X Days","3":"Rerun Every X Weeks","6":"Rerun Every X Hours"}')
			->toContain('datetimepicker')
			->toContain("<script type='text/javascript' ")
			->toContain("label.data('original')");
	});
});

describe('saving a schedule', function () {
	it('disables a weekly report without days', function () {
		$save = reportit_compat_scheduler_augment_save(['name' => 'Weekly', 'enabled' => 'on'], ['sched_type' => '3', 'start_at' => '2026-01-01 08:00']);

		expect($save['enabled'])->toBe('')
			->and($GLOBALS['__test_messages'][0]['text'])->toContain('day of the week.  Disabling Report Weekly!');
	});

	it('disables a monthly report without months or days', function () {
		$save = reportit_compat_scheduler_augment_save(['name' => 'Monthly'], ['sched_type' => '4', 'start_at' => '2026-01-01 08:00', 'month' => ['1']]);

		expect($save['enabled'])->toBe('')
			->and($save['month'])->toBe('1')
			->and($GLOBALS['__test_messages'][0]['text'])->toContain('Months and Days of Month');
	});

	it('disables a monthly on day report without weeks', function () {
		$save = reportit_compat_scheduler_augment_save([], ['sched_type' => '5', 'start_at' => '2026-01-01 08:00', 'month' => ['1'], 'monthly_day' => ['2']]);

		expect($save['enabled'])->toBe('')
			->and($GLOBALS['__test_messages'][0]['text'])->toContain('Weeks of Months');
	});

	it('keeps only digits and commas in the multi-select fields', function () {
		$save = reportit_compat_scheduler_augment_save([], ['sched_type' => '1', 'start_at' => '', 'day_of_week' => ['1', '7'], 'monthly_week' => 'not-a-list']);

		expect($save['day_of_week'])->toBe('1,7')
			->and($save['monthly_week'])->toBe('')
			->and($save)->not->toHaveKey('next_start');
	});

	it('keeps the pending run of a report whose schedule did not change, such as a rename', function () {
		$stored = ['sched_type' => '6', 'start_at' => '2026-01-01 10:00', 'recur_every' => '2', 'day_of_week' => '', 'month' => '', 'day_of_month' => '', 'monthly_week' => '', 'monthly_day' => '', 'next_start' => '2026-01-01 12:00:00'];

		$GLOBALS['__test_db_fetch_row_prepared'] = fn ($sql, $params) => $params === [5] ? $stored : [];

		$save = reportit_compat_scheduler_augment_save(['id' => 5, 'name' => 'Renamed'], ['sched_type' => '6', 'start_at' => '2026-01-01 10:00', 'recur_every' => '2']);

		expect($save)->not->toHaveKey('next_start');

		// a changed recurrence, a stored schedule without a run and a new report are recalculated
		$changed = reportit_compat_scheduler_augment_save(['id' => 5], ['sched_type' => '6', 'start_at' => '2026-01-01 10:00', 'recur_every' => '3']);
		$next    = strtotime($changed['next_start']);

		expect($next)->toBeGreaterThan(time() - 1)
			->and(($next - strtotime('2026-01-01 10:00')) % (3 * 3600))->toBe(0);

		$stored['next_start'] = '0000-00-00 00:00:00';

		$GLOBALS['__test_db_fetch_row_prepared'] = fn ($sql, $params) => $params === [5] ? $stored : [];

		expect(reportit_compat_scheduler_augment_save(['id' => 5], ['sched_type' => '6', 'start_at' => '2026-01-01 10:00', 'recur_every' => '2']))->toHaveKey('next_start')
			->and(reportit_compat_scheduler_augment_save(['id' => 6], ['sched_type' => '6', 'start_at' => '2026-01-01 10:00', 'recur_every' => '2']))->toHaveKey('next_start');
	});

	it('starts a new schedule at its start when that is ahead, and has no run without a readable start', function () {
		$start = date('Y-m-d H:i:s', time() + 7200);

		expect(reportit_compat_scheduler_augment_save([], ['sched_type' => '2', 'start_at' => $start])['next_start'])->toBe($start)
			->and(reportit_compat_scheduler_augment_save([], ['sched_type' => '2', 'start_at' => 'whenever'])['next_start'])->toBe('0000-00-00 00:00:00');
	});
});

describe('the next run of a schedule', function () {
	beforeEach(function () {
		$this->timezone = date_default_timezone_get();

		date_default_timezone_set('UTC');
	});

	afterEach(function () {
		date_default_timezone_set($this->timezone);
	});

	function reportit_test_next_run(array $schedule, string $after): string {
		$next = reportit_compat_scheduler_next_run($schedule + ['start_at' => '2026-03-02 08:00:00', 'recur_every' => 1], strtotime($after));

		return $next === false ? 'none' : date('D Y-m-d H:i', $next);
	}

	it('steps hourly and daily schedules from their start, and never runs before it', function () {
		expect(reportit_test_next_run(['sched_type' => 6, 'recur_every' => 3], '2026-03-02 12:30'))->toBe('Mon 2026-03-02 14:00')
			->and(reportit_test_next_run(['sched_type' => 3, 'day_of_week' => '2', 'recur_every' => 999999999], '2026-03-03 09:00'))->toBe('Mon 2026-04-20 08:00')
			->and(reportit_test_next_run(['sched_type' => 2, 'recur_every' => 0], '2026-03-05 08:00'))->toBe('Fri 2026-03-06 08:00')
			->and(reportit_test_next_run(['sched_type' => 2], '2026-01-01 00:00'))->toBe('Mon 2026-03-02 08:00');
	});

	it('keeps the time of day of a daily schedule across a daylight saving change', function () {
		date_default_timezone_set('America/New_York');

		expect(reportit_test_next_run(['sched_type' => 2, 'start_at' => '2026-03-06 08:00:00'], '2026-03-09 07:00'))->toBe('Mon 2026-03-09 08:00')
			->and(reportit_test_next_run(['sched_type' => 2, 'start_at' => '2026-10-30 08:00:00', 'recur_every' => 2], '2026-11-02 08:30'))->toBe('Tue 2026-11-03 08:00')
			->and(reportit_test_next_run(['sched_type' => 6, 'start_at' => '2026-03-08 00:00:00'], '2026-03-08 01:30'))->toBe('Sun 2026-03-08 03:00');
	});

	it('runs weekly schedules on the selected days of every recurring week', function () {
		expect(reportit_test_next_run(['sched_type' => 3, 'day_of_week' => '2,4,9'], '2026-03-03 09:00'))->toBe('Wed 2026-03-04 08:00')
			->and(reportit_test_next_run(['sched_type' => 3, 'day_of_week' => '2,4', 'recur_every' => 2], '2026-03-04 09:00'))->toBe('Mon 2026-03-16 08:00')
			->and(reportit_test_next_run(['sched_type' => 3, 'day_of_week' => '0,8'], '2026-03-04 09:00'))->toBe('none');
	});

	it('skips a day of the month that a month does not have instead of rolling it over', function () {
		expect(reportit_test_next_run(['sched_type' => 4, 'month' => '1,2,3,13', 'day_of_month' => '31'], '2026-03-02 08:00'))->toBe('Tue 2026-03-31 08:00')
			->and(reportit_test_next_run(['sched_type' => 4, 'month' => '2', 'day_of_month' => '31'], '2026-03-02 08:00'))->toBe('none')
			->and(reportit_test_next_run(['sched_type' => 4, 'month' => '2', 'day_of_month' => '32'], '2026-03-02 08:00'))->toBe('Sun 2027-02-28 08:00');
	});

	it('runs a monthly on day schedule on the named weekday of the named week', function () {
		expect(reportit_test_next_run(['sched_type' => 5, 'month' => '3,4', 'monthly_week' => '1,9', 'monthly_day' => '2,8'], '2026-03-02 09:00'))->toBe('Mon 2026-04-06 08:00')
			->and(reportit_test_next_run(['sched_type' => 5, 'month' => '3', 'monthly_week' => '32', 'monthly_day' => '1'], '2026-03-02 09:00'))->toBe('Sun 2026-03-29 08:00');
	});

	it('starts a monthly schedule in the year of its start, not before', function () {
		expect(reportit_test_next_run(['sched_type' => 4, 'month' => '1', 'day_of_month' => '1', 'start_at' => '2028-06-01 06:00:00'], '2026-03-02 09:00'))->toBe('Mon 2029-01-01 06:00')
			->and(reportit_test_next_run(['sched_type' => 4, 'month' => '7', 'day_of_month' => '1', 'start_at' => '2028-06-01 06:00:00'], '2026-03-02 09:00'))->toBe('Sat 2028-07-01 06:00');
	});

	it('finds 29 February in the next leap year, past a century that is not one', function () {
		expect(reportit_test_next_run(['sched_type' => 4, 'month' => '2', 'day_of_month' => '29'], '2026-03-02 09:00'))->toBe('Tue 2028-02-29 08:00')
			->and(reportit_test_next_run(['sched_type' => 4, 'month' => '2', 'day_of_month' => '29', 'start_at' => '2096-03-01 08:00:00'], '2096-03-01 09:00'))->toBe('Fri 2104-02-29 08:00');
	});

	it('takes the next start for the start of a report migrated without one', function () {
		expect(reportit_test_next_run(['sched_type' => 2, 'start_at' => null, 'next_start' => '2026-03-05 06:00:00'], '2026-03-06 07:00'))->toBe('Sat 2026-03-07 06:00')
			->and(reportit_test_next_run(['sched_type' => 2, 'start_at' => '', 'next_start' => '0000-00-00 00:00:00'], '2026-03-06 07:00'))->toBe('none')
			->and(reportit_test_next_run(['sched_type' => 4, 'month' => '4', 'day_of_month' => '1', 'start_at' => '', 'next_start' => '2026-03-05 06:00:00'], '2026-03-06 07:00'))->toBe('Wed 2026-04-01 06:00')
			->and(reportit_test_next_run(['sched_type' => 5, 'month' => '4', 'monthly_week' => '1', 'monthly_day' => '2', 'start_at' => '', 'next_start' => '2026-03-05 06:00:00'], '2026-03-06 07:00'))->toBe('Mon 2026-04-06 06:00');
	});

	it('has no run for a manual schedule or an unreadable start', function () {
		expect(reportit_test_next_run(['sched_type' => 1], '2026-03-02 09:00'))->toBe('none')
			->and(reportit_test_next_run(['sched_type' => 2, 'start_at' => 'never'], '2026-03-02 09:00'))->toBe('none');
	});
});

describe('checking whether a schedule is due', function () {
	it('does not start a manual report, one without a readable start, or one starting later', function () {
		$later = date('Y-m-d H:i:s', time() + 86400 * 400);

		expect(reportit_compat_scheduler_is_time_to_start(['id' => 1, 'sched_type' => 1, 'start_at' => '2020-01-01 00:00'], 't'))->toBeFalse()
			->and(reportit_compat_scheduler_is_time_to_start(['id' => 1, 'sched_type' => 2, 'start_at' => 'never'], 't'))->toBeFalse()
			->and(reportit_compat_scheduler_is_time_to_start(['id' => 1, 'sched_type' => 4, 'month' => '1,2,3,4,5,6,7,8,9,10,11,12', 'day_of_month' => '1', 'start_at' => $later, 'next_start' => '2020-01-01 00:00:00'], 't'))->toBeFalse()
			->and(reportit_test_db_writes())->toBeEmpty();
	});

	it('starts a report whose run has come and stores the following run', function () {
		$start = strtotime('-10 days -1 hour');

		expect(reportit_compat_scheduler_is_time_to_start(['id' => 7, 'sched_type' => 2, 'recur_every' => 1, 'start_at' => date('Y-m-d H:i:s', $start), 'next_start' => date('Y-m-d H:i:s', time() - 60)], 'plugin_reportit_reports'))->toBeTrue();

		$write = reportit_test_db_writes()[0];

		// with its seconds, so a check before them does not run it early and again
		expect($write['sql'])->toContain('UPDATE plugin_reportit_reports')
			->and($write['params'][1])->toBe(7)
			->and(strtotime($write['params'][0]))->toBeGreaterThan(time() - 60)
			->and(substr($write['params'][0], -2))->toBe(date('s', $start));
	});

	it('starts a report at the exact second of its run', function () {
		$now = date('Y-m-d H:i:s');

		expect(reportit_compat_scheduler_is_time_to_start(['id' => 3, 'sched_type' => 4, 'month' => '1,2,3,4,5,6,7,8,9,10,11,12', 'day_of_month' => '1,32', 'start_at' => '2020-01-01 06:00:00', 'next_start' => $now], 't'))->toBeTrue()
			->and(strtotime(reportit_test_db_writes()[0]['params'][0]))->toBeGreaterThan(strtotime($now));
	});

	it('runs a report never checked before from its start, and a migrated one from its next start', function () {
		expect(reportit_compat_scheduler_is_time_to_start(['id' => 1, 'sched_type' => 6, 'recur_every' => 1, 'start_at' => '2020-01-01 00:00', 'next_start' => null], 't'))->toBeTrue()
			->and(reportit_compat_scheduler_is_time_to_start(['id' => 1, 'sched_type' => 2, 'recur_every' => 1, 'start_at' => null, 'next_start' => date('Y-m-d H:i:s', time() - 60)], 't'))->toBeTrue();
	});

	it('does not start a report before its run, or one that has no following run', function () {
		expect(reportit_compat_scheduler_is_time_to_start(['id' => 1, 'sched_type' => 2, 'recur_every' => 1, 'start_at' => '2020-01-01 00:00', 'next_start' => date('Y-m-d H:i:s', time() + 600)], 't'))->toBeFalse()
			->and(reportit_compat_scheduler_is_time_to_start(['id' => 2, 'sched_type' => 3, 'recur_every' => 1, 'day_of_week' => '0,8', 'start_at' => '2020-01-01 00:00', 'next_start' => ''], 't'))->toBeFalse()
			->and(reportit_test_db_writes())->toBeEmpty();
	});

	it('looks into next year once this year has passed', function () {
		$now  = strtotime(date('Y') . '-06-15 12:00:00');
		$next = reportit_compat_scheduler_calculate_next_start(['sched_type' => 4, 'month' => '1', 'day_of_month' => '1', 'start_at' => '2020-01-01 00:00:00'], $now);

		expect(date('Y-m-d H:i', $next))->toBe((date('Y') + 1) . '-01-01 00:00');
	});
});

describe('the report queue', function () {
	it('queues a report for the signed in user', function () {
		$_SESSION['sess_user_id'] = 4;

		$GLOBALS['__test_db_fetch_cell_prepared'] = fn ($sql, $params) => $params === [4] ? 'alice' : '';
		$GLOBALS['__test_sql_save_return']        = 11;

		expect(reportit_compat_reports_queue('Traffic', 0, 'reportit', 3, 'php run', ['email' => ['to_email' => 'a@b']]))->toBe(11);

		$row = $GLOBALS['__test_sql_saves'][0];

		expect($row['table'])->toBe('reports_queued')
			->and($row['row'])->toMatchArray(['name' => 'Traffic', 'source_id' => 3, 'status' => 'pending', 'requested_by' => 'alice', 'requested_id' => 4, 'notification' => '{"email":{"to_email":"a@b"}}'])
			->and($GLOBALS['__test_messages'][0]['id'])->toBe('report_scheduled');
	});

	it('queues a report for an unknown user and tells them when it fails', function () {
		$_SESSION['sess_user_id']          = 5;
		$GLOBALS['__test_sql_save_return'] = 0;

		reportit_compat_reports_queue('Traffic', 0, 'reportit', 3, 'php run', []);

		expect($GLOBALS['__test_sql_saves'][0]['row']['requested_by'])->toBe('unknown')
			->and($GLOBALS['__test_messages'][0]['id'])->toBe('report_not_scheduled');
	});

	it('queues a scheduled report for the system without messages', function () {
		$GLOBALS['__test_sql_save_return'] = 2;
		reportit_compat_reports_queue('Traffic', 1, 'reportit', 3, 'php run', []);

		$GLOBALS['__test_sql_save_return'] = false;
		expect(reportit_compat_reports_queue('Traffic', 1, 'reportit', 3, 'php run', []))->toBeFalse();

		expect($GLOBALS['__test_sql_saves'][0]['row'])->toMatchArray(['requested_by' => 'system', 'requested_id' => -1])
			->and($GLOBALS['__test_messages'])->toBeEmpty();
	});

	it('leaves a report another scheduled worker has already claimed', function () {
		$GLOBALS['__test_db_fetch_row_prepared'] = fn ($sql, $params) => ['id' => 8, 'name' => 'Traffic', 'source' => 'reportit', 'source_id' => 3, 'run_command' => 'php', 'run_timeout' => 0];
		$GLOBALS['__test_db_affected_rows']      = 0;

		expect(reportit_compat_reports_run(8))->toBeFalse();

		unset($GLOBALS['__test_db_affected_rows']);

		$claim = reportit_test_db_writes()[0];

		expect($claim['sql'])->toContain('AND status = ?')
			->and($claim['params'][3])->toBe('pending')
			->and($GLOBALS['__test_commands'])->toBeEmpty()
			->and(reportit_test_db_writes())->toHaveCount(1);
	});

	it('lets a queued report run for the Maximum Execution Time instead of the queue default', function () {
		$GLOBALS['__test_sql_save_return'] = 5;

		reportit_reports_queue('Traffic', 1, 'reportit', 3, 'php run', []);

		$GLOBALS['__test_read_config_option'] = fn ($name) => $name === 'reportit_met' ? '900' : '';

		reportit_reports_queue('Traffic', 1, 'reportit', 3, 'php run', []);

		$GLOBALS['__test_sql_save_return'] = 0;

		reportit_reports_queue('Traffic', 1, 'reportit', 3, 'php run', []);

		$timeouts = array_values(array_filter(reportit_test_db_writes(), fn ($call) => strpos($call['sql'], 'run_timeout') !== false));

		expect(array_column($timeouts, 'params'))->toBe([[300, 5], [900, 5]]);
	});

	it('runs a queued report with its report id and queue id, then dequeues it', function () {
		$GLOBALS['__test_db_fetch_row_prepared'] = fn ($sql, $params) => ['id' => 8, 'name' => 'Traffic', 'source' => 'reportit', 'source_id' => 3, 'run_command' => '/usr/bin/php poller_reportit.php', 'run_timeout' => 0];

		expect(reportit_compat_reports_run(8))->toBeTrue();

		$writes = reportit_test_db_writes();

		expect($GLOBALS['__test_commands'][0])->toBe(['command' => '/usr/bin/php poller_reportit.php --report-id=3 --queue-id=8', 'timeout' => 60])
			->and($writes[0]['params'][0])->toBe('running')
			->and($writes[1]['sql'])->toBe('DELETE FROM reports_queued WHERE id = ?')
			->and($writes[1]['params'])->toBe([8]);
	});
});

describe('notifying and logging a report', function () {
	function reportit_test_queued(string $notification): void {
		$GLOBALS['__test_db_fetch_row_prepared'] = function ($sql, $params) use ($notification) {
			if (strpos($sql, 'reports_queued') !== false) {
				return ['name' => 'Traffic', 'notification' => $notification, 'request_type' => 1, 'requested_by' => 'system', 'requested_id' => -1];
			}

			return $params === [6] ? ['emails' => 'list@x', 'bcc_emails' => 'bcc@x', 'reply_to' => ''] : [];
		};
	}

	function reportit_test_notify(array $attachments = []): ?bool {
		$raw  = ['rows' => 1];
		$out  = '<p>raw</p>';
		$html = '<p>html</p>';
		$text = 'text';

		return reportit_compat_reports_log_and_notify(8, time(), 'html', 'reportit', 3, 'Subject', $raw, $out, $html, $text, $attachments, ['X-Test' => '1']);
	}

	it('mails the recipients and a notification list, and logs the output', function () {
		$file = tempnam(sys_get_temp_dir(), 'reportit');
		file_put_contents($file, 'csv');

		reportit_test_queued(json_encode([
			'email'             => ['to_email' => ['a@x'], 'bcc_email' => ['b@x'], 'from' => ['email' => 'r@x', 'name' => 'R']],
			'notification_list' => ['id' => 6, 'reply_to' => 'reply@x'],
		]));

		reportit_test_notify([['attachment' => $file, 'mime_type' => 'text/csv', 'inline' => 'attachment']]);

		unlink($file);

		[$mail, $list] = $GLOBALS['__test_mails'];

		expect($mail)->toMatchArray(['from' => ['email' => 'r@x', 'name' => 'R'], 'to' => ['a@x'], 'bcc' => ['b@x'], 'subject' => 'Subject', 'body' => '<p>html</p>', 'headers' => ['X-Test' => '1']])
			->and($list)->toMatchArray(['to' => 'list@x', 'bcc' => 'bcc@x', 'replyto' => 'reply@x']);

		$log = $GLOBALS['__test_sql_saves'][0];

		expect($log['table'])->toBe('reports_log')
			->and($log['row'])->toMatchArray(['name' => 'Traffic', 'source' => 'reportit', 'source_id' => 3, 'report_raw_data' => '{"rows":1}', 'send_type' => 1])
			->and(json_decode(base64_decode($log['row']['report_attachments'], true), true)[0])->toMatchArray(['attachment' => 'csv', 'inline' => 'inline']);
	});

	it('skips the notifications it cannot send, and still logs the output', function () {
		reportit_test_queued(json_encode(['email' => ['bcc_email' => 'b@x'], 'notification_list' => ['id' => 7], 'pager' => ['id' => 1], 'broken' => 'x']));

		reportit_test_notify();

		expect($GLOBALS['__test_mails'])->toBeEmpty()
			->and($GLOBALS['__test_sql_saves'])->toHaveCount(1);
	});

	it('sends from the Cacti settings, and ignores an unreadable notification', function () {
		$GLOBALS['__test_read_config_option'] = fn ($name) => ['settings_from_email' => 'cacti@x', 'settings_from_name' => 'Cacti'][$name] ?? '';

		reportit_test_queued(json_encode(['email' => ['to_email' => 'a@x']]));
		reportit_test_notify();

		reportit_test_queued('{not json');
		reportit_test_notify();

		reportit_test_queued('');
		reportit_test_notify();

		expect($GLOBALS['__test_mails'])->toHaveCount(1)
			->and($GLOBALS['__test_mails'][0]['from'])->toBe(['email' => 'cacti@x', 'name' => 'Cacti'])
			->and($GLOBALS['__test_sql_saves'])->toHaveCount(3);
	});

	it('does nothing for a report no longer queued', function () {
		expect(reportit_test_notify())->toBeNull()
			->and($GLOBALS['__test_sql_saves'])->toBeEmpty();
	});

	it('is sent again when the notification list cannot be read and nothing was mailed', function () {
		reportit_test_queued(json_encode(['notification_list' => ['id' => 6]]));

		$queued = $GLOBALS['__test_db_fetch_row_prepared'];

		$GLOBALS['__test_db_fetch_row_prepared'] = fn ($sql, $params) => $params === [6] ? false : $queued($sql, $params);

		expect(reportit_test_notify())->toBeFalse()
			->and($GLOBALS['__test_mails'])->toBeEmpty()
			->and($GLOBALS['__test_sql_saves'])->toHaveCount(1);
	});

	it('is not sent again when the notification list cannot be read after a mail was delivered', function () {
		reportit_test_queued(json_encode(['email' => ['to_email' => 'a@x'], 'notification_list' => ['id' => 6]]));

		$queued = $GLOBALS['__test_db_fetch_row_prepared'];

		$GLOBALS['__test_db_fetch_row_prepared'] = fn ($sql, $params) => $params === [6] ? false : $queued($sql, $params);

		expect(reportit_test_notify())->toBeTrue()
			->and($GLOBALS['__test_mails'])->toHaveCount(1);
	});

	it('is not sent again when its notification list was deleted', function () {
		reportit_test_queued(json_encode(['notification_list' => ['id' => 7]]));

		expect(reportit_test_notify())->toBeTrue()
			->and($GLOBALS['__test_mails'])->toBeEmpty();
	});

	it('is sent again when the queued report cannot be read', function () {
		$GLOBALS['__test_db_fetch_row_prepared'] = fn ($sql, $params) => false;

		expect(reportit_test_notify())->toBeFalse()
			->and($GLOBALS['__test_mails'])->toBeEmpty()
			->and($GLOBALS['__test_sql_saves'])->toBeEmpty();
	});

	it('says whether the mail server accepted every mail, and logs the output either way', function () {
		reportit_test_queued(json_encode(['email' => ['to_email' => 'a@x'], 'notification_list' => ['id' => 6]]));

		expect(reportit_test_notify())->toBeTrue();

		$GLOBALS['__test_mailer_error'] = 'SMTP Error: 550 refused';

		$sent = reportit_test_notify();

		unset($GLOBALS['__test_mailer_error']);

		expect($sent)->toBeFalse()
			->and($GLOBALS['__test_mails'])->toHaveCount(4)
			->and($GLOBALS['__test_sql_saves'])->toHaveCount(2);
	});
});

describe('a report the mail server delivered in part', function () {
	// PHPMailer's message once the accepted recipients have the mail
	$failed = 'SMTP Error: The following recipients failed: ';

	// the mailer's own address parsing, from the Cacti under test
	beforeEach(function () {
		$source = file_get_contents(CACTI_PATH_BASE . '/lib/functions.php');

		foreach (['parse_email_details', 'split_emaildetail'] as $function) {
			if (!function_exists($function)) {
				preg_match('/^function ' . $function . '\(.*?^}/ms', $source, $matches);

				eval($matches[0]); // NOSONAR: two functions from the source of the Cacti under test
			}
		}
	});

	afterEach(function () {
		unset($GLOBALS['__test_mailer_error']);
	});

	it('is sent again when the only other addresses never reach the mail server', function (string $to, string $error) use ($failed) {
		reportit_test_queued(json_encode(['email' => ['to_email' => $to]]));

		$GLOBALS['__test_mailer_error'] = $failed . $error;

		expect(reportit_test_notify())->toBeFalse();
	})->with([
		'a list split by semicolons' => ['a@example.com,b@example.com; c@example.com', 'a@example.com: 550 refused'],
		'an address with a space'    => ['a@example.com,john doe@example.com', 'a@example.com: 550 refused'],
		'a domain sent as punycode'  => ['a@example.com,b@münchen.example', 'a@example.com: 550 refusedb@xn--mnchen-3ya.example: 550 refused'],
		'a name without a domain'    => ['a@example.com,postmaster', 'a@example.com: 550 refused'],
		'a domain never converted'   => ['a@example.com,B <b@-ü.example>', 'a@example.com: 550 refused'],
	]);

	it('is not sent again when only a punycode domain was refused', function () use ($failed) {
		reportit_test_queued(json_encode(['email' => ['to_email' => 'a@example.com,b@münchen.example']]));

		$GLOBALS['__test_mailer_error'] = $failed . 'b@xn--mnchen-3ya.example: 550 refused';

		expect(reportit_test_notify())->toBeTrue();
	});

	it('logs which mails failed, with each error', function () use ($failed) {
		reportit_test_queued(json_encode(['email' => ['to_email' => 'a@x,b@x'], 'notification_list' => ['id' => 6]]));

		$GLOBALS['__test_mailer_error'] = fn ($to) => $to === 'list@x' ? 'SMTP Error: data not accepted.' : $failed . 'b@x: 550 refused';
		$GLOBALS['__test_cacti_log']    = [];

		reportit_test_notify();

		expect(end($GLOBALS['__test_cacti_log']))->toContain('email: ' . $failed . 'b@x: 550 refused')
			->and(end($GLOBALS['__test_cacti_log']))->toContain('notification list: SMTP Error: data not accepted.');
	});

	it('is not sent again when one mail reached some of its recipients', function () use ($failed) {
		reportit_test_queued(json_encode(['email' => ['to_email' => [['email' => 'A@x', 'name' => 'A'], 'Bee <b@x>']]]));

		$GLOBALS['__test_mailer_error'] = $failed . 'b@x: 550 no such user';

		expect(reportit_test_notify())->toBeTrue();
	});

	it('is not sent again when one of its mails was delivered', function () {
		reportit_test_queued(json_encode(['email' => ['to_email' => 'a@x'], 'notification_list' => ['id' => 6]]));

		$GLOBALS['__test_mailer_error'] = fn ($to) => $to === 'list@x' ? 'SMTP Error: data not accepted.' : '';

		expect(reportit_test_notify())->toBeTrue();
	});

	it('is sent again when nothing was delivered', function (string $error) {
		reportit_test_queued(json_encode(['email' => ['to_email' => 'a@x,ba@x', 'bcc_email' => ['a@x']]]));

		$GLOBALS['__test_mailer_error'] = $error;

		expect(reportit_test_notify())->toBeFalse();
	})->with([
		'every recipient refused'      => [$failed . 'ba@x: 550 refuseda@x: 550 refused'],
		'no connection to the server'  => ['SMTP Error: Could not connect to SMTP host.'],
		'the message was not accepted' => ['SMTP Error: data not accepted.'],
	]);
});

describe('notification list addresses', function () {
	it('reads the To or Bcc addresses of an enabled list', function () {
		$GLOBALS['__test_db_fetch_cell_prepared'] = fn ($sql, $params) => strpos($sql, 'SELECT bcc_emails') !== false ? ' bcc@x ' : ' to@x ';

		expect(reportit_compat_get_notification_emails(3, 'to'))->toBe('to@x')
			->and(reportit_compat_get_notification_emails(3, 'bcc'))->toBe('bcc@x')
			->and(reportit_compat_get_notification_emails(0, 'to'))->toBe('');
	});

	it('returns nothing for a list THold has disabled', function () {
		if (!function_exists('thold_notification_list_enabled')) {
			function thold_notification_list_enabled($id) {
				return $id != 3;
			}
		}

		$GLOBALS['__test_db_fetch_cell_prepared'] = fn ($sql, $params) => 'to@x';

		expect(reportit_compat_get_notification_emails(3, 'to'))->toBe('')
			->and(reportit_compat_get_notification_emails(4, 'to'))->toBe('to@x');
	});
});

describe('the report queue tables', function () {
	it('creates the Cacti 1.3 tables and adds the column FlowView leaves out', function () {
		reportit_create_report_queue_tables();

		$sql = array_column(reportit_test_db_writes(), 'sql');

		expect($sql)->toHaveCount(3)
			->and($sql[0])->toContain('CREATE TABLE IF NOT EXISTS `reports_queued`')
			->and($sql[1])->toContain('`report_attachments` longblob')
			->and($sql[2])->toContain('ADD COLUMN `report_attachments`');

		$GLOBALS['__test_db_calls']         = [];
		$GLOBALS['__test_db_column_exists'] = fn ($table, $column) => true;

		reportit_create_report_queue_tables();

		expect(reportit_test_db_writes())->toHaveCount(2);
	});

	it('creates them when the plugin is installed on Cacti 1.2 only', function () {
		plugin_reportit_install();

		$created = array_filter(reportit_test_db_writes(), fn ($call) => strpos($call['sql'], 'reports_queued') !== false);

		expect($created)->toHaveCount(1);

		$GLOBALS['__test_db_calls'] = [];

		reportit_test_cacti_version('1.3.0');
		plugin_reportit_install();

		expect(array_filter(reportit_test_db_writes(), fn ($call) => strpos($call['sql'], 'reports_queued') !== false))->toBeEmpty();
	});
});
