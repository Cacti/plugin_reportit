<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 |                                                                         |
 | This program is free software; you can redistribute it and/or           |
 | modify it under the terms of the GNU General Public License             |
 | as published by the Free Software Foundation; either version 2          |
 | of the License, or (at your option) any later version.                  |
 |                                                                         |
 | This program is distributed in the hope that it will be useful,         |
 | but WITHOUT ANY WARRANTY; without even the implied warranty of          |
 | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the           |
 | GNU General Public License for more details.                            |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | This code is designed, written, and maintained by the Cacti Group. See  |
 | about.php and/or the AUTHORS file for specific developer information.   |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

/*
 * Cacti 1.2 compatibility.
 *
 * ReportIt schedules its reports with the Cacti 1.3 scheduler
 * (lib/api_scheduler.php) and runs them through the Cacti 1.3 report queue
 * (reports_queue(), reports_run() and reports_log_and_notify() in
 * lib/reports.php, with the reports_queued and reports_log tables).  Cacti 1.2
 * has neither, so, as FlowView does, ReportIt carries its own copy of them for
 * Cacti releases before 1.3.
 *
 * Unlike FlowView, the copies are not declared under the core names: on Cacti
 * 1.2 FlowView declares its own reports_queue() and reports_run(), and its
 * reports_run() hands the queue id to the report command rather than the report
 * id.  Each plugin therefore keeps its own copy, and ReportIt reaches either
 * the copy or the Cacti 1.3 function through the reportit_* functions below.
 */

/**
 * Whether the running Cacti predates the 1.3 scheduler and report queue.
 *
 * @return bool True on Cacti 1.2 and earlier.
 */
function reportit_cacti_pre13(): bool {
	global $config;

	if (isset($config['cacti_version']) && $config['cacti_version'] != '') {
		$version = (string) $config['cacti_version'];
	} elseif (defined('CACTI_VERSION')) {
		$version = (string) CACTI_VERSION;
	} else {
		return false;
	}

	return version_compare($version, '1.3', '<');
}

/**
 * The Cacti 1.3 path constants, worked out from the Cacti 1.2 configuration.
 *
 * Cacti 1.2 does not define them.  The values are those Cacti 1.3 would give
 * them, so a plugin that already uses them as a fallback for the $config paths
 * sees the same paths.
 *
 * @param array $config The Cacti configuration array.
 *
 * @return array The constant names and their values.
 */
function reportit_core_path_constants(array $config): array {
	$base = rtrim((string) ($config['base_path'] ?? dirname(__DIR__, 3)), '/');

	return [
		'CACTI_PATH_BASE'    => $base,
		'CACTI_PATH_URL'     => (string) ($config['url_path'] ?? '/'),
		'CACTI_PATH_LIBRARY' => (string) ($config['library_path'] ?? $base . '/lib'),
	];
}

foreach (reportit_core_path_constants($GLOBALS['config'] ?? []) as $reportit_constant => $reportit_value) {
	if (!defined($reportit_constant)) {
		define($reportit_constant, $reportit_value);
	}
}

unset($reportit_constant, $reportit_value);

/**
 * The schedule types, as Cacti 1.3 numbers them.
 *
 * @return array The schedule type labels keyed by the schedule type.
 */
function reportit_schedule_types(): array {
	return [
		1 => __('Manual', 'reportit'),
		6 => __('Hourly', 'reportit'),
		2 => __('Daily', 'reportit'),
		3 => __('Weekly', 'reportit'),
		4 => __('Monthly', 'reportit'),
		5 => __('Monthly on Day', 'reportit'),
	];
}

/**
 * Calls a Cacti 1.3 function, or its ReportIt copy on Cacti 1.2.
 *
 * @param string $core    The Cacti 1.3 function.
 * @param string $library The Cacti library file declaring it.
 * @param string $compat  The ReportIt copy.
 * @param array  $args    The arguments, references where the function takes them.
 *
 * @return mixed What the function returns.
 */
function reportit_compat_call(string $core, string $library, string $compat, array $args): mixed {
	if (reportit_cacti_pre13()) {
		return $compat(...$args);
	}

	require_once(CACTI_PATH_LIBRARY . '/' . $library);

	return $core(...$args);
}

/**
 * The scheduler fields of the report form.
 *
 * @return array The form fields.
 */
function reportit_scheduler_form(): array {
	return reportit_compat_call('api_scheduler_form', 'api_scheduler.php', 'reportit_compat_scheduler_form', []);
}

/**
 * Prints the JavaScript behind the scheduler fields of the report form.
 *
 * @return void
 */
function reportit_scheduler_javascript(): void {
	reportit_compat_call('api_scheduler_javascript', 'api_scheduler.php', 'reportit_compat_scheduler_javascript', []);
}

/**
 * Validates the posted scheduler fields into the report to save.
 *
 * @param array $save The report to save.
 * @param array $post The posted form.
 *
 * @return array The report with its scheduler fields.
 */
function reportit_scheduler_augment_save(array $save, array $post): array {
	return reportit_compat_call('api_scheduler_augment_save', 'api_scheduler.php', 'reportit_compat_scheduler_augment_save', [$save, $post]);
}

/**
 * Whether a report is due to run, moving its next start on when it is.
 *
 * @param array $schedule The report.
 *
 * @return bool True when the report is due.
 */
function reportit_scheduler_is_time_to_start(array $schedule): bool {
	return reportit_compat_call('api_scheduler_is_time_to_start', 'api_scheduler.php', 'reportit_compat_scheduler_is_time_to_start', [$schedule, 'plugin_reportit_reports']);
}

