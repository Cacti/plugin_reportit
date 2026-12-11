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

	it('starts the schedule over when its start or type changes', function () {
		$post = ['sched_type' => '1', 'start_at' => '2026-01-02 08:00', 'orig_start_at' => '2026-01-01 08:00', 'orig_sched_type' => '1'];

		expect(reportit_compat_scheduler_augment_save([], $post)['next_start'])->toBe('0000-00-00');

		$post['orig_start_at']   = $post['start_at'];
		$post['orig_sched_type'] = '2';

		expect(reportit_compat_scheduler_augment_save([], $post)['next_start'])->toBe('0000-00-00');

		$post['orig_sched_type'] = '1';

		expect(reportit_compat_scheduler_augment_save([], $post))->not->toHaveKey('next_start');
	});

	it('keeps a future start as the next start', function () {
		$start = date('Y-m-d H:i:s', time() + 7200);

		expect(reportit_compat_scheduler_augment_save([], ['sched_type' => '2', 'start_at' => $start])['next_start'])->toBe($start);
	});

	it('moves a past start to its time of day, tomorrow once it has passed today', function () {
		$past = date('Y-m-d H:i:s', strtotime('-3 days') - 3600);
		$next = strtotime(reportit_compat_scheduler_augment_save([], ['sched_type' => '2', 'start_at' => $past])['next_start']);

		expect(date('H:i:s', $next))->toBe(date('H:i:s', strtotime($past)))
			->and($next)->toBeGreaterThan(time())
			->and($next - time())->toBeLessThanOrEqual(86400);

		$later = date('Y-m-d', strtotime('-3 days')) . ' 23:59:59';

		expect(reportit_compat_scheduler_augment_save([], ['sched_type' => '2', 'start_at' => $later])['next_start'])->toBe(date('Y-m-d') . ' 23:59:59');
	});

	it('treats an unreadable start as now', function () {
		$GLOBALS['__test_read_config_option'] = fn ($name) => $name === 'poller_interval' ? '300' : '';

		$next = strtotime(reportit_compat_scheduler_augment_save([], ['sched_type' => '2', 'start_at' => 'whenever'])['next_start']);

		expect(abs($next - time()))->toBeLessThanOrEqual(5);
	});

	it('keeps only digits and commas in the multi-select fields', function () {
		$save = reportit_compat_scheduler_augment_save([], ['sched_type' => '1', 'start_at' => '', 'day_of_week' => ['1', '7'], 'monthly_week' => 'not-a-list']);

		expect($save['day_of_week'])->toBe('1,7')
			->and($save['monthly_week'])->toBe('');
	});
});

