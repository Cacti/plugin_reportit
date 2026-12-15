<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * A metric without a result is stored as NULL. Every reader of the results
 * shows it as NA, and a result of 0 as 0.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../setup.php';
	require_once __DIR__ . '/../../lib/funct_shared.php';
	require_once __DIR__ . '/../../lib/funct_export.php';

	if (!defined('CACTI_VERSION')) {
		define('CACTI_VERSION', '1.2.32');
	}
});

/**
 * A report with one empty result, one of 0 and one of 2500.
 */
function reportit_test_report_data(): array {
	$metric = ['name' => 'Average', 'description' => 'Average', 'unit' => 'Bit', 'visible' => 'on', 'rounding' => '0', 'data_type' => '1', 'data_precision' => '2'];
	$row    = ['name_cache' => 'Device', 'description' => '', 'start_day' => 'Monday', 'end_day' => 'Sunday', 'start_time' => '00:00', 'end_time' => '24:00', 'timezone' => 'UTC'];

	return [
		'report_data' => [
			'name'         => 'Traffic', 'description' => 'Traffic', 'owner' => 'admin', 'template_name' => 'Traffic', 'start_date' => '2026-01-01', 'end_date' => '2026-01-31',
			'last_started' => '2026-02-01', 'ds_description' => 'traffic_in', 'rs_def' => '1|2-2', 'sp_def' => '3-1'
		],
		'report_results'    => [$row + ['traffic_in__1' => null, 'traffic_in__2' => 0.0, 'spanned__3' => 2500.0]],
		'report_measurands' => [1 => ['id' => 1, 'abbreviation' => 'BAD'] + $metric, 2 => ['id' => 2, 'abbreviation' => 'ZERO'] + $metric, 3 => ['id' => 3, 'abbreviation' => 'ALL'] + $metric],
		'report_variables'  => [],
		'report_ds_alias'   => [],
	];
}

it('formats a result, an empty one as NA and 0 as 0', function ($value, string $rounding, $result) {
	expect((string) get_unit($value, $rounding, 1, 2))->toBe($result);
})->with([
	'null'              => [null, '1', 'NA'],
	'null, unrounded'   => [null, '0', 'NA'],
	'escaped null'      => ['', '2', 'NA'],
	'zero'              => [0.0, '1', '0'],
	'zero, unrounded'   => [0.0, '0', '0'],
	'zero as text'      => ['0', '2', '0'],
	'negative zero'     => [-0.0, '0', '0'],
	'number'            => [2500.0, '2', '2.50 k'],
	'number as text'    => ['2500', '0', '2500.00'],
	'negative'          => ['-2500', '2', '-2.50 k'],
	'small'             => [0.25, '1', '0.25'],
]);

it('sums up the results there are', function (string $function, array $values, $result) {
	expect(reportit_summarize($function, $values))->toBe($result);
})->with([
	['array_sum', [4.0, null, 2.0], 6.0],
	['min', [4.0, null, 2.0], 2.0],
	['max', [-4.0, null, -2.0], -2.0],
	['average', [4.0, null, 2.0], 3.0],
	['average', ['0', null], 0.0],
	['array_sum', [null, null], null],
	['min', [null], null],
	['max', [], null],
	['average', [null], null],
]);

it('exports an empty result as NA and 0 as 0', function (string $function, string $pattern) {
	$data              = reportit_test_report_data();
	$GLOBALS['search'] = ['|t1|', '|t2|', '|tmz|', '|d1|', '|d2|'];

	$GLOBALS['__test_read_config_option'] = fn ($name) => ['reportit_csv_decimal_s' => '1', 'reportit_csv_column_s' => '0'][$name] ?? '';

	$output = @$function($data);

	unset($GLOBALS['__test_read_config_option']);

	preg_match_all($pattern, $output, $matches);

	expect($matches[1])->toBe(['NA', '0', '2500.00']);
})->with([
	'CSV'  => ['export_to_CSV', '/"(NA|0|2500\.00)"/'],
	'XML'  => ['export_to_XML', '/unit="Bit">\s*([^<\s]+)\s*</'],
	'JSON' => ['export_to_JSON', '/"unit": "Bit",\s*"value": "?([^"\s]+)"?/'],
	'SML'  => ['export_to_SML', '/>(NA|0|2500\.00)<\/Data>/'],
]);

it('escapes a list of any depth with empty values in it', function () {
	$data = ['<a>', null, ['<b>', null, ['<c>', null, 2.5]]];

	transform_htmlspecialchars($data);

	expect($data)->toBe(['&lt;a&gt;', '', ['&lt;b&gt;', '', ['&lt;c&gt;', '', '2.5']]]);
});