/**
 * Queues a report to be run by reportit_reports_run().
 *
 * @param string $name         The report name.
 * @param int    $request_type 1 when scheduled, 0 when requested.
 * @param string $source       The plugin, 'reportit'.
 * @param int    $source_id    The report id.
 * @param string $command      The command that runs the report.
 * @param array  $notification Who to notify, and how.
 *
 * @return mixed The queue id, or false when the report was not queued.
 */
function reportit_reports_queue(string $name, int $request_type, string $source, int $source_id, string $command, array $notification): mixed {
	$id = reportit_compat_call('reports_queue', 'reports.php', 'reportit_compat_reports_queue', [$name, $request_type, $source, $source_id, $command, $notification]);

	// the queue's default allows 60 seconds, ReportIt allows its Maximum Execution Time
	if ($id > 0) {
		$timeout = (int) read_config_option('reportit_met');

		db_execute_prepared('UPDATE reports_queued
			SET run_timeout = ?
			WHERE id = ?',
			[$timeout > 0 ? $timeout : 300, $id]);
	}

	return $id;
}

/**
 * Runs a queued report and takes it off the queue.
 *
 * @param int $id The queue id.
 *
 * @return bool False when the report is no longer queued.
 */
function reportit_reports_run(int $id): bool {
	return reportit_compat_call('reports_run', 'reports.php', 'reportit_compat_reports_run', [$id]);
}

/**
 * Sends the notifications of a queued report and records its output.
 *
 * @param int    $id          The queue id.
 * @param int    $start_time  When the report started.
 * @param string $report_type The output type.
 * @param string $source      The plugin, 'reportit'.
 * @param int    $source_id   The report id.
 * @param string $subject     The email subject.
 * @param mixed  $raw_data    The report data.
 * @param string $oput_raw    The raw output.
 * @param string $oput_html   The HTML output.
 * @param string $oput_text   The text output.
 * @param array  $attachments The attachments.
 * @param mixed  $headers     Extra email headers.
 *
 * @return bool|null False when the report should be sent again, true when it
 *                   should not: the Cacti 1.2 copy returns false only when a
 *                   mail failed and nothing was delivered. Null when the
 *                   report is not queued or Cacti does not report the mail
 *                   result.
 */
function reportit_reports_log_and_notify(int $id, int $start_time, string $report_type, string $source, int $source_id, string $subject,
	mixed &$raw_data, string &$oput_raw, string &$oput_html, string &$oput_text, array $attachments = [], mixed $headers = false): ?bool {
	$sent = reportit_compat_call('reports_log_and_notify', 'reports.php', 'reportit_compat_reports_log_and_notify',
		[$id, $start_time, $report_type, $source, $source_id, $subject, &$raw_data, &$oput_raw, &$oput_html, &$oput_text, $attachments, $headers]);

	return is_bool($sent) ? $sent : null;
}

/**
 * The To or Bcc addresses of a notification list.
 *
 * @param int    $id        The notification list.
 * @param string $recipient 'to' or 'bcc'.
 *
 * @return string The comma separated addresses.
 */
function reportit_get_notification_emails(int $id = 0, string $recipient = 'to'): string {
	return reportit_compat_call('get_notification_emails', 'reports.php', 'reportit_compat_get_notification_emails', [$id, $recipient]);
}

/**
 * Creates the report queue and report log tables Cacti 1.3 provides.
 *
 * The column set is the Cacti 1.3 one, so the tables need no change when
 * Cacti is upgraded.  FlowView creates the same tables on Cacti 1.2, without
 * report_attachments, which is added when it is missing.
 *
 * @return void
 */
