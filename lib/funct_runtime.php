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

// retry_time while a queued report's mail is sent; never a time a retry is due
if (!defined('REPORTIT_RETRY_SENDING')) {
	define('REPORTIT_RETRY_SENDING', 1);
}

/**
 * Creates a report's dedicated per-report results table (if it does
 * not already exist) and seeds it with one row per configured data
 * item id. Called when a report is first run/scheduled.
 *
 * @param int   $report_id The plugin_reportit_reports id to create the
 *                         results table for.
 * @param int[] $skipped   The ids of data items this run does not use.
 *
 * @return void
 */
function create_result_table(int $report_id, array $skipped = []): void {
	// Create the sql syntax
	db_execute("CREATE TABLE IF NOT EXISTS plugin_reportit_results_$report_id (
		`id` int(11) NOT NULL DEFAULT 0,
		PRIMARY KEY (`id`))
		ENGINE=InnoDB");

	// Copy all actual ids from rrdlist
	db_execute_prepared("INSERT INTO plugin_reportit_results_$report_id
		SELECT `id`
		FROM plugin_reportit_data_items
		WHERE report_id = ?" . (cacti_sizeof($skipped) ? ' AND id NOT IN (' . implode(',', array_map('intval', $skipped)) . ')' : ''),
		[$report_id]);
}

/**
 * Checks whether the owner of a report was deleted, and tells the
 * administrator in the log what to do. Such a report may use no device, unless
 * Cacti runs without authentication. Called before a report is calculated and
 * when it has no results to send.
 *
 * @param int $report_id The plugin_reportit_reports id.
 * @param int $owner     The user id of the owner.
 *
 * @return bool True if the owner was deleted.
 */
function reportit_owner_was_deleted(int $report_id, int $owner): bool {
	if (read_config_option('auth_method') == '0' || reportit_user_exists($owner)) {
		return false;
	}

	cacti_log("NOTE: Report $report_id was not run or sent, because its owner, the user with the id $owner, was deleted. A report manager has to take ownership of it or give it another owner.", false, 'REPORTIT');

	return true;
}

/**
 * Removes data items from the definitions of a report run. runtime() reads the
 * items, their high speed counters and their maxima by position, so all three
 * lists keep the same order.
 *
 * @param array $definitions The report definitions, see get_report_definitions().
 * @param int[] $skipped     The ids of the data items to leave out.
 *
 * @return array The definitions without these data items.
 */
function reportit_skip_data_items(array $definitions, array $skipped): array {
	$used = fn ($item) => !in_array((int) $item['id'], $skipped, true);

	$definitions['data_items']    = array_values(array_filter($definitions['data_items'], $used));
	$definitions['high_counters'] = array_values(array_filter($definitions['high_counters'], $used));

	foreach ($definitions['maxRRDValues'] as $key => $items) {
		$definitions['maxRRDValues'][$key] = array_values(array_filter($items, $used));
	}

	return $definitions;
}

/**
 * Gathers the full set of information needed to run a report: the
 * report row, its data items (with resolved max RRD/high-speed
 * values), its template, its measurands (and their used consolidation
 * functions), its saved variable values, and the underlying data
 * template's RRD source type/step/RRA definitions. Called from
 * runtime() at the start of a report run.
 *
 * @param int $report_id The plugin_reportit_reports id to gather
 *                       definitions for.
 *
 * @return array The assembled report definitions: report, data_items,
 *               high_counters, maxRRDValues, template, measurands,
 *               variables, cf, ds_items.
 *
 * @global array $consolidation_functions Map of RRA consolidation
 *                                       function identifiers, used to
 *                                       resolve each measurand's
 *                                       consolidation function label.
 */
