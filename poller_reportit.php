#!/usr/bin/env php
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
 | Cacti: The Complete RRDTool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | This code is designed, written, and maintained by the Cacti Group. See  |
 | about.php and/or the AUTHORS file for specific developer information.   |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

if (function_exists('pcntl_async_signals')) {
	pcntl_async_signals(true);
} else {
	declare(ticks = 100);
}

ini_set('max_execution_time', '0');
ini_set('memory_limit', '-1');

// process calling arguments
$parms = $_SERVER['argv'];
array_shift($parms);

// ----- Define some variables -----
$PATH_RID_LOG   = "<a href='./plugins/reportit/reportit.php?action=report_edit&tab=general&id=<RID>'><RID></a>";
$PATH_DID_LOG   = "<a href='./plugins/reportit/reportit.php?action=rrdlist_edit&tab=items&id=<DID>&report_id=<RID>'><DID></a>";
$PATH_RID_VIEW  = "<a href='reportit.php?action=report_edit&tab=general&id=<RID>'><RID></a>";
$PATH_DID_VIEW  = "<a href='reportit.php?action=rrdlist_edit&tab=items&id=<DID>&report_id=<RID>'><DID></a>";

$run_return     = [];
$run_id         = false;
$queue_id       = false;
$run_verb       = false;
$run_scheduled  = true;
$run_search     = ['<NOTICE>', '<RID>', '<DID>'];
$socket_handle  = '';
$email_counter  = 0;
$export_counter = 0;
$debug          = false;
$schedule       = false;
$retry          = null;

$path = __DIR__;

chdir($path);
chdir('../../');

require('./include/cli_check.php');
require_once(CACTI_PATH_LIBRARY . '/rrd.php');
require_once(CACTI_PATH_LIBRARY . '/boost.php');
require_once(CACTI_PATH_LIBRARY . '/poller.php');
require_once(CACTI_PATH_LIBRARY . '/reports.php');
require_once(CACTI_PATH_LIBRARY . '/variables.php');
require_once(REPORTIT_BASE_PATH . '/setup.php');
require_once(REPORTIT_BASE_PATH . '/lib/const_view.php');
require_once(REPORTIT_BASE_PATH . '/lib/funct_shared.php');
require_once(REPORTIT_BASE_PATH . '/lib/const_runtime.php');
require_once(REPORTIT_BASE_PATH . '/lib/const_measurands.php');
require_once(REPORTIT_BASE_PATH . '/lib/funct_calculate.php');
require_once(REPORTIT_BASE_PATH . '/lib/funct_runtime.php');
require_once(REPORTIT_BASE_PATH . '/lib/funct_validate.php');
require_once(REPORTIT_BASE_PATH . '/lib/funct_export.php');

global $debug;

if (cacti_sizeof($parms)) {
	foreach ($parms as $parameter) {
		if (strpos($parameter, '=')) {
			[$arg, $value] = explode('=', $parameter);
		} else {
			$arg   = $parameter;
			$value = '';
		}

		switch($arg) {
			case '--report-id':
				$run_id = $value;

				break;
			case '--queue-id':
				$queue_id = $value;

				break;
			case '--scheduled':
				$schedule  = true;

				break;
			case '--retry':
				$retry = (int) $value;

				break;
			case '--verbose':
				$run_verb = true;

				break;
			case '--debug':
				if (!defined('REPORTIT_DEBUG')) {
					define('REPORTIT_DEBUG',1);
				}

				$debug = true;

				break;
			case '-h':
			case '-H':
			case '--help':
				display_help();

				exit(0);
			case '-v':
			case '-V':
			case '--version':
				display_version();

				exit(0);
			default:
				print "ERROR: Invalid Argument: ($arg)" . PHP_EOL . PHP_EOL;
				display_help();

				exit(1);
		}
	}
}

if ($schedule == true) {
	$pending = db_fetch_assoc_prepared('SELECT *
		FROM reports_queued
		WHERE status = ?
		AND source = ?',
		['pending', 'reportit']);

	if (cacti_sizeof($pending)) {
		foreach ($pending as $report) {
			printf('Running Scheduled report %s with id %s' . PHP_EOL, $report['name'], $report['source_id']);
			reportit_reports_run((int) $report['id']);
		}
	}
} elseif ($run_id > 0) {
	run_report((int) $run_id, (int) $queue_id, $retry);
}

/**
 * Top-level entry point for running a single ReportIt report: looks up
 * the report, checks whether its template is locked (via
 * get_template_status()) and aborts if so, delegates to runtime() to
 * actually generate it, logs summary stats, and records the report's
 * last-run timestamp/duration before exiting. Called from this
 * script's main flow when invoked with a specific '--id' (report id).
 *
 * @param int      $report_id The plugin_reportit_reports id to run.
 * @param int      $queue_id  The queue id this report run belongs to (0
 *                            for an ad-hoc/manual run).
 * @param int|null $retry     The generation of the stored results to send
 *                            again, without calculating the report, so
 *                            the same period is delivered; null to run
 *                            the report.
 *
 * @return void This function calls exit() and never returns normally.
 *
 * @global bool $run_verb        Whether verbose poller logging is
 *                               enabled, passed to cacti_log().
 * @global int  $email_counter   Accumulates the number of emails sent
 *                               during this report run, for the
 *                               summary log line.
 * @global int  $export_counter  Accumulates the number of exports
 *                               performed during this report run, for
 *                               the summary log line.
 */
function run_report($report_id, $queue_id = 0, ?int $retry = null): void {
	global $run_verb, $email_counter, $export_counter;

	$start      = microtime(true);
	$start_time = time();
	$calculated = true;

	$report = db_fetch_row_prepared("SELECT report.*
		FROM plugin_reportit_reports AS report
		INNER JOIN plugin_reportit_templates AS template
		ON template.locked = ''
		AND report.template_id = template.id
		WHERE report.id = ?",
		[$report_id]);

	if (!is_array($report)) {
		$report = [];
	}

	if (!cacti_sizeof($report)) {
		print PHP_EOL . PHP_EOL . 'ERROR: Invalid report ID !' . PHP_EOL;
		display_help();
	} else {
		$start_time = time();

		if (!get_template_status($report['template_id'])) {
			$report_id = $report['id'];

			if ($retry !== null) {
				reportit_send_retry((int) $report_id, (int) $queue_id, $start_time, $retry);

				exit(0);
			}

			// a new calculation replaces the results a pending retry would send
			if ($queue_id == 0) {
				reportit_clear_retry((int) $report_id);
			}

			$calculated = runtime($report_id, $queue_id, $start_time) !== false;
		} else {
			$report_id = $report['id'];
			run_error(10, $report_id);
		}
	}

	$end   = microtime(true);
	$time  = round($end - $start, 2);
	$usage = get_mem_usage();

	cacti_log("REPORTIT STATS: Time:$time Report:'{$report['name']}' Id:$report_id Emails:$email_counter Exports:$export_counter PeakMemory:{$usage['peak']}", $run_verb, 'SYSTEM');

	// the last run is the one the stored results are from
	db_execute_prepared('UPDATE plugin_reportit_reports
		SET last_started = IF(?, ?, last_started), last_runtime = ?
		WHERE id = ?',
		[
			$calculated ? 1 : 0,
			date('Y-m-d H:i:s', $start_time),
			$end - $start,
			$report_id
		]
	);

	exit(0);
}