function reportit_create_report_queue_tables(): void {
	db_execute("CREATE TABLE IF NOT EXISTS `reports_queued` (
		`id` int(10) unsigned NOT NULL AUTO_INCREMENT,
		`name` varchar(64) NOT NULL default '',
		`source` varchar(20) NOT NULL default '',
		`source_id` int(10) unsigned NOT NULL default 0,
		`status` varchar(10) NOT NULL default 'pending',
		`scheduled_time` timestamp NOT NULL default '0000-00-00 00:00:00',
		`start_time` timestamp NOT NULL default '0000-00-00 00:00:00',
		`run_command` varchar(512) NOT NULL default '',
		`run_timeout` int(11) NOT NULL default 60,
		`notification` blob NOT NULL default '',
		`request_type` int(10) unsigned NOT NULL default 0,
		`requested_by` varchar(20) NOT NULL default '',
		`requested_id` int(11) NOT NULL default -1,
		PRIMARY KEY (`id`),
		KEY `source` (`source`),
		KEY `source_id` (`source_id`))
		ENGINE=InnoDB
		COMMENT='Holds Scheduled Reports'");

	db_execute("CREATE TABLE IF NOT EXISTS `reports_log` (
		`id` int(10) unsigned NOT NULL AUTO_INCREMENT,
		`name` varchar(64) NOT NULL default '',
		`source` varchar(20) NOT NULL default '',
		`source_id` int(10) unsigned NOT NULL default 0,
		`report_output_type` varchar(5) NOT NULL default '',
		`report_raw_data` longblob default NULL,
		`report_raw_output` longblob default NULL,
		`report_txt_output` longblob default NULL,
		`report_html_output` longblob default NULL,
		`report_attachments` longblob default NULL,
		`notification` blob NOT NULL default '',
		`send_type` int(10) unsigned NOT NULL default 0,
		`send_time` timestamp NOT NULL default current_timestamp(),
		`run_time` double NOT NULL default 0,
		`sent_by` varchar(20) NOT NULL default '',
		`sent_id` int(11) NOT NULL default -1,
		PRIMARY KEY (`id`),
		KEY `source` (`source`),
		KEY `source_id` (`source_id`))
		ENGINE=InnoDB
		COMMENT='Holds All Cacti Report Output'");

	if (!db_column_exists('reports_log', 'report_attachments')) {
		db_execute('ALTER TABLE `reports_log`
			ADD COLUMN `report_attachments` longblob default NULL AFTER `report_html_output`');
	}
}

/**
 * Cacti 1.2 copy of api_scheduler_form().
 *
 * @return array The form fields.
 */
function reportit_compat_scheduler_form(): array {
	global $heartbeats;

	$days_of_week = [
		1 => __('Sunday', 'reportit'),
		2 => __('Monday', 'reportit'),
		3 => __('Tuesday', 'reportit'),
		4 => __('Wednesday', 'reportit'),
		5 => __('Thursday', 'reportit'),
		6 => __('Friday', 'reportit'),
		7 => __('Saturday', 'reportit')
	];

	$days_of_month = array_combine(range(1, 31), array_map('strval', range(1, 31)));

	$days_of_month[32] = __('Last', 'reportit');

	return [
		'spacer2' => [
			'method'        => 'spacer',
			'friendly_name' => __('Schedule', 'reportit'),
			'collapsible'   => 'true'
		],
		'sched_type' => [
			'method'        => 'drop_array',
			'friendly_name' => __('Schedule Type', 'reportit'),
			'description'   => __('How often the Report runs.', 'reportit'),
			'value'         => '|arg1:sched_type|',
			'array'         => reportit_schedule_types(),
			'default'       => 1
		],
		'start_at' => [
			'method'        => 'textbox',
			'friendly_name' => __('Starting Date/Time', 'reportit'),
			'description'   => __('When the Report first runs.', 'reportit'),
			'value'         => '|arg1:start_at|',
			'max_length'    => '30',
			'default'       => date('Y-m-d H:i:s'),
			'size'          => 60
		],
		'recur_every' => [
			'method'        => 'drop_array',
			'friendly_name' => __('Rerun Every', 'reportit'),
			'description'   => __('Rerun the Report every X.', 'reportit'),
			'value'         => '|arg1:recur_every|',
			'default'       => '1',
			'array'         => array_combine(range(1, 7), array_map('strval', range(1, 7)))
		],
		'day_of_week' => [
			'method'        => 'drop_multi',
			'friendly_name' => __('Days of Week', 'reportit'),
			'description'   => __('What Day(s) of the week the Report runs.', 'reportit'),
			'array'         => $days_of_week,
			'value'         => '|arg1:day_of_week|',
			'class'         => 'multiselect day_of_week'
		],
		'month' => [
			'method'        => 'drop_multi',
			'friendly_name' => __('Months of Year', 'reportit'),
			'description'   => __('What Month(s) of the Year the Report runs.', 'reportit'),
			'array'         => [
				1  => __('January', 'reportit'),
				2  => __('February', 'reportit'),
				3  => __('March', 'reportit'),
				4  => __('April', 'reportit'),
				5  => __('May', 'reportit'),
				6  => __('June', 'reportit'),
				7  => __('July', 'reportit'),
				8  => __('August', 'reportit'),
				9  => __('September', 'reportit'),
				10 => __('October', 'reportit'),
				11 => __('November', 'reportit'),
				12 => __('December', 'reportit')
			],
			'value' => '|arg1:month|',
			'class' => 'multiselect month'
		],
		'day_of_month' => [
			'method'        => 'drop_multi',
			'friendly_name' => __('Days of Month', 'reportit'),
			'description'   => __('What Day(s) of the Month the Report runs.', 'reportit'),
			'array'         => $days_of_month,
			'value'         => '|arg1:day_of_month|',
			'class'         => 'multiselect days_of_month'
		],
		'monthly_week' => [
			'method'        => 'drop_multi',
			'friendly_name' => __('Week(s) of Month', 'reportit'),
			'description'   => __('What Week(s) of the Month the Report runs.', 'reportit'),
			'array'         => [
				1    => __('First', 'reportit'),
				2    => __('Second', 'reportit'),
				3    => __('Third', 'reportit'),
				'32' => __('Last', 'reportit')
			],
			'value' => '|arg1:monthly_week|',
			'class' => 'multiselect monthly_week'
		],
		'monthly_day' => [
			'method'        => 'drop_multi',
			'friendly_name' => __('Day(s) of Week', 'reportit'),
			'description'   => __('What Day(s) of the week the Report runs.', 'reportit'),
			'array'         => $days_of_week,
			'value'         => '|arg1:monthly_day|',
			'class'         => 'multiselect monthly_day'
		],
		'run_limit' => [
			'method'        => 'drop_array',
			'friendly_name' => __('Run Limit', 'reportit'),
			'description'   => __('The longest the Report may run.', 'reportit'),
			'value'         => '|arg1:run_limit|',
			'array'         => is_array($heartbeats) ? $heartbeats : [],
			'default'       => '20'
		],
		'next_start' => [
			'method' => 'hidden',
			'value'  => '|arg1:next_start|'
		],
		'orig_sched_type' => [
			'method' => 'hidden',
			'value'  => '|arg1:sched_type|'
		],
		'orig_start_at' => [
			'method' => 'hidden',
			'value'  => '|arg1:start_at|'
		],
	];
}

/**
 * Cacti 1.2 copy of api_scheduler_javascript().
 *
 * The labels of the Rerun Every field follow the schedule type, as in Cacti
 * 1.3, but are set from the original label rather than edited in place.
 *
 * @return void
 */
function reportit_compat_scheduler_javascript(): void {
	$multiselects = [
		'day_of_week'  => [7, __('Select the days(s) of the week', 'reportit'), 54, 90, 385],
		'month'        => [7, __('Select the month(s) of the year', 'reportit'), 82, 90, 380],
		'day_of_month' => [15, __('Select the day(s) of the month', 'reportit'), 162, 50, 275],
		'monthly_week' => [4, __('Select the week(s) of the month', 'reportit'), 28, 70, 300],
		'monthly_day'  => [7, __('Select the day(s) of the week', 'reportit'), 54, 90, 385],
	];

	$labels = [
		2 => __('Rerun Every X Days', 'reportit'),
		3 => __('Rerun Every X Weeks', 'reportit'),
		6 => __('Rerun Every X Hours', 'reportit'),
	];

	$min_start = intval(ceil(time() / 300)) * 300;

	?>
	<script type='text/javascript' <?php print plugin_reportit_csp_nonce(); ?>>
	$(function() {
		var multiselects = <?php print json_encode($multiselects); ?>;

		$.each(multiselects, function(id, options) {
			$('#' + id).multiselect({
				selectedList: options[0],
				noneSelectedText: options[1],
				header: false,
				height: options[2],
				groupColumns: true,
				groupColumnsWidth: options[3],
				menuWidth: options[4]
			});
		});

		$('#start_at').datetimepicker({
			minuteGrid: 10,
			stepMinute: 5,
			timeFormat: 'HH:mm',
			dateFormat: 'yy-mm-dd',
			timezone: <?php print intval(date('Z') / 60); ?>,
			minDateTime: new Date(<?php print date('Y', $min_start) . ', ' . (date('n', $min_start) - 1) . ', ' . date('j, G', $min_start) . ', ' . intval(date('i', $min_start)) . ', 0, 0'; ?>)
		});

		$('#sched_type').change(function() {
			setSchedule();
		});

		setSchedule();
	});

	function setSchedule() {
		var schedType = parseInt($('#sched_type').val(), 10);
		var labels    = <?php print json_encode($labels); ?>;
		var label     = $('#row_recur_every').find('div:first');

		// Cacti 1.2 has no toggleFields(), so show and hide the rows directly
		$.each({
			start_at: schedType > 1,
			recur_every: (schedType > 1 && schedType < 4) || schedType == 6,
			day_of_week: schedType == 3,
			month: schedType > 3 && schedType != 6,
			day_of_month: schedType == 4,
			monthly_week: schedType == 5,
			monthly_day: schedType == 5,
		}, function(field, show) {
			$('#row_' + field).toggle(show);
		});

		if (label.data('original') === undefined) {
			label.data('original', label.html());
		}

		if (labels[schedType] !== undefined) {
			label.html(label.data('original').replace(<?php print json_encode(__('Rerun Every', 'reportit')); ?>, labels[schedType]));
		}
	}
	</script>
	<?php
}

/**
 * Cacti 1.2 copy of api_scheduler_augment_save().
 *
 * @param array $save The report to save.
 * @param array $post The posted form.
 *
 * @return array The report with its scheduler fields.
 */
function reportit_compat_scheduler_augment_save(array $save, array $post): array {
	$save['sched_type'] = form_input_validate($post['sched_type'] ?? '', 'sched_type', '^[0-9]+$', false, 3);
	$save['start_at']   = form_input_validate($post['start_at'] ?? '', 'start_at', '', false, 3);

	// the form offers a recurrence of 1 to 7
	$save['recur_every'] = form_input_validate($post['recur_every'] ?? '', 'recur_every', '^[1-7]?$', true, 3);
	$save['run_limit']   = form_input_validate($post['run_limit'] ?? '', 'run_limit', '^[0-9]*$', true, 3);

	foreach (['day_of_week', 'month', 'day_of_month', 'monthly_week', 'monthly_day'] as $field) {
		$value = isset($post[$field]) && is_array($post[$field]) ? implode(',', $post[$field]) : '';

		$save[$field] = form_input_validate($value, $field, '^[0-9,]*$', true, 3);
	}

	$name = $save['name'] ?? '';

	if ($save['sched_type'] == 3 && $save['day_of_week'] == '') {
		$save['enabled'] = '';

		raise_message('sched_err', __('ERROR: You must specify the day of the week.  Disabling Report %s!', $name, 'reportit'), MESSAGE_LEVEL_ERROR);
	} elseif ($save['sched_type'] == 4 && ($save['month'] == '' || $save['day_of_month'] == '')) {
		$save['enabled'] = '';

		raise_message('sched_err', __('ERROR: You must specify both the Months and Days of Month.  Disabling Report %s!', $name, 'reportit'), MESSAGE_LEVEL_ERROR);
	} elseif ($save['sched_type'] == 5 && ($save['month'] == '' || $save['monthly_day'] == '' || $save['monthly_week'] == '')) {
		$save['enabled'] = '';

		raise_message('sched_err', __('ERROR: You must specify the Months, Weeks of Months, and Days of Week.  Disabling Report %s!', $name, 'reportit'), MESSAGE_LEVEL_ERROR);
	}

	// a schedule that did not change keeps its pending run
	if ($save['sched_type'] != 1 && !reportit_compat_scheduler_unchanged($save)) {
		$next = reportit_compat_scheduler_next_run($save, time() - 1);

		$save['next_start'] = $next === false ? '0000-00-00 00:00:00' : date('Y-m-d H:i:s', $next);
	}

	return $save;
}

/**
 * Cacti 1.2 copy of api_scheduler_is_time_to_start().
 *
 * @param array  $schedule The schedule.
 * @param string $table    The table holding the schedule.
 *
 * @return bool True when the schedule is due.
 */
function reportit_compat_scheduler_is_time_to_start(array $schedule, string $table): bool {
	$now   = time();
	$start = reportit_compat_scheduler_start($schedule);

	// a manual schedule, or one whose start is unreadable or still ahead, is not due
	if ($schedule['sched_type'] == 1 || $start === false || $start > $now) {
		return false;
	}

	$next = strtotime((string) ($schedule['next_start'] ?? ''));

	// a schedule never checked before runs from its start
	if (empty($schedule['next_start']) || $schedule['next_start'] == '0000-00-00 00:00:00' || $next === false) {
		$next = $start;
	}

	// due once the poller reaches the run, the exact second included
	if ($now < $next) {
		return false;
	}

	$following = reportit_compat_scheduler_next_run($schedule, $now);

	// an unschedulable configuration has no next run and is left alone
	if ($following === false) {
		return false;
	}

	reportit_compat_scheduler_set_next_start($table, (int) $schedule['id'], $following);

	return true;
}

/**
 * Whether a report's saved schedule is the one it already has, so its
 * pending run stands.
 *
 * @param array $save The report to save, with its scheduler fields.
 *
 * @return bool True when the stored schedule has the same fields and a run.
 */
function reportit_compat_scheduler_unchanged(array $save): bool {
	if (empty($save['id'])) {
		return false;
	}

	$stored = db_fetch_row_prepared('SELECT sched_type, start_at, recur_every, day_of_week, month, day_of_month, monthly_week, monthly_day, next_start
		FROM plugin_reportit_reports
		WHERE id = ?',
		[$save['id']]);

	if (!is_array($stored) || !cacti_sizeof($stored) || empty($stored['next_start']) || $stored['next_start'] == '0000-00-00 00:00:00') {
		return false;
	}

	foreach (['sched_type', 'start_at', 'recur_every', 'day_of_week', 'month', 'day_of_month', 'monthly_week', 'monthly_day'] as $field) {
		if ((string) ($stored[$field] ?? '') !== (string) ($save[$field] ?? '')) {
			return false;
		}
	}

	return true;
}

/**
 * When a schedule starts.
 *
 * Reports migrated from 2.x had no start, only a next start, which then
 * stands for it.
 *
 * @param array $schedule The schedule.
 *
 * @return int|false The start, or false when it cannot be read.
 */
function reportit_compat_scheduler_start(array $schedule): int|false {
	$start_at = (string) ($schedule['start_at'] ?? '');

	if ($start_at == '' && !empty($schedule['next_start']) && $schedule['next_start'] != '0000-00-00 00:00:00') {
		$start_at = (string) $schedule['next_start'];
	}

	return strtotime($start_at);
}

/**
 * The first run of a schedule after a point in time, and never before the
 * schedule starts.
 *
 * @param array $schedule The schedule.
 * @param int   $after    The time the run has to be later than.
 *
 * @return int|false The run, or false when there is none.
 */
function reportit_compat_scheduler_next_run(array $schedule, int $after): int|false {
	$start = reportit_compat_scheduler_start($schedule);

	if ($start === false) {
		return false;
	}

	// nothing runs before the start, and the recurrence is the form's 1 to 7
	$after = max($after, $start - 1);
	$recur = min(7, max(1, (int) ($schedule['recur_every'] ?? 1)));

	switch ((int) $schedule['sched_type']) {
		case 6: // hourly
			$step = $recur * 3600;

			return $start + ((int) floor(($after - $start) / $step) + 1) * $step;
		case 2: // daily
			// by calendar day, so a daylight saving change keeps the time of day
			$s   = getdate($start);
			$day = max(0, intdiv(intdiv($after - $start, 86400), $recur) - 1) * $recur;

			do {
				$run  = mktime($s['hours'], $s['minutes'], $s['seconds'], $s['mon'], $s['mday'] + $day, $s['year']);
				$day += $recur;
			} while ($run <= $after);

			return $run;
		case 3: // weekly
			return reportit_compat_scheduler_next_weekly_run($schedule, $start, $recur, $after);
		case 4: // monthly
		case 5: // monthly on day
			return reportit_compat_scheduler_calculate_next_start($schedule, $after);
	}

	return false;
}

/**
 * The first weekly run after a point in time: on a selected day, at the
 * time of day of the start, in every recur_every-th week counted from the
 * week of the start.
 *
 * @param array $schedule The schedule.
 * @param int   $start    The start.
 * @param int   $recur    The weeks between runs.
 * @param int   $after    The time the run has to be later than.
 *
 * @return int|false The run, or false without a valid day of the week.
 */
function reportit_compat_scheduler_next_weekly_run(array $schedule, int $start, int $recur, int $after): int|false {
	$days = array_filter(
		array_map(intval(...), explode(',', (string) ($schedule['day_of_week'] ?? ''))),
		static fn (int $d): bool => $d >= 1 && $d <= 7
	);

	if (!cacti_sizeof($days)) {
		return false;
	}

	$s = getdate($start);
	$a = getdate($after);

	// days are counted by calendar date, so a daylight saving change does not shift them
	$first_day = intdiv(gmmktime(0, 0, 0, $s['mon'], $s['mday'], $s['year']), 86400) - $s['wday'];
	$from_day  = intdiv(gmmktime(0, 0, 0, $a['mon'], $a['mday'], $a['year']), 86400);

	// with a valid day the search ends within 7 * ($recur + 1) days
	for ($day = $from_day;; $day++) {
		[$year, $month, $mday, $wday] = array_map('intval', explode(',', gmdate('Y,n,j,w', $day * 86400)));

		$run = mktime($s['hours'], $s['minutes'], $s['seconds'], $month, $mday, $year);

		if ($run > $after && intdiv($day - $first_day, 7) % $recur == 0 && in_array($wday + 1, $days, true)) {
			return $run;
		}
	}
}

/**
 * Stores when a schedule is next checked.
 *
 * @param string $table The table holding the schedule.
 * @param int    $id    The schedule.
 * @param int    $next  The next start.
 *
 * @return void
 */
function reportit_compat_scheduler_set_next_start(string $table, int $id, int $next): void {
	db_execute_prepared("UPDATE $table
		SET next_start = ?
		WHERE id = ?",
		[date('Y-m-d H:i:s', $next), $id]);
}

/**
 * Cacti 1.2 copy of api_scheduler_calculate_next_start(): the first monthly
 * run after $now, looking far enough ahead for 29 February.
 *
 * @param array $schedule The schedule.
 * @param int   $now      The time a run has to be later than.
 *
 * @return int|false The next run, or false when there is none.
 */
function reportit_compat_scheduler_calculate_next_start(array $schedule, int $now): int|false {
	$year = (int) date('Y', $now);

	// 29 February can be eight years away, across a century that is no leap year
	for ($try = $year; $try <= $year + 8; $try++) {
		$next = reportit_compat_scheduler_next_start_in_year($schedule, $try, $now);

		if ($next !== false) {
			return $next;
		}
	}

	return false;
}

/**
 * The first monthly run of a schedule after $now within a calendar year.
 *
 * @param array $schedule The schedule.
 * @param int   $year     The calendar year.
 * @param int   $now      The time a run has to be later than.
 *
 * @return int|false The run, or false when there is none.
 */
function reportit_compat_scheduler_next_start_in_year(array $schedule, int $year, int $now): int|false {
	$weeks = [1 => 'first', 2 => 'second', 3 => 'third', 4 => 'fourth', 32 => 'last'];
	$days  = [1 => 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
	$time  = getdate((int) reportit_compat_scheduler_start($schedule));
	$dates = [];

	$selected = static fn (string $field): array => array_map('intval', explode(',', (string) ($schedule[$field] ?? '')));

	foreach ($selected('month') as $month) {
		// a month, week or day that is not one is skipped rather than rolled over
		if ($month < 1 || $month > 12) {
			continue;
		}

		if ($schedule['sched_type'] == 4) {
			foreach ($selected('day_of_month') as $day) {
				if ($day == 32) {
					$day = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
				} elseif (!checkdate($month, $day, $year)) {
					continue;
				}

				$dates[] = mktime($time['hours'], $time['minutes'], $time['seconds'], $month, $day, $year);
			}
		} else {
			$name = date('F', mktime(0, 0, 0, $month, 1, $year));

			foreach ($selected('monthly_week') as $week) {
				foreach ($selected('monthly_day') as $day) {
					if (isset($weeks[$week], $days[$day])) {
						$date    = getdate((int) strtotime("{$weeks[$week]} {$days[$day]} of $name $year"));
						$dates[] = mktime($time['hours'], $time['minutes'], $time['seconds'], $date['mon'], $date['mday'], $date['year']);
					}
				}
			}
		}
	}

	sort($dates);

	foreach ($dates as $date) {
		if ($date > $now) {
			return $date;
		}
	}

	return false;
}

/**
 * Cacti 1.2 copy of reports_queue().
 *
 * @param string $name         The report name.
 * @param int    $request_type 1 when scheduled, 0 when requested.
 * @param string $source       The plugin, 'reportit'.
 * @param int    $source_id    The report id.
 * @param string $command      The command that runs the report.
 * @param array  $notification Who to notify, and how.
 *
 * @return mixed The queue id, or false when the report was not queued.
 */
function reportit_compat_reports_queue(string $name, int $request_type, string $source, int $source_id, string $command, array $notification) {
	if (isset($_SESSION['sess_user_id'])) {
		$requested_id = (int) $_SESSION['sess_user_id'];
		$requested_by = db_fetch_cell_prepared('SELECT username
			FROM user_auth
			WHERE id = ?',
			[$requested_id]);

		if ($requested_by == '') {
			$requested_by = 'unknown';
		}
	} else {
		$requested_id = -1;
		$requested_by = 'system';
	}

	$id = sql_save([
		'id'             => 0,
		'name'           => $name,
		'request_type'   => $request_type,
		'source'         => $source,
		'source_id'      => $source_id,
		'status'         => 'pending',
		'run_command'    => $command,
		'scheduled_time' => date('Y-m-d H:i:s'),
		'notification'   => json_encode($notification),
		'requested_by'   => $requested_by,
		'requested_id'   => $requested_id,
	], 'reports_queued');

	if ($id > 0) {
		if ($requested_id > 0) {
			raise_message('report_scheduled', __("The Report '%s' from source %s with id %s is scheduled to run!", $name, $source, $source_id, 'reportit'), MESSAGE_LEVEL_INFO);
		} else {
			cacti_log(sprintf("The Report '%s' from source %s with id %s is scheduled to run!", $name, $source, $source_id), false, 'REPORTS', POLLER_VERBOSITY_MEDIUM);
		}
	} elseif ($requested_id > 0) {
		raise_message('report_not_scheduled', __("The Report '%s' from source %s with id %s was not scheduled to run due to an error!", $name, $source, $source_id, 'reportit'), MESSAGE_LEVEL_ERROR);
	} else {
		cacti_log(sprintf("FATAL: The Report '%s' from source %s with id %s was not scheduled to run due to an error!", $name, $source, $source_id), false, 'REPORTS');
	}

	return $id;
}

/**
 * Cacti 1.2 copy of reports_run(): runs the report command with the report
 * id and the queue id, as Cacti 1.3 does.
 *
 * @param int $id The queue id.
 *
 * @return bool False when the report is no longer queued.
 */
function reportit_compat_reports_run(int $id): bool {
	require_once(CACTI_PATH_LIBRARY . '/poller.php');

	$report = db_fetch_row_prepared('SELECT *
		FROM reports_queued
		WHERE id = ?',
		[$id]);

	if (!is_array($report) || !cacti_sizeof($report)) {
		return false;
	}

	// claim the report, so a second scheduled worker cannot run and dequeue it too
	db_execute_prepared('UPDATE reports_queued
		SET status = ?, start_time = ?
		WHERE id = ?
		AND status = ?',
		['running', date('Y-m-d H:i:s'), $id, 'pending']);

	if (db_affected_rows() != 1) {
		return false;
	}

	$start   = microtime(true);
	$output  = [];
	$code    = 0;
	$command = cacti_escapeshellcmd($report['run_command']) . ' --report-id=' . (int) $report['source_id'] . ' --queue-id=' . $id;
	$timeout = (int) $report['run_timeout'];

	if ($timeout <= 0) {
		$timeout = 60;
	}

	cacti_log("NOTE: Report:{$report['name']} Command:$command", false, 'REPORTS', POLLER_VERBOSITY_MEDIUM);

	exec_with_timeout($command, $output, $code, $timeout);

	cacti_log(sprintf("%s STATS: Time:%0.2f Report:'%s' Id:'%s'", strtoupper($report['source']), microtime(true) - $start, $report['name'], $report['source_id']), false, 'SYSTEM');

	db_execute_prepared('DELETE FROM reports_queued WHERE id = ?', [$id]);

	return true;
}

/**
 * Cacti 1.2 copy of reports_log_and_notify().
 *
 * @param int    $id          The queue id.
 * @param int    $start_time  When the report started.
 * @param string $report_type The output type.
 * @param string $source      The plugin, 'reportit'.
 * @param int    $source_id   The report id.
 * @param string $subject     The email subject.
 * @param mixed  $raw_data    The report data.
 * @param string $oput_raw    The raw output.
 * @param string $oput_html   The HTML output.
 * @param string $oput_text   The text output.
 * @param array  $attachments The attachments.
 * @param mixed  $headers     Extra email headers.
 *
 * @return bool|null False when a mail or a read failed and nothing was delivered,
 *                   so the report can be sent again; true otherwise; null when
 *                   the report is not queued.
 */
function reportit_compat_reports_log_and_notify(int $id, int $start_time, string $report_type, string $source, int $source_id, string $subject,
	mixed &$raw_data, string &$oput_raw, string &$oput_html, string &$oput_text, array $attachments = [], mixed $headers = false): ?bool {
	$report = db_fetch_row_prepared('SELECT *
		FROM reports_queued
		WHERE id = ?',
		[$id]);

	// a failed query says nothing about the queue, so the report is sent again
	if ($report === false) {
		cacti_log(sprintf("WARNING: Unable to read queued report '%d', so it was not sent", $id), false, 'REPORTS');

		return false;
	}

	if (!is_array($report) || !cacti_sizeof($report)) {
		return null;
	}

	$failures  = [];
	$delivered = false;

	$from = [
		'email' => read_config_option('settings_from_email') ?: 'cacti@cacti.net',
		'name'  => read_config_option('settings_from_name') ?: __('Cacti %s', ucfirst($source), 'reportit'),
	];

	$headers = is_array($headers) ? $headers : [];

	$notifications = $report['notification'] != '' ? json_decode($report['notification'], true) : [];

	if (!is_array($notifications)) {
		cacti_log(sprintf("WARNING: Report '%s' has an invalid notification payload; notifications were skipped", $report['name']), false, 'REPORTS');

		$notifications = [];
	}

	foreach ($notifications as $type => $data) {
		if (!is_array($data)) {
			cacti_log(sprintf("WARNING: Report '%s' has invalid notification data for type '%s'; notification was skipped", $report['name'], $type), false, 'REPORTS');

			continue;
		}

		if (!empty($data['from'])) {
			$from = $data['from'];
		}

		if ($type == 'email') {
			if (!isset($data['to_email'])) {
				cacti_log(sprintf("WARNING: Email Report '%s' not sent!  Missing 'to_email' attribute in request", $report['name']), false, 'REPORTS');

				continue;
			}

			$recipients = [$data['to_email'], $data['cc_email'] ?? '', $data['bcc_email'] ?? ''];

			$error = mailer($from, $data['to_email'], $data['cc_email'] ?? '', $data['bcc_email'] ?? '', $data['reply_to'] ?? '', $subject, $oput_html, $oput_text, $attachments, $headers);
		} elseif ($type == 'notification_list') {
			$list = isset($data['id']) ? db_fetch_row_prepared('SELECT *
				FROM plugin_notification_lists
				WHERE id = ?',
				[$data['id']]) : [];

			// unlike a deleted list, a failed query is worth another attempt
			if ($list === false) {
				cacti_log(sprintf("WARNING: Email Report '%s' not sent!  Unable to read notification list '%s'", $report['name'], $data['id']), false, 'REPORTS');

				$failures[] = 'notification list: unable to read it';

				continue;
			}

			if (!is_array($list) || !cacti_sizeof($list)) {
				cacti_log(sprintf("WARNING: Email Report '%s' not sent!  Unable to locate notification list '%s'", $report['name'], $data['id'] ?? ''), false, 'REPORTS');

				continue;
			}

			$reply_to = $list['reply_to'] ?? '';

			if ($reply_to == '') {
				$reply_to = $data['reply_to'] ?? '';
			}

			$recipients = [$list['emails'], $list['cc_emails'] ?? '', $list['bcc_emails'] ?? ''];

			$error = mailer($from, $list['emails'], $list['cc_emails'] ?? '', $list['bcc_emails'] ?? '', $reply_to, $subject, $oput_html, $oput_text, $attachments, $headers);
		} else {
			cacti_log(sprintf("WARNING: Email Report '%s' not sent!  Unknown notification type '%s' attribute in request", $report['name'], $type), false, 'REPORTS');

			continue;
		}

		// mailer() logs its error, and returns an empty string once the mail server accepts the message
		if ($error == '') {
			$delivered = true;
		} else {
			$failures[] = ($type == 'email' ? 'email' : 'notification list') . ': ' . $error;

			if (reportit_compat_partly_delivered($error, $recipients)) {
				$delivered = true;
			}
		}
	}

	// sending again would mail those who already have the report
	if ($failures && $delivered) {
		cacti_log(sprintf("WARNING: Report '%s' was delivered to some recipients only, so it is not sent again.  Failed %s", $report['name'], implode('; ', $failures)), false, 'REPORTS');
	}

	// the log keeps the attachments themselves, the files are temporary
	foreach ($attachments as $index => $attachment) {
		if (($attachment['inline'] ?? '') == 'attachment' && is_readable($attachment['attachment'])) {
			$attachments[$index]['attachment'] = file_get_contents($attachment['attachment']);
			$attachments[$index]['inline']     = 'inline';
		}
	}

	sql_save([
		'id'                 => 0,
		'name'               => $report['name'],
		'source'             => $source,
		'source_id'          => $source_id,
		'report_output_type' => $report_type,
		'report_raw_data'    => json_encode($raw_data),
		'report_raw_output'  => $oput_raw,
		'report_html_output' => $oput_html,
		'report_txt_output'  => $oput_text,
		'report_attachments' => base64_encode((string) json_encode($attachments)),
		'send_type'          => $report['request_type'],
		'send_time'          => date('Y-m-d H:i:s'),
		'run_time'           => microtime(true) - $start_time,
		'sent_by'            => $report['requested_by'],
		'sent_id'            => $report['requested_id'],
		'notification'       => $report['notification'],
	], 'reports_log');

	return !$failures || $delivered;
}

/**
 * Whether a failed mail still reached some of its recipients.  PHPMailer sends
 * to those the mail server accepts, then lists each refused one as
 * "address: reason" in the error.  An error that names all or none of the
 * recipients means nothing was delivered.  The answer is also false when the
 * addresses sent cannot be known, as a duplicate is better than a lost report.
 *
 * @param string $error      The mailer() error.
 * @param array  $recipients The To, Cc and Bcc values, as given to mailer().
 *
 * @return bool
 */
function reportit_compat_partly_delivered(string $error, array $recipients): bool {
	if (!function_exists('parse_email_details')) {
		return false;
	}

	// each address the mailer sends to, keyed by the form on the wire
	$addresses = [];

	foreach ($recipients as $value) {
		// mailer()'s own parsing, which drops what it cannot read
		foreach (parse_email_details($value) as $detail) {
			$address = trim((string) ($detail['email'] ?? ''));

			if ($address == '') {
				continue;
			}

			$at = strrpos($address, '@');

			if ($at === false) {
				return false;
			}

			$forms  = [$address];
			$domain = substr($address, $at + 1);

			// PHPMailer sends, and names, such a domain in punycode unless a local part needs SMTPUTF8
			if (preg_match('/[\x80-\xFF]/', $domain)) {
				$ascii = function_exists('idn_to_ascii') ? idn_to_ascii($domain, IDNA_DEFAULT | IDNA_USE_STD3_RULES | IDNA_CHECK_BIDI | IDNA_CHECK_CONTEXTJ | IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46) : false;

				if ($ascii === false) {
					return false;
				}

				$forms[] = substr($address, 0, $at + 1) . $ascii;
			}

			$key = strtolower(end($forms));

			foreach ($forms as $form) {
				$addresses[$form] = $key;
			}
		}
	}

	// longest first, so an address is not found inside another that ends with it
	uksort($addresses, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

	$refused = [];

	foreach ($addresses as $form => $key) {
		$error = str_ireplace($form . ': ', '', $error, $count);

		if ($count > 0) {
			$refused[$key] = true;
		}
	}

	return count($refused) > 0 && count($refused) < count(array_unique($addresses));
}

/**
 * Cacti 1.2 copy of get_notification_emails().
 *
 * @param int    $id        The notification list.
 * @param string $recipient 'to' or 'bcc'.
 *
 * @return string The comma separated addresses.
 */
function reportit_compat_get_notification_emails(int $id, string $recipient): string {
	if ($id <= 0) {
		return '';
	}

	if (function_exists('thold_notification_list_enabled') && !thold_notification_list_enabled($id)) {
		return '';
	}

	$column = $recipient === 'to' ? 'emails' : 'bcc_emails';

	return trim((string) db_fetch_cell_prepared("SELECT $column
		FROM plugin_notification_lists
		WHERE id = ?",
		[$id]));
}
