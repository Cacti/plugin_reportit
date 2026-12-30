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

/**
 * Resolves a report's owning user for display, formatted as
 * 'Full Name (username)'. Called throughout this plugin's UI wherever
 * a report's owner needs to be shown.
 *
 * @param int $report_id The plugin_reportit_reports id to look up the
 *                       owner for.
 *
 * @return string The owner's 'Full Name (username)', or a localized
 *                'Unknown Owner' string if the report/user is not
 *                found.
 */
function owner(int $report_id): string {
	$tmp = db_fetch_row_prepared('SELECT b.username, b.full_name
		FROM plugin_reportit_reports as a
		INNER JOIN user_auth as b
		ON b.id = a.user_id
		WHERE a.id = ?' ,
		[$report_id]);

	if (is_array($tmp) && cacti_sizeof($tmp)) {
		return $tmp['full_name'] . ' (' . $tmp['username'] . ')';
	} else {
		return __('Unknown Owner', 'reportit');
	}
}

/**
 * Gathers a report's full display/export data
 * package: its configuration/owner/template, measurand definitions,
 * variable values, data-source aliases, and (for view/export/graidle
 * modes) its stored per-run results rows. Called from show_report(),
 * export(), and reportit_prepare_store_report_results() to obtain a
 * report's rendering/export data.
 *
 * @param int    $report_id The report id to gather data for.
 * @param string $type      The data-package mode: 'view', 'export',
 *                          'graidle' (raw SQL passthrough), or 'graph'
 *                          (short-circuit, results omitted).
 * @param string $sql_where Additional SQL WHERE clause (for
 *                          view/export) or the full query (for
 *                          'graidle') to apply to the results query.
 *
 * @return array|false The assembled data package (report_data,
 *                     report_results, report_measurands,
 *                     report_variables, report_ds_alias), or false if
 *                     the report doesn't exist.
 */