/**
 * Logs a runtime error/warning/notice message for a report/data-item
 * run, selecting the message template by code and substituting in the
 * report/data-item ids and an optional extra notice string, and (when
 * not running as a scheduled/background job) appends a rendered
 * version of the message to the return output shown to the requesting
 * user. Called throughout runtime() and its helpers whenever a
 * reportable error/warning condition occurs.
 *
 * @param int    $code   The runtime_messages template code identifying
 *                       which message to log.
 * @param int    $RID    The report id involved, substituted into the
 *                       message template.
 * @param int    $DID    The data-item id involved (if any), substituted
 *                       into the message template.
 * @param string $notice An optional extra notice string substituted
 *                       into the message template.
 *
 * @return void
 *
 * @global bool   $run_verb                Whether verbose poller
 *                                         logging is enabled, passed to
 *                                         cacti_log().
 * @global bool   $run_scheduled           Whether this run is a
 *                                         scheduled/background job;
 *                                         when true, the rendered
 *                                         message is not appended to
 *                                         $run_return.
 * @global array  $run_return              Accumulates rendered output
 *                                         messages for interactive
 *                                         (non-scheduled) runs.
 * @global array  $run_search              The list of placeholder
 *                                         tokens to replace in each
 *                                         message template.
 * @global array  $runtime_messages        The message template array,
 *                                         keyed by $code.
 * @global string $PATH_RID_LOG            Log-oriented report-id link
 *                                         template fragment.
 * @global string $PATH_DID_LOG            Log-oriented data-item-id
 *                                         link template fragment.
 * @global string $PATH_RID_VIEW           View-oriented report-id link
 *                                         template fragment.
 * @global string $PATH_DID_VIEW           View-oriented data-item-id
 *                                         link template fragment.
 */
function run_error(int $code, int $RID = 0, int $DID = 0, string $notice = ''): void {
	global $run_verb, $run_scheduled, $run_return, $run_search, $runtime_messages,
	$PATH_RID_LOG, $PATH_DID_LOG, $PATH_RID_VIEW, $PATH_DID_VIEW;

	$run_output     = '';
	$run_logging    = '';

	$run_repl_log   = [ $notice, $PATH_RID_LOG,  $PATH_DID_LOG];
	$run_repl_view  = [ $notice, $PATH_RID_VIEW, $PATH_DID_VIEW];
	$run_repl_fin   = [ (string) $notice, (string) $RID, (string) $DID];

	$run_logging = str_replace($run_search, $run_repl_fin, $runtime_messages[$code]);

	$log_level = POLLER_VERBOSITY_NONE;

	if (strpos($run_logging, 'ERROR:') !== false) {
		$log_level = POLLER_VERBOSITY_LOW;
	} elseif (strpos($run_logging, 'WARNING:') !== false) {
		$log_level = POLLER_VERBOSITY_LOW;
	} elseif (strpos($run_logging, 'NOTICE:') !== false) {
		$log_level = POLLER_VERBOSITY_MEDIUM;
	}

	cacti_log($run_logging, $run_verb, 'REPORTIT', $log_level);

	if (!$run_scheduled) {
		$run_output      = str_replace($run_search, $run_repl_view, $runtime_messages[$code]);
		$run_output      = str_replace($run_search, $run_repl_fin, $run_output);
		$run_return[]    = $run_output;
	}
}

/**
 * Core report-generation engine: acquires a per-report process lock,
 * marks the report as in-process, opens an rrdtool pipe, and drives the
 * full report build (data source/RRA collection, calculations,
 * rendering, and any configured email/export delivery) for the given
 * report. Called from run_report() once its template/report lookup has
 * succeeded.
 *
 * @param int $report_id  The plugin_reportit_reports id to generate.
 * @param int $queue_id   The queue id this report run belongs to.
 * @param int $start_time The Unix timestamp this run started at, used
 *                        for logging/statistics.
 *
 * @return mixed False when the report was not calculated, because its owner
 *               was deleted or may view the device of none of its data items.
 *
 * @global array $timezones                Map of timezone identifiers
 *                                         used when rendering
 *                                         timestamps.
 * @global bool  $run_scheduled            Whether this run is a
 *                                         scheduled/background job
 *                                         (affects execution time
 *                                         limits and error output
 *                                         behavior).
 * @global array $run_return               Accumulates rendered output
 *                                         messages for interactive
 *                                         runs.
 * @global array $consolidation_functions  Map of RRA consolidation
 *                                         function identifiers used
 *                                         when reading RRD data.
 * @global mixed $rrdtool_api              The RRDtool API handle/mode
 *                                         in use.
 * @global mixed $socket_handle            The RRDtool pipe/socket
 *                                         handle used for RRD reads.
 * @global array $calc_fct_names           The list of available
 *                                         calculation function names.
 * @global array $calc_fct_names_params    Map of calculation function
 *                                         name => parameter
 *                                         definitions.
 * @global array $calc_fct_aliases         Map of calculation function
 *                                         alias => canonical name.
 * @global mixed $error                    Reserved/declared for parity
 *                                         with helper functions; not
 *                                         used directly here.
 * @global int   $email_counter            Accumulates the number of
 *                                         emails sent during this
 *                                         report run.
 * @global int   $export_counter           Accumulates the number of
 *                                         exports performed during this
 *                                         report run.
 */