function get_report_definitions(int $report_id): array {
	global $consolidation_functions;

	$report_definition = [];

	// Fetch report's definition
	$report = db_fetch_row_prepared('SELECT *
		FROM plugin_reportit_reports
		WHERE id = ?',
		[$report_id]);

	if (!is_array($report)) {
		$report = [];
	}

	// Fetch all RRD definitions
	$data_items = db_fetch_assoc_prepared('SELECT
		MAX(IF(c.field_name = "ifSpeed", c.field_value, c.field_value * 1000000)) AS `maxValue`, a.*
		FROM plugin_reportit_data_items AS a
		LEFT JOIN data_local AS b
		ON b.id = a.id
		LEFT JOIN host_snmp_cache AS c
		ON c.host_id = b.host_id
		AND c.snmp_index = b.snmp_index
		AND c.snmp_query_id = b.snmp_query_id
		AND c.field_name IN ("ifSpeed", "ifHighSpeed")
		WHERE a.report_id = ?
		GROUP BY a.id
		ORDER BY a.id',
		[$report_id]);

	// Fetch all high counters
	$high_counters = db_fetch_assoc_prepared('SELECT c.field_value as maxHighValue, a.id
		FROM plugin_reportit_data_items AS a
		LEFT JOIN data_local AS b
		ON b.id=a.id
		LEFT JOIN host_snmp_cache AS c
		ON c.host_id=b.host_id
		AND c.snmp_index=b.snmp_index
		AND c.snmp_query_id=b.snmp_query_id
		AND c.field_name="ifHighSpeed"
		WHERE a.report_id = ?
		ORDER BY a.id',
		[$report_id]);

	// a failed query leaves the report without data items, as an empty one
	$data_items    = is_array($data_items) ? $data_items : [];
	$high_counters = is_array($high_counters) ? $high_counters : [];

	// Fetch all template informations
	$template = db_fetch_row_prepared('SELECT *
		FROM plugin_reportit_templates
		WHERE id = ?',
		[$report['template_id']]);

	if (!is_array($template)) {
		$template = [];
	}

	// Fetch all all data source items
	$sql = 'SELECT data_source_name
		FROM plugin_reportit_data_source_items
		WHERE template_id = ' . $report['template_id'] . '
		AND id != 0
		ORDER BY id';

	$ds_items = db_custom_fetch_flat_array($sql);

	if (!is_array($ds_items)) {
		$ds_items = [];
	}

	$maxRRDValues = [];

	foreach ($ds_items as $key => $data_source_name) {
		/**
		 * We need to process this list as the maxRRDValue can contain |query_ifSpeed|
		 * and |query_ifHighSpeed|.
		 */
		$temp_results = db_fetch_assoc_prepared('SELECT rdi.id, dtr.rrd_maximum AS maxRRDValue,
			dl.host_id, dl.snmp_query_id, dl.snmp_index
			FROM plugin_reportit_data_items AS rdi
			LEFT JOIN data_template_rrd AS dtr
			ON dtr.local_data_id = rdi.id
			LEFT JOIN data_local AS dl
			ON dl.id = dtr.local_data_id
			WHERE dtr.data_template_id = ?
			AND rdi.report_id = ?
			AND dtr.data_source_name = ?
			ORDER BY rdi.id',
			[$template['data_template_id'], $report_id, $data_source_name]);

		$fin_results = [];

		if (cacti_sizeof($temp_results)) {
			foreach ($temp_results as $r) {
				$pre = $r['maxRRDValue'];

				if (strpos($pre, '|') !== false) {
					$post = substitute_snmp_query_data($pre, $r['host_id'], $r['snmp_query_id'], $r['snmp_index']);
				} else {
					$post = $pre;
				}

				$fin_results[] = ['id' => $r['id'], 'maxRRDValue' => $post];
			}
		}

		$maxRRDValues[$key] = $fin_results;
	}

	// Fetch all measurands
	$measurands = db_fetch_assoc_prepared('SELECT *
		FROM plugin_reportit_measurands
		WHERE template_id = ?
		ORDER BY id',
		[$report['template_id']]);

	// filter out all used consolidation function
	$cf = [];

	if (cacti_sizeof($measurands)) {
		foreach ($measurands as $measurand) {
			$cf[$measurand['cf']] = $consolidation_functions[$measurand['cf']];
		}
	}

	// Fetch all variables
	$rvars = db_fetch_assoc_prepared('SELECT variable_id AS id, value
		FROM plugin_reportit_rvars
		WHERE report_id = ?',
		[$report_id]);

	// Fetch the data_source_type
	$tmp = db_fetch_row_prepared('SELECT DISTINCT data_source_type_id AS ds_type, rrd_maximum AS maximum
		FROM data_template_rrd
		WHERE data_template_id = ?
		AND local_data_id = 0',
		[$template['data_template_id']]);

	if (!is_array($tmp)) {
		$tmp = [];
	}

	$template['ds_type'] = $tmp['ds_type'];
	$template['maximum'] = $tmp['maximum'];

	// Fetch the standard rrd_step
	$template['step'] = db_fetch_cell_prepared('SELECT DISTINCT rrd_step
		FROM data_template_data
		WHERE data_template_id = ?
		AND local_data_id = 0',
		[$template['data_template_id']]);

	// Fetch RRA definitions
	$template['RRA'] = db_fetch_assoc('SELECT steps, timespan
		FROM data_source_profiles_rra
		WHERE data_source_profile_id=1
		ORDER BY timespan');

	// Rebuild the variables
	$variables = [];

	foreach ($rvars as $key => $value) {
		$name             = 'c' . $value['id'] . 'v';
		$variables[$name] = $value['value'];
	}

	// Construct the return-array 'report_definitions'
	$report_definitions['report']        = $report;
	$report_definitions['data_items']    = $data_items;
	$report_definitions['high_counters'] = $high_counters;
	$report_definitions['maxRRDValues']  = $maxRRDValues;
	$report_definitions['template']      = $template;
	$report_definitions['measurands']    = $measurands;
	$report_definitions['variables']     = $variables;
	$report_definitions['cf']            = $cf;
	$report_definitions['ds_items']      = $ds_items;

	return $report_definitions;
}

/**
 * Converts a localized weekday name (Monday-Sunday) into its ISO-8601
 * numeric day-of-week (1-7). Called from schedule/timespan calculation
 * code when a weekday is specified by name.
 *
 * @param string $day The localized weekday name to convert.
 *
 * @return int|null The ISO-8601 day number (1=Monday..7=Sunday), or
 *                  null if $day doesn't match a known weekday name.
 */
function day_to_number(string $day): int|null {
	switch($day) {
		case __('Monday', 'reportit'):
			return 1;
		case __('Tuesday', 'reportit'):
			return 2;
		case __('Wednesday', 'reportit'):
			return 3;
		case __('Thursday', 'reportit'):
			return 4;
		case __('Friday', 'reportit'):
			return 5;
		case __('Saturday', 'reportit'):
			return 6;
		case __('Sunday', 'reportit'):
			return 7;
	}

	return null;
}

/**
 * Classifies a report's requested time range against the underlying
 * RRD's actual stored range/step and DST support, computing weekday
 * inclusion vectors and other parameters needed to extract the correct
 * subset of RRD samples for the requested shift/timespan combination.
 * Called from get_prepared_data() while assembling a report's raw RRD
 * data extraction plan.
 *
 * @param int  $startday       The report's starting weekday name.
 * @param int  $endday         The report's ending weekday name.
 * @param int  $f_sp           The first data point's start time.
 * @param int  $l_sp           The last data point's start time.
 * @param int  $e_hour         The report's end hour.
 * @param int  $shift_duration The report's shift duration in
 *                             seconds.
 * @param int  $rrd_sp         The RRD's actual first data point
 *                             time.
 * @param int  $rrd_ep         The RRD's actual last data point
 *                             time.
 * @param int  $rrd_step       The RRD's step size in seconds.
 * @param int  $rrd_ds_cnt     The number of data sources in the
 *                             RRD.
 * @param bool $dst_support    Whether DST-aware time handling is
 *                             enabled.
 *
 * @return array|false The computed request-type/adaptation parameters used to
 *                     extract the requested data subset from the RRD.
 */
function get_type_of_request(int $startday, int $endday, int $f_sp, int $l_sp, int $e_hour, int $shift_duration,
	int $rrd_sp, int $rrd_ep, int $rrd_step, int $rrd_ds_cnt, bool $dst_support): array|false {
	/**
	 * -----------------------------------------------------------------------------------------------------------
	 * Calculate all included weekdays
	 * For a great report duration it's more efficient to use time vectors instead of 'get weekday function'
	 *
	 * Variables:
	 *    $wdays        => includes all ids of weekdays which are include
	 *    $dis          => means the distance vector for all included days
	 *    $off          => means the offset vector for all not included days
	 *    $rrd_ad_data  => Return value of this function. An array that includes all important
	 *                     information to grep the adapted data out of the rrd_data array.
	 * -----------------------------------------------------------------------------------------------------------
	 */

	$startday = (int) $startday;
	$endday   = (int) $endday;

	$wdays = [];
	$dis   = 0;
	$off   = 7;

	// ----- Calculate all included weekdays -----
	switch ($startday) {
		case $startday == $endday:         // e.g. 'Monday till Monday => includes only Monday!'
			$wdays[] = ($startday == 7) ? 0 : $startday;
			$dis     = 0;
			$off     = 7;

			break;
		case $startday < $endday:         // e.g. 'Monday till Friday => includes Mo, Tu, Wed, Thu and Fr
			$dis  = $endday - $startday;
			$off  = 7 - $dis;

			for ($startday; $startday <= $endday; $startday++) {
				$wdays[] = $startday;
			}

			if ($endday == 7) {
				$wdays[] = 0;
			}

			break;
		case $startday > $endday:          // e.g. 'Friday till Monday => includes Fr, Sat, Sun, Mo'
			$dis = 7 - $startday + $endday;
			$off = 7 - $dis;

			for ($startday; $startday <= 7; $startday++) {
				$wdays[] = ($startday == 7) ? 0 : $startday;
			}

			for ($offset = 1; $offset <= $endday; $offset++) {
				$wdays[] = $offset;
			}

			break;
	}

	if ($endday == 7) {
		$endday = 0;
	}

	// boost the calculation if all weekdays are required and step or shift are covering the whole day
	if (($dis == 6 && $off == 1 && $shift_duration == 86400) || ($dis == 6 && $off == 1 && $rrd_step == 86400)) {
		$rrd_ad_data['index'][0] = abs(($rrd_ep - ($rrd_sp - $rrd_step)) / $rrd_step);

		return $rrd_ad_data;
	}

	// The number of rrd_steps enclosing a shift of the usual length
	$rrd_ad_data['steps'] = abs(ceil($shift_duration / $rrd_step));

	/*
	 * Each shift is built from its calendar day, so the days left out and a
	 * daylight saving change both keep the configured local start and end
	 * times.  Adding multiples of 86400 instead shifts every later day by the
	 * hour of a change outside the shift, and drops the last day in spring.
	 * Without DST support a day is 86400 seconds.
	 */
	$first = getdate($f_sp);

	for ($day = 0;; $day++) {
		if ($dst_support) {
			$day_sp = mktime($first['hours'], $first['minutes'], $first['seconds'], $first['mon'], $first['mday'] + $day, $first['year']);
			$day_ep = mktime($first['hours'], $first['minutes'], $first['seconds'] + $shift_duration, $first['mon'], $first['mday'] + $day, $first['year']);
		} else {
			$day_sp = $f_sp + $day * 86400;
			$day_ep = $day_sp + $shift_duration;
		}

		if ($day_sp > $l_sp) {
			break;
		}

		if (!in_array((int) date('w', $day_sp), $wdays, true)) {
			continue;
		}

		$index = (int) floor(($day_sp - $rrd_sp) / $rrd_step + 1);
		$steps = $rrd_ad_data['steps'];

		// a daylight saving change during the shift lengthens or shortens it
		if ($day_ep - $day_sp != $shift_duration) {
			$steps = floor(($day_ep - $rrd_sp) / $rrd_step + 1) - $index;
		}

		// ...check if the number of steps is to high (Option: "Down to present day")
		if ($rrd_ep < $day_sp + $steps * $rrd_step) {
			$steps = floor(($rrd_ep - $rrd_sp) / $rrd_step + 1) - $index;
		}

		$rrd_ad_data['index'][$index] = $steps;
	}

	// Check whether a valid startpoint has been found
	if (!isset($rrd_ad_data['index'])) {
		$status = false;

		return $status;
	}

	// ----- Finish -----
	return $rrd_ad_data;
}

/**
 * Extracts and normalizes the actual subset of raw RRD sample values a
 * report needs (per computed shift/step indexes from
 * get_type_of_request()), applying start/end counter-correction
 * factors for 'Counter' type data sources so partial-interval samples
 * aren't misrepresented. Called from runtime() while assembling a
 * report's calculation input data.
 *
 * @param array $rrd_data          Reference, the raw RRD sample values
 *                                 (by absolute index).
 * @param array $rrd_ad_data       Reference, the index/step adaptation
 *                                 plan produced by get_type_of_request().
 * @param int   $rrd_ds_cnt        The number of data sources in the
 *                                 RRD.
 * @param int   $ds_type           The data source type (2 = Counter,
 *                                 requiring correction factors).
 * @param float $corr_factor_start The correction factor to apply to the
 *                                 first sample of a Counter series.
 * @param float $corr_factor_end   The correction factor to apply to the
 *                                 last sample of a Counter series.
 * @param array $ds_namv           Reference, the map of data source
 *                                 index => name, used to select which
 *                                 indexes to process.
 * @param mixed $rrd_nan           Reference, reserved for signaling/
 *                                 tracking NaN sample handling.
 *
 * @return array The extracted, corrected data values per data source
 *               index, ready for calculation.
 */
function get_prepared_data(array &$rrd_data, array &$rrd_ad_data, int $rrd_ds_cnt, int $ds_type, float $corr_factor_start, float $corr_factor_end, array &$ds_namv, &$rrd_nan): array {
	$data  = [];
	$multi = [];

	for ($i = 0; $i < $rrd_ds_cnt; $i++) {
		if (!array_key_exists($i, $ds_namv)) {
			continue;
		}

		// Create the indexes and read the values of all startpoints
		foreach ($rrd_ad_data['index'] as $key => $steps) {
			$index = $key * $rrd_ds_cnt + $i;

			// Correct the value automatically if it's needfully (Type 'Counter' only)
			$data[$i][$index]  = $rrd_data[$index];
			$multi[$i][$index] = ($ds_type == 2 && !is_nan($rrd_data[$index])) ? $corr_factor_start : 1;

			// If value stands for one day it has to be the last one, too
			$number	 = $index;

			// Create the indizes of steps which defines the following shift
			for ($k = 1; $k < $steps; $k++) {
				$number = $index + $k * $rrd_ds_cnt;

				if (isset($rrd_data[$number])) {
					$data[$i][$number]  = $rrd_data[$number];
					$multi[$i][$number] = 1;
				}
			}

			// Correct the latest shift value if needfully (Type 'Counter' only)
			if ($ds_type == 2 && !is_nan($rrd_data[$index])) {
				// are measured values for start and end the same one?
				$x                   = ($index == $number) ? $corr_factor_start + $corr_factor_end - 1 : $corr_factor_end;
				$multi[$i][$number]	 = $x;
			} else {
				$multi[$i][$number] = 1;
			}
		}

		// Remove all NAN's
		foreach ($data[$i] as $key => $value) {
			if (is_nan($value) || is_null($value)) {
				unset($data[$i][$key]);
				unset($multi[$i][$key]);
				$rrd_nan++;
			}
		}
	}

	// add $multi to return data
	// $data['x'] = $multi;
	return $data;
}

/**
 * Normalizes a raw RRD text-fetch value string (comma decimal separator
 * tolerant) into a float, or the plugin's NaN sentinel if not numeric.
 * Called via array_walk() from transform() to normalize every raw RRD
 * sample value.
 *
 * @param mixed $value Reference, the raw value to normalize in place.
 *
 * @return void
 */
function strtoNaN(&$value): void {
	$value = str_replace(',', '.', (string) $value);
	$value = (is_numeric($value)) ? (float) $value : REPORTIT_NAN;
}

/**
 * Parses the raw text output of an rrdtool 'fetch' command into a
 * structured array (data source names/count, start/end/step, and the
 * flattened numeric sample values with timestamps stripped and NaN
 * normalization applied), inferring the step size from the template's
 * RRA definitions when only a single timestamp was returned. Called
 * from runtime() after fetching a data source's raw RRD data.
 *
 * @param string $data     Reference, the raw rrdtool fetch text output;
 *                         replaced with intermediate working state
 *                         during parsing.
 * @param array  $rrd_data Reference, populated with the parsed result
 *                         (ds_namv, ds_cnt, start, end, step, data).
 * @param array  $template Reference, the report's template info,
 *                         providing RRA/step definitions used to infer
 *                         the step size when needed.
 *
 * @return bool|void False if the fetched data is empty/malformed,
 *                   otherwise no explicit return (result is populated
 *                   into $rrd_data by reference).
 */
function transform(string $data, array &$rrd_data, array &$template) {
	// Transform into the 'normal' form:
	// rrdtool ends its lines with "\n" whatever PHP_EOL is on the server
	$lines    = preg_split('/\R/', $data, 2);
	$ds_names = str_replace('timestamp', '', $lines[0]);
	debug($ds_names, 'Data sources');

	$data = $lines[1] ?? '';

	preg_match_all('/\S+/', $ds_names, $rrd_data);
	debug($rrd_data, 'Preg_match_all');

	$rrd_data['ds_namv'] = array_shift($rrd_data);
	$rrd_data['ds_cnt']  = count($rrd_data['ds_namv']);
	debug($rrd_data, 'Preg_match_all - Result');

	preg_match_all('/\S+/', $data, $data);
	$zahl              = count($data[0]);
	$last_timestamp    = $zahl - $rrd_data['ds_cnt'] - 1;

	// catch a cases with a missing data source
	if (!cacti_sizeof($data[0])) {
		return false;
	}

	// cacti_log('Data Size:' . cacti_sizeof($data[0]) . ', RRD Size:' . cacti_sizeof($rrd_data));

	$rrd_data['start'] = (int) substr($data[0][0], 0, -1);
	$rrd_data['end']   = (int) substr($data[0][$last_timestamp], 0, -1);

	// The step is needed, so if we've only one timespan then do this:
	if ($rrd_data['start'] == $rrd_data['end']) {
		$diff = time() - $rrd_data['start'];

		$i = 0;

		$array = [];

		foreach ($template['RRA'] as $key => $array) {
			if ($diff > $array['timespan']) {
				$i++;
			}
		}

		if ($diff > ($array['timespan'] ?? 0)) {
			$i--;
		}

		$step = $template['RRA'][$i]['steps'] * $template['step'];
	}

	$b = intval($rrd_data['ds_cnt']);
	$a = 0;

	$step_value = 0;

	if (isset($step)) {
		$step_value = $step;
	} else {
		$step_value = $data[0][$b + 1];
	}

	if (!is_numeric($step_value)) {
		$step_value = intval($step_value);
	}

	$rrd_data['step']   = $step_value - $rrd_data['start'];
	$rrd_data['start'] -= $rrd_data['step'];

	// Delete all timestamps
	while ($a < $zahl) {
		unset($data[0][$a]);
		$a += $b + 1;
	}

	$a -= $b + 1;

	$rrd_data['data'] = array_values($data[0]);
	array_walk($rrd_data['data'], 'strtoNaN');
}

/**
 * Determines whether the server's configured timezone observes
 * Daylight Saving Time (i.e. is not UTC/GMT/UCT), used to decide
 * whether DST-aware timespan calculations are needed. Called from
 * report timespan calculation code.
 *
 * @return bool True if the timezone may observe DST, false for
 *              UTC/GMT/UCT.
 */
function check_DST_support(): bool {
	$tmz    = date('T');
	$return = ($tmz == 'UTC' || $tmz == 'GMT' || $tmz == 'UCT') ? false : true;

	return $return;
}

/**
 * Validates an RRA header/definition array. Not yet implemented
 * (no-op placeholder). Reserved for future RRA-consistency validation
 * during report execution.
 *
 * @param array $rra_data Reference, the RRA header data to validate.
 *
 * @return void
 */
function check_rra_header(array &$rra_data): void {
}

/**
 * Builds a report's scheduled-delivery notification: generates its
 * export attachment (in the report's configured format) to a temp
 * file, composes the subject/body with placeholder substitution, and
 * dispatches it via Cacti's report logging/notification pipeline
 * (reports_log_and_notify()), cleaning up the temp attachment file
 * afterward. Called from runtime() when a report
 * run needs to send its results by email.
 *
 * @param int       $report_id  The plugin_reportit_reports id to email.
 * @param int       $queue_id   The queue id this notification belongs
 *                              to.
 * @param int|false $start_time The Unix timestamp the run started at,
 *                              for logging.
 * @param bool      $claimed    True when a retry already marked the
 *                              mail as being sent.
 *
 * @return string An empty string once the report is stored, or when none
 *                of its results may be sent, or 'Export Failed' if the
 *                report's data couldn't be retrieved.
 */
function reportit_prepare_store_report_results(int $report_id, int $queue_id = 0, $start_time = false, bool $claimed = false): string {
	$report = db_fetch_row_prepared('SELECT *
		FROM plugin_reportit_reports
		WHERE id = ?',
		[$report_id]);

	if (!is_array($report)) {
		$report = [];
	}

	// claimed before the mail is prepared, so a save while it is prepared or sent cancels the retry
	if ($queue_id > 0 && !$claimed) {
		reportit_mark_sending($report_id, (int) ($report['retry_count'] ?? 0));
	}

	$attachments = [];
	$data        = get_prepared_report_data($report_id, 'export');
	$search      = ['|title|', '|period|'];
	$replace     = [$report['name'], $report['start_date'] . '-' . $report['end_date']];

	$subject     = ($report['email_subject'] != '') ? $report['email_subject'] : 'Scheduled report - |title| - |period|';
	$subject     = str_replace($search, $replace, $subject);
	$filename    = '';

	// very simple Email body for now.
	$body        = ($report['email_body'] != '') ? $report['email_body'] : 'This is a scheduled report generated from Cacti.';
	$format      = ($report['email_format'] != '') ? $report['email_format'] : 'CSV';
	$body_html   = $body;

	// load list of recipients
	$file_type   = ($format != 'SML') ? strtolower($format) : 'xml';
	$mime_type   = ($format != 'SML') ? 'application/' . strtolower($format) : 'application/vnd-ms-excel';

	if ($data == '') {
		cacti_log(sprintf('WARNING: Unable to retrieve ReportIt Report Data for Report:%s', $report['name']), false, 'REPORTIT');

		if ($queue_id > 0) {
			reportit_unmark_sending($report_id);
		}

		return 'Export Failed';
	}

	// the permissions of the owner may have changed since the results were stored
	if ($data['report_results'] === []) {
		if (!reportit_owner_was_deleted($report_id, (int) ($report['user_id'] ?? 0))) {
			cacti_log("NOTE: ReportIt Report $report_id was not sent, because it has no results that its owner may view. No retry is planned.", false, 'REPORTIT');
		}

		reportit_clear_retry($report_id);

		return '';
	}

	if ($format != 'None') {
		// define additional attachment settings
		$filebase = read_config_option('reportit_exp_filename');

		if (empty($filebase)) {
			$filebase = 'report_<report_id>';
		}

		$dirbase = dirname($filebase);

		if (empty($dirbase) || $dirbase == '.') {
			$dirbase = sys_get_temp_dir();
		}

		$filebase         = $dirbase . '/' . $filebase . ".$file_type";
		$filename         = str_replace('<report_id>', (string) $report_id, $filebase);
		$export_function  = 'export_to_' . $format;

		print "Attachment: $filename\n";

		// load export data and define the attachment file
		if (function_exists($export_function)) {
			$export_data = $export_function($data);

			$attachments[] = [
				'attachment' => $filename,
				'mime_type'  => $mime_type,
				'inline'     => 'attachment',
			];

			file_put_contents($filename, $export_data);
		} else {
			cacti_log("WARNING: Missing function '$export_function'", true, 'REPORTIT');
		}
	}

	$v = CACTI_VERSION;

	$headers['User-Agent'] = 'Cacti-ReportIt-Report-v' . $v;

	$body_text = $body;

	$sent = reportit_reports_log_and_notify($queue_id, (int) $start_time, 'html', 'reportit', $report_id, $subject, $data, $body, $body_html, $body_text, $attachments, $headers);

	if ($filename != '') {
		unlink($filename);
	}

	// null means the report was not queued, or Cacti does not say whether its mail was sent
	if ($sent === true) {
		reportit_clear_retry($report_id);
	} elseif ($sent === false) {
		reportit_plan_retry($report);
	} elseif ($queue_id > 0) {
		reportit_unmark_sending($report_id);
	}

	return '';
}

/**
 * Marks the mail of a queued report as being sent, only while the report is
 * in the retry state it was read in and nothing else is sending it. Saving
 * the report, its email settings or recipients clears the mark, so a mail
 * refused after such a change plans no retry with the settings it was
 * queued with.
 *
 * @param int $report_id   The plugin_reportit_reports id.
 * @param int $retry_count The retry count the report was read with.
 *
 * @return bool True when the mark was taken.
 */
function reportit_mark_sending(int $report_id, int $retry_count): bool {
	db_execute_prepared('UPDATE plugin_reportit_reports
		SET retry_time = ?
		WHERE id = ?
		AND retry_count = ?
		AND retry_time <> ?',
		[REPORTIT_RETRY_SENDING, $report_id, $retry_count, REPORTIT_RETRY_SENDING]);

	return db_affected_rows() == 1;
}

/**
 * Drops the sending mark of a report whose mail result is not known.
 *
 * @param int $report_id The plugin_reportit_reports id.
 *
 * @return void
 */
function reportit_unmark_sending(int $report_id): void {
	db_execute_prepared('UPDATE plugin_reportit_reports
		SET retry_time = 0
		WHERE id = ?
		AND retry_time = ?',
		[$report_id, REPORTIT_RETRY_SENDING]);
}

/**
 * The generation of a report's stored results: when the run that
 * calculated them started. Every calculation moves it on, a retry does not.
 *
 * @param array $report The plugin_reportit_reports row.
 *
 * @return int The start of the last calculation, 0 when there was none.
 */
function reportit_run_generation(array $report): int {
	$started = strtotime((string) ($report['last_started'] ?? ''));

	return $started !== false && $started > 0 ? $started : 0;
}

/**
 * Sends the stored results of a report again for its planned retry, under
 * the report's process lock, so a calculation cannot replace the results
 * while they are sent.
 *
 * A retry whose state was cleared since it was queued, by a save, an enable
 * or a manual run, or whose results a newer run replaced, is dropped. A retry
 * that finds the report running is due again in the next poller cycle.
 *
 * @param int $report_id  The plugin_reportit_reports id.
 * @param int $queue_id   The queue id of the retry.
 * @param int $start_time When the retry started.
 * @param int $generation The generation of the results the retry was
 *                        queued for, see reportit_run_generation().
 *
 * @return bool True when the results were sent again.
 */
function reportit_send_retry(int $report_id, int $queue_id, int $start_time, int $generation): bool {
	if (!register_process_start('reportit', 'report', $report_id, 1800)) {
		// only the queued generation, and only while nothing is sending it
		db_execute_prepared('UPDATE plugin_reportit_reports
			SET retry_time = ?
			WHERE id = ?
			AND retry_count > 0
			AND retry_time = 0
			AND last_started = ?',
			[time(), $report_id, date('Y-m-d H:i:s', $generation)]);

		cacti_log("NOTE: ReportIt Report $report_id is running, so its retry is due again in the next poller cycle", false, 'REPORTIT');

		return false;
	}

	$report = db_fetch_row_prepared('SELECT retry_count, last_started
		FROM plugin_reportit_reports
		WHERE id = ?',
		[$report_id]);

	$retries = is_array($report) ? (int) ($report['retry_count'] ?? 0) : 0;

	// the claim fails when a save changed the retry after it was read
	$valid = $retries > 0 && reportit_run_generation($report) === $generation && reportit_mark_sending($report_id, $retries);

	if ($valid) {
		reportit_prepare_store_report_results($report_id, $queue_id, $start_time, true);
	} else {
		cacti_log("NOTE: ReportIt Report $report_id was saved, enabled or run since its retry was queued, so the retry was dropped", false, 'REPORTIT', POLLER_VERBOSITY_MEDIUM);
	}

	unregister_process('reportit', 'report', $report_id);

	return $valid;
}

/**
 * Plans when to send a scheduled report again after its mail failed. It is
 * tried three more times, after 5, 15 and 45 minutes. After that, or when its
 * next scheduled run comes first, it waits for that run.
 *
 * @param array    $report The plugin_reportit_reports row, as it was before
 *                         the failed attempt.
 * @param int|null $now    The time of the failed attempt; null for now.
 *
 * @return void
 */
function reportit_plan_retry(array $report, ?int $now = null): void {
	$now ??= time();

	$delays  = [300, 900, 2700];
	$retries = (int) ($report['retry_count'] ?? 0);
	$next    = strtotime((string) ($report['next_start'] ?? ''));
	$next    = ($next !== false && $next > $now) ? $next : false;
	$retry   = isset($delays[$retries]) ? $now + $delays[$retries] : false;

	if ($retry !== false && ($next === false || $retry < $next)) {
		// only while the mail is still marked as being sent; a save in the meantime cancelled the retry
		db_execute_prepared('UPDATE plugin_reportit_reports
			SET retry_count = ?, retry_time = ?
			WHERE id = ?
			AND retry_time = ?',
			[$retries + 1, $retry, $report['id'], REPORTIT_RETRY_SENDING]);

		if (db_affected_rows() != 1) {
			cacti_log(sprintf("NOTE: ReportIt Report '%s' was not sent, and was changed while it was sent, so no retry is planned.", $report['name']), false, 'REPORTIT');

			return;
		}

		cacti_log(sprintf("NOTE: ReportIt Report '%s' was not sent. Retry %d of %d is due at %s.", $report['name'], $retries + 1, cacti_sizeof($delays), date('Y-m-d H:i:s', $retry)), false, 'REPORTIT');
	} else {
		reportit_clear_retry((int) $report['id']);

		cacti_log(sprintf("WARNING: ReportIt Report '%s' was not sent. Attempts: %d. %s", $report['name'], $retries + 1,
			$next === false ? 'It has no next scheduled run.' : 'Its next run is due at ' . date('Y-m-d H:i:s', $next) . '.'), false, 'REPORTIT');
	}
}

/**
 * Forgets the planned retry of a report, so its next failed mail starts over.
 *
 * @param int $report_id The plugin_reportit_reports id.
 *
 * @return void
 */
function reportit_clear_retry(int $report_id): void {
	db_execute_prepared('UPDATE plugin_reportit_reports
		SET retry_count = 0, retry_time = 0
		WHERE id = ?',
		[$report_id]);
}

/**
 * Whether a report has a planned retry that is due.
 *
 * @param array $report The plugin_reportit_reports row.
 * @param int   $now    The current time.
 *
 * @return bool True when the retry is due.
 */
function reportit_retry_is_due(array $report, int $now): bool {
	$retry_time = (int) ($report['retry_time'] ?? 0);

	return $retry_time > REPORTIT_RETRY_SENDING && $retry_time <= $now;
}