function get_prepared_report_data(int $report_id, string $type, string $sql_where = ''): array|false {
	$report_measurands = [];
	$report_variables  = [];

	// load report configuration + template description
	$report_data = db_fetch_row_prepared('SELECT a.*, b.description AS template_name
		FROM plugin_reportit_reports AS a
		INNER JOIN plugin_reportit_templates AS b
		ON a.template_id = b.id
		WHERE a.id = ?',
		[$report_id]);

	if (!is_array($report_data) || !cacti_sizeof($report_data)) {
		return false;
	}

	// get the owner of this report
	$report_data['owner'] = owner($report_id);

	// load measurand configurations
	$tmps = db_fetch_assoc_prepared('SELECT *
		FROM plugin_reportit_measurands
		WHERE template_id = ?',
		[$report_data['template_id']]);

	foreach ($tmps as $tmp) {
		$report_measurands[$tmp['id']] = $tmp;
	}

	// load configurations of variables
	$report_variables = db_fetch_assoc_prepared('SELECT a.id, a.name,
		a.description, b.value, a.min_value, a.max_value
		FROM plugin_reportit_variables AS a
		INNER JOIN plugin_reportit_rvars AS b
		ON a.id = b.variable_id
		AND b.report_id = ?
		WHERE a.template_id = ?',
		[$report_id, $report_data['template_id']]);

	// load data source alias
	$report_ds_alias = db_custom_fetch_assoc('SELECT data_source_name, data_source_alias
		FROM plugin_reportit_data_source_items
		WHERE template_id = ' . $report_data['template_id'], 'data_source_name', false, false);

	$sql = '';

	switch ($type) {
		case 'view':
		case 'export':
			$sql = "SELECT c.name_cache, b.*, a.*
				FROM " . reportit_results_source($report_id) . "
				$sql_where";

			break;
		case 'graidle':
			$sql = $sql_where;

			break;
		case 'graph':
			return [
				'report_data'       => $report_data,
				'report_measurands' => $report_measurands
			];
	}

	$report_results = db_fetch_assoc($sql);

	// build data package for return
	$data = [
		'report_data'       => $report_data,
		'report_results'    => $report_results,
		'report_measurands' => $report_measurands,
		'report_variables'  => $report_variables,
		'report_ds_alias'   => $report_ds_alias
	];

	return $data;
}

/**
 * db_custom_fetch_assoc()
 *
 * @param  string       $sql   contains the SQL call
 * @param  string|false $index contains the name of the column which should be used as index
 *                             if false (default) the index will numerical beginning from zero.
 * @param  bool         $multi save the columns multidimensional. if false then you will get only one result per index
 * @param  bool         $assoc if true (default) then save the $values associated ($key => $value) into the index array
 *                             requires that $multi is true.
 * @return array|false  returns an array or false if the SQL command failed
 */
function db_custom_fetch_assoc(string $sql, $index = false, bool $multi = true, bool $assoc = true): array|false {
	$raw_data = [];
	$srt_data = [];

	$raw_data = db_fetch_assoc($sql);

	if (cacti_sizeof($raw_data)) {
		foreach ($raw_data as $row_key => $row) {
			if ($index !== false && !array_key_exists($index, $row)) {
				return false;
			}

			$index_key = ($index === false) ? $row_key : $row[$index];

			foreach ($row as $key => $value) {
				if ($key != $index) {
					if ($multi) {
						if ($assoc) {
							$srt_data[$index_key][$key] = $value;
						} else {
							$srt_data[$index_key][] = $value;
						}
					} else {
						$srt_data[$index_key] = $value;
					}
				}
			}
		}

		return $srt_data;
	} else {
		return false;
	}
}

/**
 * db_custom_fetch_flat()
 * returns an numerical array with only one dimension. Every row will be saved column for column.
 * @param  string      $sql contains the SQL call
 * @return array|false
 */
function db_custom_fetch_flat_array(string $sql): array|false {
	$raw_data = [];
	$srt_data = [];

	$raw_data = db_fetch_assoc($sql);

	if (cacti_sizeof($raw_data) > 0) {
		foreach ($raw_data as $row) {
			foreach ($row as $value) {
				$srt_data[] = $value;
			}
		}

		return $srt_data;
	} else {
		return false;
	}
}

/**
 * db_custom_fetch_string()
 * returns an string. Every row will be saved column for column and separated by a given delimiter.
 * @param  string       $sql       contains the SQL call
 * @param  string       $delimiter character for separating the columns. Default is ","
 * @return string|false
 */
function db_custom_fetch_flat_string(string $sql, string $delimiter = ','): string|false {
	$raw_data = [];
	$srt_data = '';

	$raw_data = db_fetch_assoc($sql);

	if (cacti_sizeof($raw_data)) {
		foreach ($raw_data as $row) {
			foreach ($row as $value) {
				$srt_data .= $value . $delimiter;
			}
		}

		return substr($srt_data, 0, -strlen($delimiter));
	} else {
		return false;
	}
}

/**
 * Returns the data source rows of a data template that a report template
 * does not use. Every value is bound, so the ids of the selected data sources
 * never become part of the SQL text.
 *
 * @param  int   $data_template_id The Cacti data template id.
 * @param  array $used_ids         The ids of the selected data_template_rrd rows.
 * @return array The unused rows, each with the keys 'id' and 'data_source_name'.
 */
function reportit_get_unused_data_sources(int $data_template_id, array $used_ids): array {
	$sql    = 'SELECT id, data_source_name
		FROM data_template_rrd
		WHERE local_data_id = 0
		AND data_template_id = ?';
	$params = [$data_template_id];

	if (cacti_sizeof($used_ids)) {
		$sql .= ' AND id NOT IN (' . implode(',', array_fill(0, cacti_sizeof($used_ids), '?')) . ')';

		foreach ($used_ids as $used_id) {
			$params[] = $used_id;
		}
	}

	$rows = db_fetch_assoc_prepared($sql, $params);

	return is_array($rows) ? $rows : [];
}

/**
 * Returns the abbreviations of the measurands of a report template whose
 * calculation formula mentions one of the given data source names. The names
 * are joined into one regular expression exactly as the formula check did
 * before, but are bound instead of being placed in the SQL text.
 *
 * @param  int   $template_id The report template id.
 * @param  array $names       The data source names to look for.
 * @return array The abbreviations of the affected measurands.
 */
function reportit_get_measurands_using_data_sources(int $template_id, array $names): array {
	$rows = db_fetch_assoc_prepared('SELECT `abbreviation`
		FROM plugin_reportit_measurands
		WHERE `template_id` = ?
		AND `calc_formula` REGEXP ?',
		[$template_id, '(' . implode('|', $names) . ')']);

	return is_array($rows) ? array_column($rows, 'abbreviation') : [];
}

/**
 * Resolves a named preset timespan (e.g. 'Today', 'Last 7 Days', 'Last
 * Week (Sun - Sat)') plus a presentation mode into concrete start/end
 * dates relative to the current date, optionally computed in GMT.
 * Called from report scheduling/display code to translate a report's
 * configured preset timespan into actual dates.
 *
 * @param string $preset_timespan The named preset timespan to resolve.
 * @param mixed  $present         The presentation mode affecting how
 *                                the resolved range is further
 *                                adjusted/displayed.
 * @param bool   $enable_tmz      Whether to compute dates in GMT rather
 *                                than local server time.
 *
 * @return array The resolved timespan (start/end date components and
 *               related values).
 */
function rp_get_timespan(string $preset_timespan, $present, bool $enable_tmz = false): array {
	// Set preconditions
	$today          = ($enable_tmz) ? gmdate('Y-m-d') : date('Y-m-d');
	[$ys, $ms, $ds] = array_map('intval', explode('-', $today));
	[$ye, $me, $de] = array_map('intval', explode('-', $today));

	// Set report start date
	switch ($preset_timespan) {
		case 'Today':
			break;
		case 'Last 1 Day':
			$ds -= 1;
			$de -= 1;

			break;
		case 'Last 2 Days':
			$ds -= 2;
			$de -= 1;

			break;
		case 'Last 3 Days':
			$ds -= 3;
			$de -= 1;

			break;
		case 'Last 4 Days':
			$ds -= 4;
			$de -= 1;

			break;
		case 'Last 5 Days':
			$ds -= 5;
			$de -= 1;

			break;
		case 'Last 6 Days':
			$ds -= 6;
			$de -= 1;

			break;
		case 'Last 7 Days':
			$ds -= 7;
			$de -= 1;

			break;
		case 'Last Week (Sun - Sat)':
			$ds -= ($enable_tmz) ? 7 + (int) gmdate('w') : 7 + (int) date('w');
			$de = $ds + 6;

			break;
		case 'Last Week (Mon - Sun)':
			$ds -= ($enable_tmz) ? 6 + (int) gmdate('w') : 6 + (int) date('w');
			$de = $ds + 6;

			break;
		case 'Last 14 Days':
			$ds -= 14;
			$de -= 1;

			break;
		case 'Last 21 Days':
			$ds -= 21;
			$de -= 1;

			break;
		case 'Last 28 Days':
			$ds -= 28;
			$de -= 1;

			break;
		case 'Current Month':
			$de = ($ds == 1) ? $ds : $de - 1;
			$ds = 1;

			break;
		case 'Last Month':
			$ms -= 1;
			$ds = 1;
			$de = 0;

			break;
		case 'Last 2 Months':
			$ms -= 2;
			$ds = 1;
			$de = 0;

			break;
		case 'Last 3 Months':
			$ms -= 3;
			$ds = 1;
			$de = 0;

			break;
		case 'Last 4 Months':
			$ms -= 4;
			$ds = 1;
			$de = 0;

			break;
		case 'Last 5 Months':
			$ms -= 5;
			$ds = 1;
			$de = 0;

			break;
		case 'Last 6 Months':
			$ms -= 6;
			$ds = 1;
			$de = 0;

			break;
		case 'Current Year':
			$de = ($ds == 1 && $ms == 1) ? $ds : $de - 1;
			$ms = 1;
			$ds = 1;

			break;
		case 'Last Year':
			$ms = 1;
			$ds = 1;
			$ys -= 1;
			$me = 1;
			$de = 0;

			break;
		case 'Last 2 Years':
			$ms = 1;
			$ds = 1;
			$ys -= 2;
			$me = 1;
			$de = 0;

			break;
		default:
			break;
	}

	$dates = [];

	$dates['start_date'] = ($enable_tmz) ? gmdate('Y-m-d', (int) gmmktime(0,0,0, $ms, $ds, $ys)) : date('Y-m-d', (int) mktime(0,0,0, $ms, $ds, $ys));

	if ($present) {
		$dates['end_date'] = $today;
	} else {
		$dates['end_date'] = ($enable_tmz) ? gmdate('Y-m-d', (int) gmmktime(0,0,0, $me, $de, $ye)) : date('Y-m-d', (int) mktime(0,0,0, $me, $de, $ye));
	}

	return $dates;
}

/**
 * Formats a numeric value with an appropriate metric/binary/IEC unit
 * prefix (K/M/G/T/P/E/Z/Y) scaled to keep the displayed magnitude
 * reasonable, rounded to the requested precision. Called when
 * rendering measurand values in report table/graph views.
 *
 * @param mixed  $value          The value to format. Anything that is not a
 *                               number, such as an empty result, is shown
 *                               as 'NA'.
 * @param string $prefixes       Which prefix table to use ('decimal',
 *                               'binary', or 'IEC').
 * @param mixed  $data_type      The measurand's data type, affecting
 *                               formatting behavior.
 * @param int    $data_precision The number of decimal places to round
 *                               the displayed value to.
 *
 * @return int|float|string The formatted value with its unit prefix suffix.
 *
 * @global float $threshold Cached scaling threshold, initialized once
 *                         and reused across calls.
 * @global array $binary    Cached binary (1024-based) prefix magnitude
 *                         table, initialized once and reused across
 *                         calls.
 * @global array $decimal   Cached decimal (1000-based) prefix magnitude
 *                         table, initialized once and reused across
 *                         calls.
 * @global array $IEC       Cached IEC prefix label table, initialized
 *                         once and reused across calls.
 */
function get_unit($value, string $prefixes, $data_type, int $data_precision): int|float|string {
	global $threshold, $binary, $decimal, $IEC;

	if (!is_numeric($value)) {
		return 'NA';
	}

	$value = (float) $value;

	if ($value == 0) {
		return 0;
	}

	if (!$threshold) {
		$threshold 	 = 0.5;

		$decimal = [
			'Y' => pow(1000,8),
			'Z' => pow(1000,7),
			'E' => pow(1000,6),
			'P' => pow(1000,5),
			'T' => pow(1000,4),
			'G' => pow(1000,3),
			'M' => pow(1000,2),
			'K' => 1000
		];

		$binary = [
			'Y' => pow(1024,8),
			'Z' => pow(1024,7),
			'E' => pow(1024,6),
			'P' => pow(1024,5),
			'T' => pow(1024,4),
			'G' => pow(1024,3),
			'M' => pow(1024,2),
			'K' => 1024
		];

		$IEC = read_config_option('reportit_use_IEC');
	}

	$type_specifiers = ['b', 'f', 'd', 'u', 'x', 'X', 'o', 'e'];

	$data_type = $type_specifiers[$data_type];

	// use precision for type FLOAT and SCIENTIFIC NOTIFICATION only
	if (is_numeric($data_precision) && in_array($data_type, ['f', 'e'], true)) {
		$data_precision = '.' . $data_precision;
	} else {
		$data_precision = '';
	}

	if ($prefixes == 0) {
		return sprintf('%' . $data_precision . $data_type, $value);
	}

	if ($prefixes == 1) {
		$k   = ($IEC) ? 'K' : 'k';
		$i   = ($IEC) ? 'i' : '';
		$pre = &$binary;
	} else {
		$k   = 'k';
		$i   = '';
		$pre = &$decimal;
	}

	$absolute = abs($value);

	switch($value) {
		case ($absolute >= $pre['Y']): // YOTTA
			$value /= $pre['Y'];

			return (sprintf('%' . $data_precision . $data_type, $value) . " Y$i");
		case ($absolute >= $pre['Y'] * $threshold):
			$value /= $pre['Y'];

			return (sprintf('%' . $data_precision . $data_type, $value) . " Y$i");
		case ($absolute >= $pre['Z']): // ZETTA
			$value /= $pre['Z'];

			return (sprintf('%' . $data_precision . $data_type, $value) . " Z$i");
		case ($absolute >= $pre['Z'] * $threshold):
			$value /= $pre['Z'];

			return (sprintf('%' . $data_precision . $data_type, $value) . " Z$i");
		case ($absolute >= $pre['E']): // EXA
			$value /= $pre['E'];

			return (sprintf('%' . $data_precision . $data_type, $value) . " E$i");
		case ($absolute >= $pre['E'] * $threshold):
			$value /= $pre['E'];

			return (sprintf('%' . $data_precision . $data_type, $value) . " E$i");
		case ($absolute >= $pre['P']): // PETA
			$value /= $pre['P'];

			return (sprintf('%' . $data_precision . $data_type, $value) . " P$i");
		case ($absolute >= $pre['P'] * $threshold):
			$value /= $pre['P'];

			return (sprintf('%' . $data_precision . $data_type, $value) . " P$i");
		case ($absolute >= $pre['T']): // TERA
			$value /= $pre['T'];

			return (sprintf('%' . $data_precision . $data_type, $value) . " T$i");
		case ($absolute >= $pre['T'] * $threshold):
			$value /= $pre['T'];

			return (sprintf('%' . $data_precision . $data_type, $value) . " T$i");
		case ($absolute >= $pre['G']): // GIGA
			$value /= $pre['G'];

			return (sprintf('%' . $data_precision . $data_type, $value) . " G$i");
		case ($absolute >= $pre['G'] * $threshold):
			$value /= $pre['G'];

			return (sprintf('%' . $data_precision . $data_type, $value) . " G$i");
		case ($absolute >= $pre['M']): // MEGA
			$value /= $pre['M'];

			return (sprintf('%' . $data_precision . $data_type, $value) . " M$i");
		case ($absolute >= $pre['M'] * $threshold):
			$value /= $pre['M'];

			return (sprintf('%' . $data_precision . $data_type, $value) . " M$i");
		case ($absolute >= $pre['K']): // KILO
			$value /= $pre['K'];

			return (sprintf('%' . $data_precision . $data_type, $value) . " $k$i");
		case ($absolute >= $pre['K'] * $threshold):
			$value /= $pre['K'];

			return (sprintf('%' . $data_precision . $data_type, $value) . " $k$i");
		default:
			return sprintf('%' . $data_precision . $data_type, $value);
	}
}

/**
 * Bulk-inserts a default value entry for a newly created template
 * variable into every existing report based on that template. Called
 * when a new variable is added to a template that already has reports,
 * so those reports gain a usable default for the new variable.
 *
 * @param int   $variable_id The newly created variable's id.
 * @param int   $template_id The template id the variable belongs to.
 * @param mixed $default     The variable's default value to seed each
 *                           report with.
 *
 * @return void
 */
function create_rvars_entries(int $variable_id, int $template_id, $default): void {
	$ids = db_fetch_assoc_prepared('SELECT id
		FROM plugin_reportit_reports
		WHERE template_id = ?',
		[$template_id]);

	if (cacti_sizeof($ids)) {
		$list = '';

		$params = [];

		foreach ($ids as $id) {
			$list .= '(?, ?, ?, ?),';

			$params[] = $template_id;
			$params[] = $id['id'];
			$params[] = $variable_id;
			$params[] = $default;
		}

		// Remove last comma
		$list = rtrim($list, ',');

		db_execute_prepared("INSERT INTO plugin_reportit_rvars
			(template_id, report_id, variable_id, value)
			VALUES $list",
			$params);
	}
}

/**
 * get_possible_rra_names()
 * returns an array with all possible names of the Round Robbin Archives for this report template
 * @param  int   $template_id contains the id of the current report template
 * @return array with all possible round robin archives
 */
function get_possible_rra_names(int $template_id): array {
	// Get all possible names of the RRAs for this type of template
	$names = [];
	$array = [];

	$names = db_fetch_assoc_prepared('SELECT b.data_source_name
		FROM plugin_reportit_data_source_items AS a
		LEFT JOIN data_template_rrd AS b
		ON a.id = b.id
		WHERE a.template_id = ?
		AND a.id != 0',
		[$template_id]);

	foreach ($names as $name) {
		$array[] = $name['data_source_name'];
	}

	return $array;
}

/**
 * get_interim_results()
 *
 * @param  int     $measurand_id contains the id of the current measurand
 * @param  int     $template_id  contains the id of the template the measurand belongs to
 * @param  boolean $ln           returns a line break after every interim result
 * @return array   with the syntax of possible interim results
 */
function get_interim_results(int $measurand_id, int $template_id, $ln = false): array {
	$array           = [];
	$names           = [];
	$interim_results = [];

	$names = get_possible_rra_names($template_id);
	$sql   = 'SELECT abbreviation, spanned
		FROM plugin_reportit_measurands
		WHERE template_id = ?';

	$params[] = $template_id;

	if ($measurand_id != 0) {
		$sql .= ' AND id < ?';
		$params[] = $measurand_id;
	}

	$array = db_fetch_assoc_prepared($sql, $params);

	if (cacti_sizeof($array)) {
		foreach ($array as $interim_result) {
			if ($interim_result['spanned'] == '') {
				foreach ($names as $name) {
					$interim_results[] = $interim_result['abbreviation'] . ':' . $name;
				}
			}

			if ($ln) {
				$interim_result['abbreviation'] .= '<br>';
			}
			$interim_results[] = $interim_result['abbreviation'];
		}
	}

	return $interim_results;
}

/**
 * Builds the list of variable name tokens usable in a template's
 * calculation formulas: the template's own defined variables, plus
 * built-in tokens like 'maxValue' when the underlying data template
 * declares a valid RRD maximum. Called from the measurand editor and
 * validate_calc_formula() to determine which variable tokens a formula
 * may legally reference.
 *
 * @param int $template_id The template id to resolve variable names
 *                         for.
 *
 * @return array The list of valid variable name tokens for the
 *               template.
 *
 * @global array $calc_var_names Reserved/declared for parity with other
 *                              functions in this file; not used
 *                              directly here.
 */
function get_possible_variables(int $template_id): array {
	global $calc_var_names;

	// Fetch all variables which has been defined for this template
	$names = [];
	$array = [];

	// Check whether maxValue is valid
	$maximum = db_fetch_cell_prepared('SELECT DISTINCT a.rrd_maximum
		FROM data_template_rrd as a
		INNER JOIN plugin_reportit_templates as b
		ON a.data_template_id = b.data_template_id
		AND b.id = ?
		WHERE a.local_data_id = 0',
		[$template_id]);

	if (!is_numeric($maximum) || $maximum == 0) {
		unset($calc_var_names[0]);
	}

	$names = db_fetch_assoc_prepared('SELECT abbreviation
		FROM plugin_reportit_variables
		WHERE template_id = ?',
		[$template_id]);

	foreach ($calc_var_names as $name) {
		$array[] = $name;
	}

	foreach ($names as $name) {
		$array[] = $name['abbreviation'];
	}

	return array_flip($array);
}

/**
 * get all available data query variables for given data template id
 * @param  int   $template_id - the data template id
 * @return array - array of data query cache variables
 */
function get_possible_data_query_variables(int $template_id): array {
	// any data query associated with this data template?
	$available_data_queries = db_fetch_assoc_prepared('SELECT DISTINCT dl.snmp_query_id
		FROM data_local AS dl
		INNER JOIN plugin_reportit_templates AS rt
		ON dl.data_template_id = rt.data_template_id
		WHERE rt.id = ?',
		[$template_id]);

	// in case there is no data query, have $names initialized
	$names = [];

	if (cacti_sizeof($available_data_queries)) {
		$data_query_list = 'snmp_query_id IN (';

		foreach ($available_data_queries as $data_queries) {
			$data_query_list .= $data_queries['snmp_query_id'] . ',';
		}

		$data_query_list = substr($data_query_list, 0, -1) . ')';

		// get all host_snmp_cache variables for those list of data queries
		$names = db_fetch_assoc("SELECT DISTINCT field_name
			FROM host_snmp_cache
			WHERE $data_query_list");
	}

	$array = [];

	if (cacti_sizeof($names)) {
		foreach ($names as $name) {
			$array[] = $name['field_name'];
		}
	}

	debug($array, 'Array of possible Data Query Variables');

	return $array;
}

/**
 * Checks whether a template is locked. Called from run_report()/
 * runtime() before running a report, to abort if its template is
 * locked.
 *
 * @param int $template_id The template id to check.
 *
 * @return int 1 if locked, otherwise 0.
 */
function get_template_status(int $template_id): int {
	// locked is a checkbox, 'on' or ''; releases before 1.0 stored '1'
	$status = (string) db_fetch_cell_prepared('SELECT locked
		FROM plugin_reportit_templates
		WHERE id = ?',
		[$template_id]);

	return ($status == 'on' || $status == '1') ? 1 : 0;
}

/**
 * Marks a report as currently running (or another state), recording
 * the state-change timestamp. Called from runtime() at the start of a
 * report run.
 *
 * @param int $report_id The report id to update.
 * @param int $status    The state code to set (default 1 = running).
 *
 * @return void
 */
function in_process(int $report_id, int $status = 1): void {
	$now = date('Y-m-d H:i:s');

	db_execute_prepared('UPDATE plugin_reportit_reports
		SET state = ?, last_state = ?
		WHERE id = ?',
		[$status, $now, $report_id]);
}

/**
 * Reads a report's current state code. Called wherever a report's
 * running/idle status needs to be checked (e.g. before auto-locking its
 * template).
 *
 * @param int $report_id The report id to check.
 *
 * @return int The report's current state code.
 */
function stat_process(int $report_id): int {
	$sql = 'SELECT state FROM plugin_reportit_reports WHERE id = ?';

	return (int) db_fetch_cell_prepared($sql, [$report_id]);
}

/**
 * Resolves Cacti's configured date display format/separator into a PHP
 * date() format string, optionally including a time component. Called
 * when rendering report dates/timestamps to match the user's configured
 * date display preferences.
 *
 * @param bool $no_time Whether to omit the time portion from the
 *                      returned format string.
 *
 * @return string The resolved PHP date() format string.
 */
function config_date_format(bool $no_time = true): string {
	$date_fmt = read_graph_config_option('default_date_format');
	$datechar = read_graph_config_option('default_datechar');

	if (empty($date_fmt)) {
		return ('Y-m-d H:i:s');
	}

	if ($datechar == GDC_HYPHEN) {
		$datechar = '-';
	} else {
		$datechar = '/';
	}

	switch ($date_fmt) {
		case GD_MO_D_Y:
			$dd = ('m' . $datechar . 'd' . $datechar . 'Y');

			break;
		case GD_MN_D_Y:
			$dd = ('M' . $datechar . 'd' . $datechar . 'Y');

			break;
		case GD_D_MO_Y:
			$dd = ('d' . $datechar . 'm' . $datechar . 'Y');

			break;
		case GD_D_MN_Y:
			$dd = ('d' . $datechar . 'M' . $datechar . 'Y');

			break;
		case GD_Y_MO_D:
			$dd = ('Y' . $datechar . 'm' . $datechar . 'd');

			break;
		case GD_Y_MN_D:
			$dd = ('Y' . $datechar . 'M' . $datechar . 'd');

			break;
		default:
			return ('Y-m-d H:i:s');
	}

	if (!$no_time) {
		return ($dd . ' -- H:i:s');
	} else {
		return $dd;
	}
}

// New functions
/**
 * Prints a debug dump of a value (array or scalar) with an optional
 * section header and inline label, only when the REPORTIT_DEBUG
 * constant is defined. Called throughout runtime()/transform() and
 * other report-generation code to trace intermediate calculation
 * state.
 *
 * @param mixed  $value Reference, the value to dump.
 * @param string $msg   An optional section header printed before the
 *                      value.
 * @param string $fmsg  An optional inline label printed alongside the
 *                      value.
 *
 * @return void
 */
function debug(&$value, string $msg = '', string $fmsg = ''): void {
	if (!defined('REPORTIT_DEBUG')) {
		return;
	}

	if ($msg != '') {
		print "\n\t\t******* $msg *******\n";
	}

	if (is_array($value)) {
		if ($fmsg == '') {
			print_r($value);
			print "\n";
		} else {
			print "\t\t$fmsg: ";
			print_r($value);
		}
	} else {
		if ($fmsg != '') {
			print "\t\t$fmsg: \t$value\n";
		} else {
			print "\t\t$value\n";
		}
	}
}

/**
 * Reads a single column value from a report's row. Called wherever a
 * specific report field needs to be fetched directly.
 *
 * Note: due to using a single-quoted SQL string, the `$column`
 * placeholder is not interpolated by PHP; this always selects a
 * literal column named `$column` rather than the caller's requested
 * column.
 *
 * @param int    $report_id The report id to read from.
 * @param string $column    The intended column name to read (not
 *                          actually substituted into the query - see
 *                          note above).
 *
 * @return mixed The queried cell value.
 */
function get_report_setting(int $report_id, string $column) {
	$sql = 'SELECT $column FROM plugin_reportit_reports WHERE id = ?';

	return db_fetch_cell_prepared($sql, [$report_id]);
}

/**
 * Reads a per-user graph-scoped Cacti setting, falling back to its
 * system default if the user has no override stored. Called wherever a
 * graph-related user preference (e.g. row limits, view filter
 * behavior) needs to be resolved for a specific user.
 *
 * @param string $config_name The settings_graphs option name to read.
 * @param int    $user_id     The user id to read the setting for.
 *
 * @return mixed The user's stored value, or the system default if none
 *               is stored.
 */
function get_graph_config_option(string $config_name, int $user_id) {
	$sql = 'SELECT value FROM settings_graphs WHERE name = ? AND user_id = ?';

	$db_setting = db_fetch_row_prepared($sql, [$config_name, $user_id]);

	if (isset($db_setting['value'])) {
		return $db_setting['value'];
	} else {
		return read_default_graph_config_option($config_name);
	}
}

/**
 * Automatically rescales a series of values to a human-friendly
 * magnitude (choosing a power-of-1000/1024 divisor based on the
 * highest absolute value), rewriting the values in place and returning
 * the chosen scale exponent (for building an axis-unit label). Called
 * when preparing graph data series for display.
 *
 * @param array  $values   Reference, the values to rescale in place.
 * @param int    $rounding The rounding mode (2 selects a 1000-based
 *                         scale, otherwise 1024-based).
 * @param string $order    'DESC' to use the first value as the
 *                         reference highest value, otherwise the last.
 *
 * @return int The chosen scale exponent (0 for no scaling), or 0 if all
 *             values are zero.
 */
function auto_rounding(array &$values, int $rounding, string $order): int {
	$threshold = 0.5;
	$base      = ($rounding == 2) ? 1000 : 1024;

	$highest = ($order == 'DESC') ? reset($values) : end($values);

	if (reset($values) == 0 && end($values) == 0) {
		return 0;
	}

	if ($highest < 0) {
		$highest *= (-1);
	}

	$x = 0;

	for ($exp = 1; $x < $highest; $exp++) {
		$x = pow($base, $exp);

		if ($x * $threshold < $highest) {
			continue;
		} else {
			break;
		}
	}

	// workaround to avoid issues Graidle has with scaling the Y-Axis if highest values is under 1
	if ($highest / pow($base, $exp - 1) < 1) {
		$exp--;
	}

	$devisor = pow($base, $exp - 1);

	foreach ($values as $key => $value) {
		$values[$key] = sprintf('%01.2f', ($value /= $devisor));
	}

	return $exp - 1;
}

/**
 * Strips the trailing character from a string in place, typically used
 * to remove a trailing separator before using the string in a SQL
 * clause. Called wherever a trailing comma/delimiter needs trimming
 * before building a SQL fragment.
 *
 * @param string $str Reference, the string to trim in place.
 *
 * @return void
 */
function clean_for_sql(string &$str): void {
	$str = substr($str, 0, strlen($str) - 1);
}

/**
 * Sums up the results of a metric over the data items that have one.
 *
 * @param callable $function The function that takes the list of results.
 * @param array    $values   The results, null where there is none.
 *
 * @return mixed What the function returns, or null without any result.
 */
function reportit_summarize(callable $function, array $values) {
	$values = array_filter($values, 'is_numeric');

	return cacti_sizeof($values) ? $function($values) : null;
}

/**
 * Computes the arithmetic mean of an array of numbers. Called wherever
 * a simple average calculation is needed outside the formula
 * calculation engine.
 *
 * @param array $array The values to average.
 *
 * @return float|string The average value, or an empty string if
 *                      $array is empty.
 */
function average(array $array): float|string {
	if (cacti_sizeof($array) == 0) {
		return '';
	}

	return (array_sum($array) / count($array));
}

/**
 * Recursively HTML-escapes every scalar value in a (possibly up to
 * 3-levels-deep nested) array in place, converting null values to
 * empty strings. Called before rendering untrusted data as HTML.
 *
 * @param mixed $data Reference, the scalar or nested array to escape in
 *                    place.
 *
 * @return void
 */
function transform_html_escape(&$data): void {
	if (!is_array($data)) {
		html_escape($data);
	} else {
		foreach ($data as $key_1 => $value_1) {
			if (is_array($value_1)) {
				foreach ($value_1 as $key_2 => $value_2) {
					if (is_array($value_2)) {
						foreach ($value_2 as $key_3 => $value_3) {
							$value_2[$key_3] = is_null($value_3) ? '' : html_escape($value_3);
						}

						$value_1[$key_2] = $value_2;
					} else {
						$value_1[$key_2] = is_null($value_2) ? '' : html_escape($value_2);
					}
				}

				$data[$key_1] = $value_1;
			} else {
				$data[$key_1] = is_null($value_1) ? '' : html_escape($value_1);
			}
		}
	}
}

/**
 * Converts a PHP ini-style size string (e.g. '128M', '1G') into a plain
 * byte count. Called from get_mem_usage() to parse the configured
 * memory_limit.
 *
 * @param string $val The size string to convert.
 *
 * @return int|string The equivalent number of bytes, or '-' when unlimited.
 */
function return_bytes(string $val): int|string {
	$val  = trim($val);
	$last = strtolower($val[strlen($val) - 1]);
	$val  = substr($val, 0, -1);

	if (is_numeric($val)) {
		$val = (int) $val;

		switch($last) {
			case 'g':
				$val *= 1024;
			case 'm':
				$val *= 1024;
			case 'k':
				$val *= 1024;
		}
	}

	return $val;
}

/**
 * Recursively applies htmlspecialchars() to every scalar value in a
 * (possibly up to 3-levels-deep nested) array in place. Called before
 * rendering untrusted data in a context needing htmlspecialchars-style
 * escaping rather than Cacti's html_escape().
 *
 * @param mixed $data Reference, the scalar or nested array to escape in
 *                    place.
 *
 * @return void
 */
function transform_htmlspecialchars(&$data): void {
	if (!is_array($data)) {
		$data = htmlspecialchars((string) $data);
	} else {
		foreach ($data as $key_1 => $value_1) {
			if (is_array($value_1)) {
				foreach ($value_1 as $key_2 => $value_2) {
					if (is_array($value_2)) {
						foreach ($value_2 as $key_3 => $value_3) {
							$value_2[$key_3] = htmlspecialchars((string) $value_3);
						}

						$value_1[$key_2] = $value_2;
					} else {
						$value_1[$key_2] = htmlspecialchars((string) $value_2);
					}
				}

				$data[$key_1] = $value_1;
			} else {
				$data[$key_1] = htmlspecialchars((string) $value_1);
			}
		}
	}
}

/**
 * Reports the current PHP process's memory usage (current and peak, in
 * MB) as a percentage of the configured memory_limit, for inclusion in
 * report run statistics/logging. Called from run_report() when logging
 * a completed report run's stats.
 *
 * @return array Memory usage info: 'limit' (the configured limit, or
 *               'unlimited'), 'current', and 'peak' (formatted
 *               'XMB(Y%)' strings, or 'Undetected' if usage couldn't be
 *               computed).
 */
function get_mem_usage(): array {
	$memory_system  = return_bytes(ini_get('memory_limit'));
	$memory_used    = round(memory_get_usage() / pow(1024,2),2);
	$memory_peak    = round(memory_get_peak_usage() / pow(1024,2),2);

	if ($memory_system == '-') {
		$memory_system  = 'unlimited';
		$memory_used .= 'MB';
		$memory_peak .= 'MB';
	} else {
		$memory_used .= 'MB(' . round($memory_used / (int) $memory_system * 100,2) . '%)';
		$memory_peak .= 'MB(' . round($memory_peak / (int) $memory_system * 100,2) . '%)';
	}

	return ['limit' => $memory_system, 'current' => $memory_used, 'peak' => $memory_peak];
}

/**
 * Renders a SimpleXMLElement as canonical formatted XML text (optionally
 * stripping all whitespace instead), used to build a stable/comparable
 * text representation of an XML subtree. Called from
 * validate_xml_template_section() to compute a template's checksum.
 *
 * @param SimpleXMLElement $xml_object  The XML element to render.
 * @param bool             $keep_spaces Whether to keep formatted
 *                                      whitespace (true) or strip all
 *                                      whitespace (false).
 *
 * @return string The rendered XML text.
 */
function xml_to_string($xml_object, bool $keep_spaces = true): string {
	$dom                     = new DOMDocument();
	$dom->preserveWhiteSpace = false;
	$dom->formatOutput       = true;
	$dom->loadXML((string) $xml_object->asXml());

	$output = (string) $dom->saveXML($dom->firstChild);

	if (!$keep_spaces) {
		$output = (string) preg_replace('/(\v|\s)+/','',$output);
	}

	return $output;
}

/**
 * Recursively converts a SimpleXMLElement into a nested PHP array,
 * keyed by child element name (leaf nodes become their string value,
 * repeated child names become a list). Called from template_wizard()'s
 * import step to convert parsed template XML sections into a usable
 * array structure.
 *
 * @param SimpleXMLElement $xml_object The XML element to convert.
 * @param bool             $indexed    Whether to unwrap a single-item
 *                                     result array down to its lone
 *                                     element.
 * @param bool             $log        Whether to print debug trace
 *                                     output during conversion.
 *
 * @return array|string The converted array, or an empty string if
 *                      $xml_object is falsy.
 */
function reportit_xml_to_array($xml_object, bool $indexed = false, bool $log = false): array|string {
	static $indent = -1;

	$indent++;
	$indent_char = str_repeat('  ',$indent);
	/** @var array<string, mixed> $out */
	$out         = [];

	if (!$xml_object) {
		return '';
	}

	$count = 0;

	foreach ($xml_object->children() as $node) {
		if (count($node->children()) == 0) {
			$out[$node->getName()] = strval($node);
		} else {
			$out[$node->getName()][] = reportit_xml_to_array($node);
		}

		/*
		$index = $indexed ? $count : $key;
		$is_object = is_object($node) || is_array($node);
		$is_count  = count((array)$node) > 0;
		$count++;

		if ($is_object && !$is_count) {
			$out[$index] = '';
		} elseif ($is_object && $is_count) {
			$out[$index] = xml_to_array($node, false, $log);
		} else {
			if ($log) {
				print "{$indent_char}xml_to_array[$log, $key, $index, $count] = (" . clean_up_lines(var_export($node, true)) . ")\n";
				print "{$indent_char}xml_to_array[$log, is_object: $is_object, is_count: $is_count]\n";
			}
			$out[$index] = (string)$node;
		}
		*/
	}
	/*
	if ($indexed && !array_key_exists(0, $out)) {
		if ($log) {
			print "{$indent_char}xml_to_array[$log]: making array\n";
		}

		$out = [$out];
	}
	*/

	if ($indexed && count($out) == 1) {
		$out = reset($out);
	}

	if ($log) {
		print "{$indent_char}xml_to_array($log, " . count($out) . '): ' . clean_up_lines(var_export($out, true)) . "\n\n";
	}

	$indent--;

	return $out;
}

/**
 * Builds the XML representation of a single report template (settings,
 * variables, measurands, data source items) for inclusion in a
 * template export file. Called from template_export() for each
 * selected template.
 *
 * @param int $template_id The template id to export.
 * @param int $indent      The current XML indentation level (for
 *                         nested pretty-printing).
 *
 * @return string|false The rendered XML fragment for this template, or
 *                      false if the template doesn't exist.
 */
function export_report_template(int $template_id, int $indent = 0): string|false {
	// load template data
	$template_data = db_fetch_row_prepared('SELECT *
		FROM plugin_reportit_templates
		WHERE id = ?',
		[$template_id]);

	// exit if no result has been returned
	if (!is_array($template_data)) {
		return false;
	}

	// export folder should not be shared
	$template_data['export_folder'] = '';

	// load definitions of variables
	$variables_data = db_fetch_assoc_prepared('SELECT *
		FROM plugin_reportit_variables
		WHERE template_id = ?
		ORDER BY id',
		[$template_id]);

	// load definitions of measurands
	$measurands_data = db_fetch_assoc_prepared('SELECT *
		FROM plugin_reportit_measurands
		WHERE template_id = ?
		ORDER BY id',
		[$template_id]);

	// load definitions of data source items
	$data_source_items_data = db_fetch_assoc_prepared('SELECT *
		FROM plugin_reportit_data_source_items
		WHERE template_id = ?
		ORDER BY id',
		[$template_id]);

	// add template version and hash the checksum
	$reportit_info = plugin_reportit_version();
	$reportit      = ['version' => $reportit_info['version'], 'type' => 1];

	// use an output puffer for flushing
	$xml_array = [
		'report_template' => [
			'reportit'   => $reportit,
			'settings'   => $template_data,
			'measurands' => [
				'xml_element' => 'measurand',
				'xml_data'    => $measurands_data,
			],
			'variables'  => [
				'xml_element' => 'variable',
				'xml_data'    => $variables_data,
			],
			'data_source_items' => [
				'xml_element' => 'data_source_item',
				'xml_data'    => $data_source_items_data,
			],
		],
	];

	$xml_temp = convert_array2xml($xml_array, $indent);
	$xml_obj  = simplexml_load_string($xml_temp);

	if ($xml_obj === false) {
		return false;
	}

	$valid    = true;
	$checksum = '';

	validate_xml_template($xml_obj, $valid, $checksum);

	if (isset($xml_obj->reportit)) {
		$xml_obj->reportit->addChild('hash', md5($checksum));
	}

	return xml_to_string($xml_obj);
}

/**
 * Recursively renders a nested PHP array as indented XML text,
 * supporting a special 'xml_element'/'xml_data' convention for
 * rendering a repeated list of sibling elements under a shared tag
 * name. Called from export_report_template() to build each template
 * export's XML content.
 *
 * @param array|mixed $data   The data to render; non-array values are
 *                            ignored (produce no output at this level).
 * @param int         $indent The current indentation level (tabs).
 *
 * @return string The rendered XML text.
 */
function convert_array2xml($data, int $indent = 0): string {
	$output = '';

	if ($indent < 0) {
		$indent = 0;
	}

	$pad = str_repeat("\t", $indent);

	if (is_array($data)) {
		if (array_key_exists('xml_element', $data) && array_key_exists('xml_data', $data)) {
			$element = $data['xml_element'];

			foreach ($data['xml_data'] as $xml_data) {
				$output .= "$pad<$element>" . PHP_EOL;
				$output .= convert_array2xml($xml_data, $indent + 1);
				$output .= "$pad</$element>" . PHP_EOL;
			}
		} else {
			foreach ($data as $key => $value) {
				if (is_array($value)) {
					$output .= "$pad<$key>" . PHP_EOL;
					$output .= convert_array2xml($value, $indent + 1);
					$output .= "$pad</$key>" . PHP_EOL;
				} else {
					$output .= "$pad<$key>" . html_escape($value) . "</$key>" . PHP_EOL;
				}
			}
		}
	}

	return $output;
}

/**
 * Flattens a (possibly one-level nested) associative array into a
 * single concatenated string of key+value pairs, stripping out
 * placeholder tokens of the form '{{N}}'. Used to build a comparable/
 * hashable representation of template data during import matching.
 * Called from import_template()-related comparison logic.
 *
 * @param array $data The data to flatten.
 *
 * @return string The concatenated key+value string.
 */
function convert_array2string(array $data): string {
	$str = '';

	foreach ($data as $key => $value) {
		if (is_array($value)) {
			foreach ($value as $subkey => $subvalue) {
				if (preg_match('/(^[\{]{2}([0-9]*)[\}]{2}$)/', $subvalue)) {
					$subvalue = '';
				}

				$str .= $subkey . $subvalue;
			}
		} else {
			if (preg_match('/(^[\{]{2}([0-9]*)[\}]{2}$)/', $value)) {
				$value = '';
			}

			$str .= $key . $value;
		}
	}

	return $str;
}

/**
 * Replaces placeholder tokens of the form '{{N}}' in every element of an
 * array with a given replacement (empty string by default), in place.
 * Called from import_template() to clean placeholder tokens left over
 * from template variable substitution.
 *
 * @param array  $array   Reference, the array whose values should be
 *                        cleaned in place.
 * @param string $replace The replacement text for matched placeholder
 *                        tokens.
 *
 * @return void
 */
function clean_xml_waste(array &$array, string $replace = ''): void {
	foreach ($array as $key => $value) {
		$array[$key] = preg_replace('/(^[\{]{2}([0-9]*)[\}]{2}$)/', $replace, $value);
	}
}

/**
 * Imports a single parsed report template (from an uploaded template
 * XML document) into the database, associating it with the selected
 * compatible data template and recreating its variables/measurands/
 * data source item rows. Called from template_wizard()'s 'import' step
 * for each confirmed template in the uploaded file.
 *
 * @param SimpleXMLElement $report_template  The parsed XML template element to
 *                                           import.
 * @param int              $data_template_id The Cacti data template id the new
 *                                           report template should be based on.
 *
 * @return array The reason each refused metric formula was refused, keyed by
 *               the metric abbreviation; the template is not kept when one is
 *               refused.
 */
function import_template($report_template, int $data_template_id): array {
	$values		 = '';
	$columns	 = '';
	$old		    = [];
	$new		    = [];

	// foreach ($xml_data[0] as $report_template) {
	$template_data              = reportit_xml_to_array($report_template->{'settings'});
	$template_variables         = reportit_xml_to_array($report_template->variables, true);
	$template_measurands        = reportit_xml_to_array($report_template->measurands, true);
	$template_data_source_items = reportit_xml_to_array($report_template->data_source_items, true);

	if (!is_array($template_data)) {
		$template_data = [];
	}

	if (!is_array($template_variables)) {
		$template_variables = [];
	}

	if (!is_array($template_measurands)) {
		$template_measurands = [];
	}

	if (!is_array($template_data_source_items)) {
		$template_data_source_items = [];
	}

	$template_data['id']               = 0;
	$template_data['data_template_id'] = $data_template_id;

	clean_xml_waste($template_data);

	$template_id = sql_save($template_data, 'plugin_reportit_templates');

	foreach ($template_variables as $template_variable) {
		$variable                = $template_variable;
		$variable['id']          = 0;
		$variable['template_id'] = $template_id;

		$new_id = sql_save($variable, 'plugin_reportit_variables');
		$old[]  = $variable['abbreviation'];
		$abbr   = 'c' . $new_id . 'v';
		$new[]  = $abbr;

		db_execute_prepared('UPDATE plugin_reportit_variables
			SET abbreviation = ?
			WHERE id = ?',
			[$abbr, $new_id]);
	}

	foreach ($template_measurands as $template_measurand) {
		$measurand                 = $template_measurand;
		$measurand['id']           = 0;
		$measurand['template_id']  = $template_id;
		$measurand['calc_formula'] = str_replace($old,$new, $measurand['calc_formula']);

		sql_save($measurand, 'plugin_reportit_measurands');
	}

	foreach ($template_data_source_items as $template_data_source_item) {
		$ds_item = $template_data_source_item;
		clean_xml_waste($ds_item);

		$ds_item['id'] = db_fetch_cell_prepared('SELECT id
				FROM data_template_rrd
				WHERE local_data_id = 0
				AND data_template_id = ?
				AND data_source_name = ?',
			[$data_template_id, $ds_item['data_source_name']]);

		$ds_item['template_id'] = $template_id;

		sql_save($ds_item, 'plugin_reportit_data_source_items', ['id', 'template_id'], false);
	}

	// formulas are run with eval(), so one the metric form would refuse is not imported
	$invalid = reportit_invalid_formulas((int) $template_id, true);

	if (cacti_sizeof($invalid)) {
		foreach (['plugin_reportit_measurands', 'plugin_reportit_variables', 'plugin_reportit_data_source_items'] as $table) {
			db_execute_prepared("DELETE FROM $table WHERE template_id = ?", [$template_id]);
		}

		db_execute_prepared('DELETE FROM plugin_reportit_templates WHERE id = ?', [$template_id]);
	}

	return $invalid;
}

/**
 * Whether a user still exists. Called for the owner of a report, which stays
 * the owner when the user is deleted.
 *
 * @param int $user_id The user id.
 *
 * @return bool True if Cacti has the user.
 */
function reportit_user_exists(int $user_id): bool {
	return $user_id > 0 && (bool) db_fetch_cell_prepared('SELECT id FROM user_auth WHERE id = ?', [$user_id]);
}

/**
 * Returns the SQL condition for the data sources a user may view under Cacti's
 * graph permissions: those on a device the user may view and, without a device,
 * those in a graph Cacti shows to the user. Called wherever data sources are
 * listed for, or used on behalf of, a user.
 *
 * @param int    $user_id The user id.
 * @param string $alias   The alias of the data_local table in the query.
 *
 * @return string The condition; one that is always true for a user who may
 *                view every device, and never true for an unknown user.
 */
function reportit_device_sql(int $user_id, string $alias): string {
	if (read_config_option('auth_method') == '0') {
		return '1 = 1';
	}

	if (!reportit_user_exists($user_id)) {
		return '1 = 0';
	}

	if (get_simple_device_perms($user_id)) {
		return '1 = 1';
	}

	$graph_auth_method = read_config_option('graph_auth_method');
	$policies          = get_policies($user_id);

	$devices = 'SELECT h.id
		FROM host AS h
		LEFT JOIN graph_local AS gl
		ON h.id = gl.host_id
		LEFT JOIN graph_templates AS gt
		ON gt.id = gl.graph_template_id
		LEFT JOIN host_template AS ht
		ON h.host_template_id = ht.id
		' . get_policy_where($graph_auth_method, $policies, "WHERE h.deleted = ''");

	// as get_allowed_graphs(); a data source in no graph passes when the user may view every graph
	$deviceless = 'SELECT dg.id
		FROM data_local AS dg
		LEFT JOIN data_template_rrd AS dtr
		ON dtr.local_data_id = dg.id
		LEFT JOIN graph_templates_item AS gti
		ON gti.task_item_id = dtr.id
		LEFT JOIN graph_local AS gl
		ON gl.id = gti.local_graph_id
		LEFT JOIN host AS h
		ON h.id = gl.host_id
		' . get_policy_where($graph_auth_method, $policies, "WHERE dg.host_id = 0 AND (h.id IS NULL OR h.deleted = '')");

	return "($alias.host_id IN ($devices) OR ($alias.host_id = 0 AND $alias.id IN ($deviceless)))";
}

/**
 * Returns the SQL condition for the devices a report may use: those its owner
 * may view. Only a report manager's report can have its graph permission
 * setting turned off. Called for automatic lists, for report runs and before
 * data sources are offered or added on the pages.
 *
 * @param int    $report_id The report id.
 * @param string $alias     The alias of the data_local table in the query.
 *
 * @return string The condition, see reportit_device_sql().
 */
function reportit_report_device_sql(int $report_id, string $alias): string {
	$report = db_fetch_row_prepared('SELECT user_id, graph_permission
		FROM plugin_reportit_reports
		WHERE id = ?',
		[$report_id]);

	$owner = is_array($report) ? (int) ($report['user_id'] ?? 0) : 0;

	if ($owner > 0 && $report['graph_permission'] != 'on' && is_realm_allowed(REPORTIT_USER_ADMIN, $owner)) {
		return '1 = 1';
	}

	return reportit_device_sql($owner, $alias);
}

/**
 * Returns the data items a run of a report uses. An item on a device the owner
 * of the report may not view stays in the report, but is not used. Called from
 * runtime() before the results of the last run are replaced.
 *
 * @param int $report_id The report id.
 *
 * @return int[] The ids of the data items.
 */
function reportit_usable_data_items(int $report_id): array {
	$rows = db_fetch_assoc_prepared('SELECT di.id
		FROM plugin_reportit_data_items AS di
		LEFT JOIN data_local AS dl
		ON dl.id = di.id
		WHERE di.report_id = ?
		AND (dl.id IS NULL OR ' . reportit_report_device_sql($report_id, 'dl') . ')',
		[$report_id]);

	return array_map('intval', array_column(is_array($rows) ? $rows : [], 'id'));
}

/**
 * Returns the FROM clause for the stored results of a report, for every page,
 * export and mail that shows them. The results on a device the owner of the
 * report may no longer view are left out, but stay stored. The aliases are a
 * for the results, b for the data items and c for the data source names.
 *
 * @param int $report_id The report id.
 *
 * @return string The tables and their joins.
 */
function reportit_results_source(int $report_id): string {
	return "plugin_reportit_results_$report_id AS a
		LEFT JOIN data_local AS dl
		ON dl.id = a.id
		INNER JOIN plugin_reportit_data_items AS b
		ON b.id = a.id
		AND b.report_id = $report_id
		AND (dl.id IS NULL OR " . reportit_report_device_sql($report_id, 'dl') . ')
		INNER JOIN data_template_data AS c
		ON c.local_data_id = a.id';
}

/**
 * Keeps the data sources that a user may add to a report: those on a device
 * which both the user and the report's owner may view. Called from the add
 * action of the data item list.
 *
 * @param int   $report_id The report id.
 * @param array $ids       The data source ids, as posted.
 * @param int   $user_id   The user who adds them.
 *
 * @return int[] The ids of the data sources that may be added.
 */
function reportit_addable_data_sources(int $report_id, array $ids, int $user_id): array {
	$ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($id) => $id > 0)));

	if (!cacti_sizeof($ids)) {
		return [];
	}

	$rows = db_fetch_assoc_prepared('SELECT dl.id
		FROM data_local AS dl
		WHERE dl.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
		AND ' . reportit_device_sql($user_id, 'dl') . '
		AND ' . reportit_report_device_sql($report_id, 'dl'),
		$ids);

	return array_map('intval', array_column(is_array($rows) ? $rows : [], 'id'));
}

/**
 * Returns the name of a data source as a user may see it. Called for the
 * confirmation pages and the title of a data item's edit page.
 *
 * @param int $id      The data source id.
 * @param int $user_id The user the name is shown to.
 *
 * @return string The name, or 'Restricted' if the user may not view its device.
 */
function reportit_data_source_name(int $id, int $user_id): string {
	$name = db_fetch_cell_prepared('SELECT dtd.name_cache
		FROM data_template_data AS dtd
		INNER JOIN data_local AS dl
		ON dl.id = dtd.local_data_id
		WHERE dtd.local_data_id = ?
		AND ' . reportit_device_sql($user_id, 'dl'),
		[$id]);

	return is_string($name) && $name != '' ? $name : __('Restricted', 'reportit');
}