function runtime($report_id, $queue_id, $start_time = 0) {
	global $timezones, $run_scheduled, $run_return, $consolidation_functions;
	global $rrdtool_api, $socket_handle, $calc_fct_names, $calc_fct_names_params;
	global $calc_fct_aliases, $error, $email_counter, $export_counter;

	if (!register_process_start('reportit', 'report', $report_id, 1800)) {
		cacti_log("WARNING: Attempted to Run ReportIt Report $report_id when it was already running", true, 'REPORTIT');
		exit(1);
	}

	// This report is in_process, so flag it!
	in_process($report_id);

	if (!$run_scheduled) {
		ini_set('max_execution_time', read_config_option('reportit_met'));
	}

	// ----- Create an rrdtool pipe -----
	$rrdtool_pipe = rrd_init();

	// ----- Define variables for Datasource and RRA descriptions -----
	$ds_description 	   = '';
	$result_description = '';

	// ----- Define variable for monitoring a valid process -----
	$valid_report = false;

	// ----- Make a note of our startpoint -----
	$runtime_sp = microtime(true);

	// ----- load default settings -----
	$report_settings = db_fetch_row_prepared('SELECT *
		FROM plugin_reportit_reports
		WHERE id = ?',
		[$report_id]);

	if (!is_array($report_settings)) {
		$report_settings = [];
	}

	// ----- A report without an owner may use no device, so it keeps its last results -----
	if (read_config_option('auth_method') != '0' && !reportit_user_exists((int) $report_settings['user_id'])) {
		cacti_log('NOTE: Report ' . $report_id . ' was not run, because its owner, the user with the id ' . $report_settings['user_id'] . ', was deleted. A report manager has to take ownership of it or give it another owner.', false, 'REPORTIT');

		return reportit_run_skipped((int) $report_id);
	}

	$rs_def = '';
	$sp_def = '';

	// ----- auto clean-up RRDlist -----
	autocleanup($report_id);

	// ----- check if BOOST is active -----
	$boost_enabled = function_exists('boost_process_poller_output') && read_config_option('boost_rrd_update_enable') == 'on' ? true : false;
	$debug_value   = ($boost_enabled ? 'enabled' : 'disabled');

	debug($debug_value, 'Boost Plugin Status');

	// ----- automatic RRDList Generation -----
	if ($report_settings['autorrdlist'] == 'on') {
		autorrdlist($report_id);
	}

	// ----- Fetch all necessary data for building a report -----
	$report_definitions = get_report_definitions($report_id);

	// ----- Leave out the data items the owner of the report may not view -----
	$skipped_items = array_values(array_diff(array_map('intval', array_column($report_definitions['data_items'], 'id')), reportit_usable_data_items((int) $report_id)));

	if (cacti_sizeof($skipped_items)) {
		cacti_log('NOTE: Report ' . $report_id . ' does not use ' . cacti_sizeof($skipped_items) . ' of its data items, because the owner of the report may not view their Devices.', false, 'REPORTIT');

		$report_definitions = reportit_skip_data_items($report_definitions, $skipped_items);
	}

	debug($report_definitions, 'Definitions');

	// ----- Define variable for dynamic time frame -----
	$dynamic     = $report_definitions['report']['sliding'] == 'on' ? true : false;
	$enable_tmz  = read_config_option('reportit_use_tmz');
	$dst_support = check_DST_support();

	// ----- Update start and enddate by using presets -----
	if ($dynamic) {
		$dates = rp_get_timespan($report_definitions['report']['preset_timespan'], $report_definitions['report']['present'], $enable_tmz);

		$report_definitions['report']['start_date'] = $dates['start_date'];
		$report_definitions['report']['end_date']   = $dates['end_date'];
	}

	// ----- Get number of RRD datasources -----
	$number_of_rrds = cacti_count($report_definitions['data_items']);

	// ----- The results of the last run stay as they are when no item may be used -----
	if (!$number_of_rrds && cacti_sizeof($skipped_items)) {
		return reportit_run_skipped((int) $report_id);
	}

	// ----- ERROR CHECK (2) -----
	// Check number of defined RRDs
	if (!$number_of_rrds > 0) {
		run_error(2, $report_id);

		in_process($report_id, 0);

		unregister_process('reportit', 'report', $report_id);

		return $run_return;
	}
	// ---------------------------

	// ----- ERROR CHECK: formulas are run with eval(), only valid ones are -----
	$invalid_formulas = reportit_invalid_formulas((int) $report_definitions['report']['template_id']);

	if (cacti_sizeof($invalid_formulas)) {
		run_error(12, $report_id, 0, 'Not calculated, the metric formulas ' . implode(', ', array_keys($invalid_formulas)) . ' are not valid');

		in_process($report_id, 0);

		unregister_process('reportit', 'report', $report_id);

		return $run_return;
	}

	$reserved_names = array_filter(array_column($report_definitions['measurands'], 'abbreviation'), 'reportit_is_reserved_name');

	if (cacti_sizeof($reserved_names)) {
		run_error(13, $report_id, 0, 'The abbreviations ' . implode(', ', $reserved_names) . ' are reserved names. The metrics are calculated, please give them another abbreviation.');
	}
	// ---------------------------

	// ----- Prepare result table -----
	// First destroy old result table if exists
	db_execute("DROP TABLE IF EXISTS plugin_reportit_results_$report_id");

	// Create new table for saving our results
	create_result_table($report_id, $skipped_items);

	// Set variable to control creation of new columns
	$create_result_table_columns = false;

	// We need a key identifier to create columns with a unique name
	// and an array with the used cf indexes.
	$keys        = [];
	$rra_indexes = [];

	foreach ($report_definitions['measurands'] as $measurand) {
		$keys[$measurand['abbreviation']]        = $measurand['id'];
		$rra_indexes[$measurand['abbreviation']] = $measurand['cf'];
	}

	// ----- Report Settings -----
	$s_date    = $report_definitions['report']['start_date'];
	$e_date    = $report_definitions['report']['end_date'];

	// ----- Template Settings -----
	$rra_types = array_flip($report_definitions['cf']);
	$ds_type   = $report_definitions['template']['ds_type'];
	$ds_items  = $report_definitions['ds_items'];
	$maximum   = $report_definitions['template']['maximum'];

	// ----- Variables -----
	$variables = $report_definitions['variables'];

	//
	// Define 5 caches to save the result of our system functions during the calculation.

	$cache     = [];
	$df_cache  = [];	// Functions > Multi-dimensional
	$dm_cache  = [];	// Metrics
	$dr_cache  = [];	// Interim results
	$dp_cache  = [];	// Functions with parameters >Multi-dimensional
	$ds_cache  = [];	// Metrics with flag 'spanned'

	foreach ($rra_types as $rra_type) {
		foreach ($calc_fct_names as $value) {
			$df_cache[$rra_type][$value] = false;
		}

		foreach ($calc_fct_names_params as $value) {
			$dp_cache[$rra_type][$value] = false;
		}

		foreach ($calc_fct_aliases as $value) {
			$dp_cache[$rra_type][$value] = false;
		}
	}

	debug($df_cache, 'Defined Cache > Functions');
	debug($dp_cache, 'Defined Cache > Functions with Parameters');

	foreach ($report_definitions['measurands'] as $array) {
		$dm_cache[$array['abbreviation']] = $array['calc_formula'];
	}

	debug($dm_cache, 'Defined Cache > Metrics');

	$cache = get_possible_rra_names($report_definitions['report']['template_id']);

	foreach ($cache as $rra) {
		foreach ($dm_cache as $key => $value) {
			$name            = $key . ':' . $rra;
			$dr_cache[$name] = false;
		}
	}

	debug($cache, 'Data Sources - Definition by Cacti');
	debug($dr_cache, 'Defined Cache > Interim Results');

	$cache	 = $report_definitions['measurands'];

	foreach ($cache as $mm) {
		if ($mm['spanned'] == 'on') {
			$ds_cache[$mm['abbreviation']] = false;
		}
	}

	debug($ds_cache, 'Defined Cache > Metrics (spanned)');
	//

	// The reason each metric without a result has none
	$failed_metrics = [];

	// ----- Start analysing each RRD -----
	for ($i = 0; $i < $number_of_rrds; $i++) {
		// ----- Interface Settings -----
		$local_data_id	 = $report_definitions['data_items'][$i]['id'];

		// ----- Get the local path of the RRD-file that belongs to the local_data_id -----
		$data_source_path 	 = get_data_source_path($local_data_id, true);

		if ($data_source_path == '') {
			run_error(5, $report_id, $local_data_id, 'Non existing RRD file.');

			continue;
		}

		// ----- See if the file exists -----
		if (read_config_option('storage_location') > 0) {
			if (!rrdtool_execute("file_exists $data_source_path", false, RRDTOOL_OUTPUT_BOOLEAN, $rrdtool_pipe, 'REPORTIT')) {
				run_error(5, $report_id, $local_data_id, 'Non existing RRD file.');

				continue;
			}
		} elseif (!file_exists($data_source_path)) {
			run_error(5, $report_id, $local_data_id, 'Non existing RRD file.');

			continue;
		}

		$maxValue       = $report_definitions['data_items'][$i]['maxValue'];
		$maxHighValue   = $report_definitions['high_counters'][$i]['maxHighValue'];

		$s_time         = $report_definitions['data_items'][$i]['start_time'];
		$e_time         = $report_definitions['data_items'][$i]['end_time'];
		$timezone       = $report_definitions['data_items'][$i]['timezone'];

		// ----- Convert weekdays -----
		$shift_startday = day_to_number($report_definitions['data_items'][$i]['start_day']);
		$shift_endday   = day_to_number($report_definitions['data_items'][$i]['end_day']);

		// ----- Participate reporting times -----
		[$s_hour, $s_min] = array_map('intval', explode(':', $s_time));
		[$e_hour, $e_min] = array_map('intval', explode(':', $e_time));

		if ($enable_tmz) {
			if (!isset($timezones[$timezone])) {
				run_error(11, $report_id, $local_data_id, $timezone);

				continue;
			}

			$offset_hour = $timezones[$timezone]['hour'];
			$offset_min  = $timezones[$timezone]['min'];
		}

		// ----- Participate reporting start- and enddate -----
		[$s_year, $s_month, $s_day] = array_map('intval', explode('-', $s_date));
		[$e_year, $e_month, $e_day] = array_map('intval', explode('-', $e_date));

		// ----- Calculate correct timestamps -----
		$f_sp = ($enable_tmz) ? gmmktime($s_hour - $offset_hour,$s_min - $offset_min,0,$s_month,$s_day,$s_year) : mktime($s_hour,$s_min,0,$s_month,$s_day,$s_year);
		$l_sp = ($enable_tmz) ? gmmktime($s_hour - $offset_hour,$s_min - $offset_min,0,$e_month,$e_day,$e_year) : mktime($s_hour,$s_min,0,$e_month,$e_day,$e_year);

		// ----- Check start and endtime -----
		if ($s_time > $e_time) {
			// Endtime is a part of next day
			$f_ep = ($enable_tmz) ? gmmktime($e_hour - $offset_hour,$e_min - $offset_min,0,$s_month,$s_day + 1,$s_year) : mktime($e_hour,$e_min,0,$s_month,$s_day + 1,$s_year);
			$l_ep = ($enable_tmz) ? gmmktime($e_hour - $offset_hour,$e_min - $offset_min,0,$e_month,$e_day + 1,$e_year) : mktime($e_hour,$e_min,0,$e_month,$e_day + 1,$e_year);
		} else {
			// Endtime is a part of same day
			$f_ep = ($enable_tmz) ? gmmktime($e_hour - $offset_hour,$e_min - $offset_min,0,$s_month,$s_day,$s_year) : mktime($e_hour,$e_min,0,$s_month,$s_day,$s_year);
			$l_ep = ($enable_tmz) ? gmmktime($e_hour - $offset_hour,$e_min - $offset_min,0,$e_month,$e_day,$e_year) : mktime($e_hour,$e_min,0,$e_month,$e_day,$e_year);
		}

		// ----- ERROR CHECK (3) -----
		// Check whether start- and endpoint are part of future timestamps (Important for timespan 'today')
		if ($f_sp > time()) {
			run_error(3, $report_id, $local_data_id);

			continue;
		}

		if ($f_ep > time()) {
			$f_ep	 = time();
			run_error(6, $report_id, $local_data_id);
		}

		if ($l_ep > time()) {
			$l_ep	 = time();

			if (!$dynamic) {
				run_error(6, $report_id, $local_data_id);
			}
		}
		// ---------------------------

		// ----- Calculate shift duration -----
		$shift_duration = ($enable_tmz)
			? $f_ep - $f_sp
			: (($s_time > $e_time) ? gmmktime($e_hour, $e_min, 0, 0, 1) - gmmktime($s_hour, $s_min, 0, 0, 0)
				: gmmktime($e_hour, $e_min, 0) - gmmktime($s_hour, $s_min, 0));

		// ----- run on demand update if Boost is enabled and cached data is part of the report period -----
		if ($boost_enabled) {
			$boost_last_run_time = db_fetch_cell("SELECT UNIX_TIMESTAMP(value)
				FROM settings
				WHERE name = 'boost_last_run_time'");

			if ($l_ep > $boost_last_run_time) {
				$output = boost_process_poller_output($local_data_id);

				debug($output, "Boost on demand update for local_data_id $local_data_id");
			}
		}

		// ----- Set options for rrd_fetch and run it! -----
		$rrd_data          = [];
		$valid_rra_indexes = [];

		foreach ($rra_types as $rra_type => $rra_index) {
			$cmd_line = "fetch $data_source_path $rra_type -s $f_sp -e $l_ep";

			debug($cmd_line, 'RRDfetch command');

			$rrd_data[$rra_index] = rrdtool_execute($cmd_line, true, RRDTOOL_OUTPUT_STDOUT);

			if (strlen($rrd_data[$rra_index]) == 0) {
				$cf = array_search($rra_index, $rra_types, true);
				run_error(5, $report_id, $local_data_id, "Can not open rrdfile or CF '$cf' does not match.");
			} else {
				$valid_rra_indexes[] = $rra_index;
			}

			debug($rrd_data[$rra_index], 'RRDtool Cacti > RRDfetch - Raw data');
		}

		// ----- Break up if we were not able to fetch any data -----
		if (cacti_sizeof($valid_rra_indexes) == 0) {
			run_error(5, $report_id, $local_data_id, 'Can not open rrdfile or CFs do not match.');

			continue;
		} else {
			// transform data that has not been fetch via the PHP based RRDtool API
			foreach ($rrd_data as $rra_index => $data) {
				if (in_array($rra_index, $valid_rra_indexes, true)) {
					// the raw fetch output is replaced by its parsed form
					$parsed = [];

					transform($data, $parsed, $report_definitions['template']);

					$rrd_data[$rra_index] = $parsed;

					debug($rrd_data[$rra_index], 'Transformed RAW data.');
				}
			}
		}

		// ----- Read header informations from rrd_data array -----
		$index = $valid_rra_indexes[0];

		if (is_array($rrd_data[$index]) && isset($rrd_data[$index]['start'])) {
			$rrd_f_mp    = $rrd_data[$index]['start'] + $rrd_data[$index]['step'];    // rrd_f_mp = first measured value
			$rrd_ep      = $rrd_data[$index]['end'];
			$rrd_p_mp    = $rrd_data[$index]['end'] - $rrd_data[$index]['step'];      // rrd_p_mp = penultimate measured value
			$rrd_step    = $rrd_data[$index]['step'];
			$rrd_ds_cnt  = $rrd_data[$index]['ds_cnt'];
			$rrd_ds_namv = $rrd_data[$index]['ds_namv'];
			$rrd_nan     = 0;
		} else {
			cacti_log("WARNING: Problems with DS[$local_data_id]", false, 'REPORTIT');

			continue;
		}

		// ----- Generate all required informations for calculating -----
		$rrd_ad_data = get_type_of_request((int) $shift_startday, (int) $shift_endday, (int) $f_sp, (int) $l_sp, $e_hour,
			$shift_duration, $rrd_f_mp, $rrd_ep, $rrd_step,
			$rrd_ds_cnt, $dst_support);

		debug($rrd_ad_data, 'Determined mask for filtering');

		// ----- ERROR CHECK (5) -----
		// Check if startpoints are available
		if ($rrd_ad_data == false) {
			run_error(7, $report_id, $local_data_id);

			continue;
		}
		// ---------------------------

		// ----- Calculate correction factor for data source type: 'COUNTER' -----
		$corr_factor_start = 1;
		$corr_factor_end   = 1;

		if ($ds_type == 2) {
			$corr_factor_start = ($rrd_f_mp - $f_sp) / $rrd_step;
			$corr_factor_end   = ($l_ep - $rrd_p_mp) / $rrd_step;
		}

		// intersect all used data source items get the correct index keys
		if (is_array($ds_items)) {
			$rrd_ds_namv = array_intersect($rrd_ds_namv, $ds_items);
		} else {
			$rrd_ds_namv = array_intersect($rrd_ds_namv, [$ds_items]);
		}

		// ----- Prepare data for normal calculating -----
		foreach ($rrd_data as $rra_index => $data) {
			$pre_data[$rra_index] = get_prepared_data($rrd_data[$rra_index]['data'], $rrd_ad_data,
				$rrd_ds_cnt, $ds_type, $corr_factor_start, $corr_factor_end, $rrd_ds_namv, $rrd_nan);

			unset($rrd_data[$rra_index]);

			debug($rrd_ad_data, 'Filtered list (includes corr factor)');
		}

		debug($pre_data, 'Data for calculation');

		// update the data source counter
		$rrd_ds_cnt = cacti_count($rrd_ds_namv);

		// ----- Update variables and create calculating parameters -----
		if ($maxValue !== null && $maxValue != 0) {
			if ($maxValue > 0 && $maxValue < 4294967295) {
				foreach ($report_definitions['ds_items'] as $key => $ds_name) {
					$variables['maxValue:' . $ds_name] = $maxValue;
				}
			} elseif ($maxValue == 4294967295 && $maxHighValue !== null) {
				foreach ($report_definitions['ds_items'] as $key => $ds_name) {
					$variables['maxValue:' . $ds_name] = $maxHighValue * 1000000;
				}
			} elseif ($maxValue == 4294967295 && $maxHighValue === null) {
				/**
				 * This is a 10G interface (or higher), but ifHighSpeed counter is not available.
				 * Individual configured maximum per data source item will be preferred if it is higher than the maximum of the 32 Bit counter
				 * If that it not the case, then assume we have a maximum of 10G
				 */
				foreach ($report_definitions['maxRRDValues'] as $key => $array) {
					$variables['maxValue:' . $report_definitions['ds_items'][$key]] = ($array[$i]['maxRRDValue'] > 4294967295)
						? $array[$i]['maxRRDValue']
						: 10000000000;
				}
			}
		} else {
			foreach ($report_definitions['maxRRDValues'] as $key => $array) {
				$variables['maxValue:' . $report_definitions['ds_items'][$key]] = $array[$i]['maxRRDValue'];
			}
		}

		foreach ($report_definitions['maxRRDValues'] as $key => $array) {
			$variables['maxRRDValue:' . $report_definitions['ds_items'][$key]] = $array[$i]['maxRRDValue'];
		}

		$variables['step'] = $rrd_step;
		$variables['nan']  = $rrd_nan;

		// add data query variables as new $variables[]
		// better put this into get_report_definitions???
		$data_query_variables = get_possible_data_query_variables($report_definitions['report']['template_id']);

		if (cacti_sizeof($data_query_variables)) {
			// get all data for given local data id first
			$data_local = db_fetch_row_prepared('SELECT *
				FROM data_local
				WHERE id = ?',
				[$local_data_id]);

			foreach ($data_query_variables as $dq_variable) {
				if (isset($data_local['id'])) {
					// now fetch the cached data for given query variable
					$sql = 'SELECT field_value
						FROM host_snmp_cache
						WHERE host_id = ?
						AND snmp_query_id = ?
						AND field_name = ?
						AND snmp_index = ?
						AND present > 0';

					// and update the value for the given data query cache variable
					$dq_variable_value = db_fetch_cell_prepared($sql, [$data_local['host_id'], $data_local['snmp_query_id'], $dq_variable, $data_local['snmp_index']]);

					$variables[$dq_variable] = ($dq_variable_value === false) ? REPORTIT_NAN : $dq_variable_value;
				} else {
					$variables[$dq_variable] = REPORTIT_NAN;
				}
			}
		}

		$params['rrd_ds_cnt']   = $rrd_ds_cnt;
		$params['rras']         = $rrd_ds_namv;
		$params['rra_indexes']  = $rra_indexes;

		debug($variables, 'Variables');

		// Start calculation
		$results  = calculate($pre_data, $params, $variables, $df_cache, $dm_cache, $dr_cache, $dp_cache, $ds_cache, $failed_metrics);

		debug($results, 'Calculation results for saving');
		// Start calculation

		// ----- Create new columns for table 'rrd_results_$report_id' -----
		if ($create_result_table_columns == false) {
			// Create the sql string
			$list = '';

			foreach ($results as $key => $value) {
				if ($key != '_spanned_') {
					foreach ($value as $mea_key => $value) {
						$list .= " ADD `{$key}__{$keys[$mea_key]}` DOUBLE,";
					}
				} else {
					foreach ($value as $mea_key => $value) {
						$list .= " ADD `spanned__{$keys[$mea_key]}` DOUBLE,";
					}
				}
			}

			// Remove last comma and complete the sql string
			$list = substr($list, 0, strlen($list) - 1);
			$list = "ALTER TABLE plugin_reportit_results_$report_id $list";

			// Add columns
			db_execute($list);

			// Update output variable
			$create_result_table_columns = true;

			// Update variable 'Datasource description'
			foreach ($rrd_ds_namv as $value) {
				$ds_description = $ds_description . "$value|";
			}
			// Remove last '|'
			$ds_description = substr($ds_description, 0, strlen($ds_description) - 1);

			// Update variable 'Result Definition'
			$first_element = reset($results);

			foreach ($first_element as $key => $value) {
				$result_description = $result_description . "{$keys[$key]}|";
			}

			// Remove last '|' and add the number of id
			$rs_def = substr($result_description, 0, strlen($result_description) - 1) . '-' . cacti_count($first_element);

			// Update variable 'Spanned Definition'
			$spanned_description = '';

			foreach ($results['_spanned_'] as $key => $value) {
				$spanned_description = $spanned_description . "{$keys[$key]}|";
			}

			// Remove last '|' and add the number of id
			$sp_def = substr($spanned_description, 0, strlen($spanned_description) - 1) . '-' . cacti_count($results['_spanned_']);

			// Set report's state valid
			$valid_report = true;
		}

		// ----- Save results into the MySQL database -----
		// Create the sql string
		$list = '';

		foreach ($results as $key => $value) {
			if ($key != '_spanned_') {
				foreach ($value as $mea_key => $value) {
					$list .= " `{$key}__{$keys[$mea_key]}` = $value,";
				}
			} else {
				foreach ($value as $mea_key => $value) {
					$list .= " `spanned__{$keys[$mea_key]}` = $value,";
				}
			}
		}

		// Remove last comma
		$list = substr($list, 0, strlen($list) - 1);

		// Save values
		db_execute("REPLACE plugin_reportit_results_$report_id SET id = $local_data_id, $list");
	}

	// once per metric, however many data sources are concerned
	foreach ($failed_metrics as $abbreviation => $reason) {
		run_error(13, $report_id, 0, "The metric $abbreviation of the report '{$report_definitions['report']['name']}' has no result for at least one data source: $reason.");
	}

	// store results in the table, with the report data

	// ----- Close socket connection if its open -----
	if ($socket_handle != '' && !$run_scheduled) {
		if (function_exists('disc_rrdtool_server')) {
			disc_rrdtool_server();
		}
	}

	// ----- Make a note of our endpoint -----
	$runtime_ep = microtime(true);

	// ----- Calculate runtime -----
	$runtime = round($runtime_ep - $runtime_sp, 2);

	// ----- ERROR CHECK (7) -----
	if ($valid_report != true) {
		run_error(4, $report_id);
		in_process($report_id, 0);

		unregister_process('reportit', 'report', $report_id);

		return $run_return;
	}
	// ---------------------------

	// ----- Save/update report data -----
	$now = date('Y-m-d H:i:s');

	db_execute_prepared('UPDATE plugin_reportit_reports
		SET last_started = ?, last_runtime = ?, start_date = ?, end_date = ?,
		ds_description = ?, rs_def = ?, sp_def = ?
		WHERE id = ?',
		[$now, $runtime, $s_date, $e_date, $ds_description, $rs_def, $sp_def, $report_id]);

	// ----- Email -----
	if ($run_scheduled) {
		// export report to custom format
		// if (read_config_option('reportit_auto_export') == 'on'
		//	&& $report_definitions['report']['autoexport'] != 'None'
		//	&& $report_definitions['report']['autoexport'] != '') {
		//
		//	$export = autoexport($report_id);
		//
		//	if ($export) {
		//		$export_counter++;
		//	}
		// }
		$report_data = reportit_prepare_store_report_results($report_id, $queue_id, $start_time);

		if ($report_data) {
			run_error(13, $report_id, 0, "EMAIL: $report_data");
		}

		// create and send out an email
//		if (read_config_option('reportit_email') == 'on') {
//			if ($report_definitions['report']['auto_email'] == 'on') {
//				if ($error) {
//					run_error(13, $report_id, 0, "EMAIL: $error");
//				} else {
//					$email_counter++;
//				}
//			}
//		}
	}

	// ----- Return messages and runtime-----
	$run_return['last_runtime'] = $runtime;

	in_process($report_id, 0);

	unregister_process('reportit', 'report', $report_id);

	return $run_return;
}

/**
 * Ends a run that leaves the stored results of a report as they are. Called
 * from runtime() when the report may use none of its data items.
 *
 * @param int $report_id The plugin_reportit_reports id.
 *
 * @return bool Always false, the return value of runtime() for such a run.
 */
function reportit_run_skipped(int $report_id): bool {
	in_process($report_id, 0);

	unregister_process('reportit', 'report', $report_id);

	return false;
}

/**
 * Rebuilds a report's list of data items: removes any rrdlist entries
 * that no longer exist, then re-adds all items currently matching the
 * report's configured Device Template Filter and Data Source Filter.
 * Called from runtime() before a report is generated.
 *
 * @param int $reportid The plugin_reportit_reports id to rebuild the
 *                      data item list for.
 *
 * @return void
 */
function autorrdlist($reportid): void {
	global $timezone, $shifttime, $shifttime2, $weekday;

	// fetch data for current report
	$report_data = db_fetch_row_prepared('SELECT *
		FROM plugin_reportit_reports
		WHERE id = ?',
		[$reportid]);

	if (!is_array($report_data)) {
		$report_data = [];
	}

	$header_label = $report_data['description'] . ' ID: ' . $reportid;

	if ($report_data['host_template_id'] != 0) {
		$desc = db_fetch_cell_prepared('SELECT name
			FROM host_template
			WHERE id = ?',
			[$report_data['host_template_id']]);

		$header_label .= ', using Device Template Filter: ' . $desc;
	}

	if ($report_data['site_id'] != 0) {
		$desc = db_fetch_cell_prepared('SELECT name
			FROM sites
			WHERE id = ?',
			[$report_data['host_template_id']]);

		$header_label .= ', using Site Filter: ' . $desc;
	}

	if (read_config_option('log_verbosity', true) == POLLER_VERBOSITY_DEBUG) {
		cacti_log('Running AutoRRDList for Report: ' . $header_label, false, 'REPORTIT');
	}

	// how many rows are already there?
	$current_rows = db_fetch_cell_prepared('SELECT COUNT(*)
		FROM plugin_reportit_data_items
		WHERE report_id = ?',
		[$reportid]);

	// Get the filter setting by template
	$template_filter = db_fetch_row_prepared('SELECT b.pre_filter, b.data_template_id
	    FROM plugin_reportit_reports AS a
	    INNER JOIN plugin_reportit_templates AS b
	    ON a.template_id = b.id
	    WHERE a.id = ?', [$reportid]);

	if (!is_array($template_filter)) {
		$template_filter = [];
	}

	$sql_params = [];

	// Get all RRDs which are not in RRD table and match with filter settings
	$sql = 'SELECT a.local_data_id AS id, a.name_cache
	    FROM data_template_data AS a
	    LEFT JOIN (
			SELECT * FROM plugin_reportit_data_items WHERE report_id = ?
		) AS b
	    ON a.local_data_id = b.id';

	$sql_params[] = $reportid;

	// apply Device Template Id filter, if any
	if ($report_data['host_template_id'] != 0 && $report_data['site_id'] == 0) {
		$sql .= 'LEFT JOIN data_local AS c
			ON c.id = a.local_data_id
			LEFT JOIN host AS d
			ON d.id = c.host_id
			LEFT JOIN host_template AS e
			ON e.id = d.host_template_id';
	} elseif ($report_data['host_template_id'] != 0 && $report_data['site_id'] != 0) {
		$sql .= 'LEFT JOIN data_local AS c
			ON c.id = a.local_data_id
			LEFT JOIN host AS d
			ON d.id = c.host_id
			LEFT JOIN host_template AS e
			ON e.id = d.host_template_id
			LEFT JOIN sites AS s
			ON d.site_id = s.id';
	} elseif ($report_data['host_template_id'] == 0 && $report_data['site_id'] != 0) {
		$sql .= 'LEFT JOIN data_local AS c
			ON c.id = a.local_data_id
			LEFT JOIN host AS d
			ON d.id = c.host_id
			LEFT JOIN sites AS s
			ON d.site_id = s.id';
	}

	$sql .= ' WHERE b.id IS NULL
	    AND a.local_data_id != 0
	    AND a.data_template_id = ?';

	$sql_params[] = $template_filter['data_template_id'];

	if ($template_filter['pre_filter'] != '') {
		$sql .= ' AND a.name_cache LIKE ?';
		$sql_params[] = '%' . $template_filter['pre_filter'] . '%';
	}

	if (isset_request_var('host_filter') && get_request_var('host_filter') != 'Any') {
		$sql .= ' AND a.name_cache LIKE ?';
		$sql_params[] = '%' . get_request_var('host_filter') . '%';
	}

	if (isset_request_var('text_filter') && get_request_var('text_filter') != '') {
		$sql .= ' AND a.name_cache LIKE ?';
		$sql_params[] = '%' . get_request_var('txt_filter') . '%';
	}

	// set the sql for the device template id
	if ($report_data['host_template_id'] != 0) {
		$sql .= ' AND e.id = ?';
		$sql_params[] = $report_data['host_template_id'];
	}

	// set the sql for the site id
	if ($report_data['site_id'] != 0) {
		$sql .= ' AND s.id = ?';
		$sql_params[] = $report_data['site_id'];
	}

	// set the filter on the name cache
	if ($report_data['data_source_filter'] != '') {
		$sql .= ' AND a.name_cache LIKE ?';
		$sql_params[] = '%' . $report_data['data_source_filter'] . '%';
	}

	// only the data sources the owner of the report may view
	$sql .= ' AND a.local_data_id IN (
		SELECT dl.id
		FROM data_local AS dl
		WHERE ' . reportit_report_device_sql((int) $reportid, 'dl') . ')';

	$sql .= ' ORDER BY a.name_cache';

	$rrdlist = db_fetch_assoc_prepared($sql, $sql_params);

	// how many inserts required?
	$number_of_matches = cacti_count($rrdlist);

	if ($number_of_matches == 0) {
		if (read_config_option('log_verbosity', true) == POLLER_VERBOSITY_DEBUG) {
			cacti_log('Current Rows: ' . $current_rows . ' New Rows: ' . $number_of_matches . '. No Change required for Report ' . $reportid, false, 'REPORTIT');
		}
	} else {
		// security check: do not change rrdlist by more than settings['reportit_maxrrdchg'] items a time
		$maxrrdchg = read_config_option('reportit_maxrrdchg');

		if ($number_of_matches > $maxrrdchg) {
			array_splice($rrdlist, $maxrrdchg);

			// reduce the number of data items to defined limitation
			if (read_config_option('log_verbosity', true) == POLLER_VERBOSITY_DEBUG) {
				cacti_log('Current Rows: ' . $current_rows . ' New Rows: ' . $number_of_matches . ' Max. Change: ' . $maxrrdchg . ' mismatch. Auto-Generate RRD List Processing limited for Report ' . $reportid, false, 'REPORTIT');
			}
		}

		$enable_tmz	 = read_config_option('reportit_use_tmz');
		$tmz		       = ($enable_tmz) ? "'GMT'" : "'" . date('T') . "'";
		$columns	    = '';
		$values		    = '';
		$rrd 		      = '';

		// load data item presets
		$presets = db_fetch_row_prepared('SELECT *
			FROM plugin_reportit_presets
			WHERE id = ?',
			[$reportid]);

		if (!is_array($presets)) {
			$presets = [];
		}

		if (cacti_sizeof($presets)) {
			$presets['report_id'] = $reportid;

			foreach ($presets as $key => $value) {
				$columns .= ', ' . $key;

				if ($key != 'id') {
					$values .= ',' . db_qstr($value);
				}
			}
		} else {
			$columns = ' id, report_id';
			$values .= ',' . db_qstr($reportid);
		}

		foreach ($rrdlist as $rd) {
			$rrd .= '(' . $rd['id'] . ' ' . $values . '),';

			cacti_log('Adding Id: ' . $rd['id'] . ' to Report ' . $reportid, false, 'REPORTIT', POLLER_VERBOSITY_DEBUG);
		}

		$rrd     = substr($rrd, 0, strlen($rrd) - 1);
		$columns = substr($columns, 1);

		// save
		db_execute("INSERT INTO plugin_reportit_data_items ($columns) VALUES $rrd");
	}
}

/**
 * Removes a report's data items whose underlying data source no
 * longer exists (left-joined against data_template_data and matched on
 * a null name_cache). Called from runtime() before a report is
 * generated.
 *
 * @param int $report_id The plugin_reportit_reports id to clean up
 *                       data items for.
 *
 * @return void
 */
function autocleanup($report_id): void {
	$data_items = db_custom_fetch_flat_string("SELECT a.id
		FROM plugin_reportit_data_items AS a
		LEFT JOIN data_template_data AS b
		ON b.local_data_id = a.id
		WHERE a.report_id = $report_id
		AND b.name_cache IS NULL");

	if ($data_items) {
		db_execute_prepared("DELETE FROM `plugin_reportit_data_items`
			WHERE `plugin_reportit_data_items`.`report_id` = ?
			AND `plugin_reportit_data_items`.`id` in ($data_items)",
			[$report_id]);
	}
}

/**
 * Automatically exports a completed report's output file to its
 * configured export folder (report-specific, template-specific, or the
 * global default), creating the destination directory structure as
 * needed. Called from runtime() after a report has finished generating
 * when auto-export is enabled for it.
 *
 * @param int $report_id The plugin_reportit_reports id whose output
 *                       should be exported.
 *
 * @return bool
 */
function autoexport($report_id): bool {
	// load report settings
	$report_settings = db_fetch_row_prepared('SELECT *
		FROM plugin_reportit_reports
		WHERE id = ?',
		[$report_id]);

	if (!is_array($report_settings)) {
		$report_settings = [];
	}

	// main export folder
	$main_folder = read_config_option('reportit_exp_folder');

	if ($main_folder != '') {
		$main_folder .= (substr($main_folder, -1) == '/') ? '' : '/';
	} else {
		$main_folder = REPORTIT_EXP_FD;
	}

	// export folder per template definition
	$template_folder = db_fetch_cell_prepared('SELECT b.export_folder
		FROM plugin_reportit_reports AS a
		INNER JOIN plugin_reportit_templates as b
		ON a.template_id = b.id
		WHERE a.id = ?',
		[$report_id]);

	$template_id = $report_settings['template_id'];

	// define the correct report folder
	if ($template_folder != '') {
		$template_folder .= (substr($template_folder, -1) == '/') ? '' : '/';
		$report_folder    = $template_folder . "$report_id/";
	} else {
		// check if main export folder is available
		if (!is_dir($main_folder)) {
			run_error(17, $report_id, 0, "Main export folder '{$main_folder}' does not exist.");

			return false;
		}

		$template_folder = $main_folder . "$template_id/";
		$report_folder   = $template_folder . "$report_id/";
	}

	// check if the template folder is available or try to create it
	if (!is_dir($template_folder)) {
		run_error(16, $report_id, 0, "Export folder '$template_folder' does not exist.");

		// try to create that folder
		if (mkdir($template_folder, 0755, true) == false) {
			run_error(17, $report_id, 0, "Unable to create export folder '$template_folder'.");

			return false;
		} else {
			run_error(16, $report_id, 0, "New export folder '$template_folder' created.");
		}
	}

	// check if report folder is available or try to create it
	if (!is_dir($report_folder)) {
		run_error(16, $report_id, 0, "Export folder '$report_folder' does not exist.");

		// try to create that folder
		if (mkdir($report_folder, 0755, true) == false) {
			run_error(17, $report_id, 0, "Unable to create export folder '$report_folder'.");

			return false;
		} else {
			run_error(16, $report_id, 0, "New export folder '$report_folder' created.");
		}
	}

	// try to create a new report export file
	$file_format     = ($report_settings['autoexport'] != '') ? $report_settings['autoexport'] : 'CSV';
	$file_type       = ($file_format != 'SML') ? strtolower($file_format) : 'xml';
	$filename        = $report_settings['start_date'] . '_' . $report_settings['end_date'] . '.' . $file_type;
	$report_path     = $report_folder . $filename;
	$export_function = 'export_to_' . $file_format;

	// clean up the export folder if necessary
	if ($report_settings['autoexport_max_records']) {
		if ($path_handle = opendir($report_folder)) {
			$file_format_length = strlen($file_format);

			$files = [];

			while (false !== ($file = readdir($path_handle))) {
				if (substr($file, -$file_format_length) == $file_type) {
					[$start, $end]        = explode('_', $file);
					[$year, $month, $day] = array_map('intval', explode('-', $start));

					$files[mktime(0,0,0,$month, $day, $year)] = $file;
				}
			}

			ksort($files);
			closedir($path_handle);

			if (cacti_sizeof($files) > $report_settings['autoexport_max_records']) {
				// define the number of files that has to be dropped
				$num_of_drops = sizeof($files) - $report_settings['autoexport_max_records'] + 1;

				$files = array_slice($files, 0, $num_of_drops);

				foreach ($files as $filename) {
					if (!unlink($report_folder . $filename)) {
						run_error(17, $report_id, 0, "Unable to delete old export file path '{$report_folder}{$filename}'.");
					}
				}
			}
		} else {
			run_error(17, $report_id, 0, "Unable read export folder '{$report_folder}'.");
		}
	}

	if (file_exists($report_path) && !is_writeable($report_path)) {
		run_error(17, $report_id, 0, "Export path '{$report_path}' is not writable.");

		return false;
	}

	if (!is_writeable(dirname($report_path))) {
		run_error(17, $report_id, 0, "Export path '" . dirname($report_path) . "' is not writable.");

		return false;
	} else {
		$file_handle = fopen($report_path, 'a');

		if (!$file_handle) {
			run_error(17, $report_id, 0, "Unable to create export file '{$report_path}'.");

			return false;
		}

		// load export data and write it into the export file
		if (function_exists($export_function)) {
			$data = get_prepared_report_data($report_id, 'export');
			$data = $export_function($data);

			fwrite($file_handle, $data);
		}

		fclose($file_handle);
	}

	return true;
}

/**
 * display_version - displays version information
 */
function display_version(): void {
	$version = plugin_reportit_version()['version'];
	print "ReportIt Main Poller, Version $version, " . COPYRIGHT_YEARS . PHP_EOL;
}

/**
 * Prints the version banner followed by this script's command-line
 * usage summary. Called when invoked with '--help'/'-h' or with
 * invalid/missing arguments.
 *
 * @return void
 */
function display_help(): void {
	display_version();

	print PHP_EOL;

	print 'usage: poller_reportit.php [ --report-id=N ] [ --queue-id=N ] [ --scheduled ] [ --retry=N ] [--verbose] [--debug]' . PHP_EOL . PHP_EOL;

	print 'Cacti\'s ReportIt main poller.  This poller is the launcher for ReportIt reports.' . PHP_EOL . PHP_EOL;

	print 'Provide either of the following:' . PHP_EOL;
	print '  --report-id=N  Run as specific report now' . PHP_EOL;
	print '  --queue-id=N   The queued report id' . PHP_EOL;

	print 'Optional:' . PHP_EOL;
	print '  --debug        Provide debug output' . PHP_EOL;
	print '  --scheduled    Run the scheduled reports' . PHP_EOL;
	print '  --retry=N      With --report-id, send the stored results of run N again' . PHP_EOL;
	print '  --verbose      Provide verbose output' . PHP_EOL . PHP_EOL;
}