describe('checking whether a schedule is due', function () {
	it('never starts a manual report', function () {
		expect(reportit_compat_scheduler_is_time_to_start(['id' => 1, 'sched_type' => 1, 'start_at' => '2020-01-01 00:00'], 't'))->toBeFalse();
	});

	it('starts a daily report that is due and moves it a whole number of days on', function () {
		$start = strtotime('-10 days -1 hour');

		expect(reportit_compat_scheduler_is_time_to_start(['id' => 7, 'sched_type' => 2, 'recur_every' => 0, 'start_at' => date('Y-m-d H:i:s', $start), 'next_start' => null], 'plugin_reportit_reports'))->toBeTrue();

		$write = reportit_test_db_writes()[0];
		$next  = strtotime($write['params'][0]);

		expect($write['sql'])->toContain('UPDATE plugin_reportit_reports')
			->and($write['params'][1])->toBe(7)
			->and($next)->toBeGreaterThan(time())
			->and(abs(($next - $start + 43200) % 86400 - 43200))->toBeLessThan(3660);
	});

	it('starts an hourly report from its next start', function () {
		expect(reportit_compat_scheduler_is_time_to_start(['id' => 1, 'sched_type' => 6, 'recur_every' => 2, 'start_at' => '2020-01-01 00:00', 'next_start' => date('Y-m-d H:i:s', time() - 60)], 't'))->toBeTrue();

		expect(strtotime(reportit_test_db_writes()[0]['params'][0]))->toBeGreaterThan(time() + 7000);
	});

	it('does not start a daily report before it is due, or without a start', function () {
		expect(reportit_compat_scheduler_is_time_to_start(['id' => 1, 'sched_type' => 2, 'recur_every' => 1, 'start_at' => '2020-01-01 00:00', 'next_start' => date('Y-m-d H:i:s', time() + 600)], 't'))->toBeFalse()
			->and(reportit_compat_scheduler_is_time_to_start(['id' => 1, 'sched_type' => 2, 'recur_every' => 1, 'start_at' => 'never', 'next_start' => '0000-00-00 00:00:00'], 't'))->toBeFalse()
			->and(reportit_test_db_writes())->toBeEmpty();
	});

	it('starts a weekly report on its next selected day', function () {
		$schedule = ['id' => 2, 'sched_type' => 3, 'recur_every' => 1, 'day_of_week' => '1,2,3,4,5,6,7,9', 'start_at' => date('Y-m-d H:i:s', strtotime('-60 days')), 'next_start' => ''];

		expect(reportit_compat_scheduler_is_time_to_start($schedule, 't'))->toBeTrue();

		$next = strtotime(reportit_test_db_writes()[0]['params'][0]);

		expect($next)->toBeGreaterThan(time())
			->and($next - time())->toBeLessThanOrEqual(86400);
	});

	it('skips the weeks in between for a weekly report every two weeks', function () {
		$start    = strtotime('-1 day');
		$weekday  = (int) date('w', $start) + 1;
		$schedule = ['id' => 2, 'sched_type' => 3, 'recur_every' => 2, 'day_of_week' => (string) $weekday, 'start_at' => date('Y-m-d H:i:s', $start), 'next_start' => ''];

		expect(reportit_compat_scheduler_is_time_to_start($schedule, 't'))->toBeTrue()
			->and(strtotime(reportit_test_db_writes()[0]['params'][0]) - $start)->toBeGreaterThanOrEqual(14 * 86400 - 3600);
	});

	it('does not start a weekly report without a valid day, or before it is due', function () {
		expect(reportit_compat_scheduler_is_time_to_start(['id' => 2, 'sched_type' => 3, 'recur_every' => 1, 'day_of_week' => '0,8', 'start_at' => '2020-01-01 00:00', 'next_start' => ''], 't'))->toBeFalse()
			->and(reportit_compat_scheduler_is_time_to_start(['id' => 2, 'sched_type' => 3, 'recur_every' => 1, 'day_of_week' => '1', 'start_at' => date('Y-m-d H:i:s', time() + 600), 'next_start' => ''], 't'))->toBeFalse();
	});

	it('starts a monthly report that is due and stores its next run', function () {
		$schedule = ['id' => 3, 'sched_type' => 4, 'month' => '1,2,3,4,5,6,7,8,9,10,11,12', 'day_of_month' => '1,32', 'start_at' => '2020-01-01 06:00:00', 'next_start' => date('Y-m-d H:i:s', time() - 60)];

		expect(reportit_compat_scheduler_is_time_to_start($schedule, 't'))->toBeTrue();

		$next = strtotime(reportit_test_db_writes()[0]['params'][0]);

		expect(date('H:i', $next))->toBe('06:00')
			->and(in_array(date('j', $next), ['1', date('t', $next)], true))->toBeTrue();
	});

	it('runs a monthly on day report on the weekday of the week it names', function () {
		$schedule = ['id' => 3, 'sched_type' => 5, 'month' => '1,2,3,4,5,6,7,8,9,10,11,12,13', 'monthly_week' => '1,2,3,4,32,9', 'monthly_day' => '2,8', 'start_at' => date('Y-m-d H:i:s', time() + 600), 'next_start' => '0000-00-00 00:00:00'];

		expect(reportit_compat_scheduler_is_time_to_start($schedule, 't'))->toBeFalse();

		$next = strtotime(reportit_test_db_writes()[0]['params'][0]);

		expect(in_array(date('l', $next), ['Monday', 'Sunday'], true))->toBeTrue();
	});

	it('leaves a monthly report alone when no date can be worked out', function () {
		expect(reportit_compat_scheduler_is_time_to_start(['id' => 3, 'sched_type' => 4, 'month' => '1', 'day_of_month' => '99', 'start_at' => '2020-01-01 00:00', 'next_start' => ''], 't'))->toBeFalse()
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

	function reportit_test_notify(array $attachments = []): void {
		$raw  = ['rows' => 1];
		$out  = '<p>raw</p>';
		$html = '<p>html</p>';
		$text = 'text';

		reportit_compat_reports_log_and_notify(8, time(), 'html', 'reportit', 3, 'Subject', $raw, $out, $html, $text, $attachments, ['X-Test' => '1']);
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
		reportit_test_notify();

		expect($GLOBALS['__test_sql_saves'])->toBeEmpty();
	});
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
