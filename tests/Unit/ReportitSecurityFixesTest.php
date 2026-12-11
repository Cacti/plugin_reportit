<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * The security fixes of 4.0: metric formulas are run with eval(), so only a
 * formula the metric form accepts is imported or calculated, and only numbers
 * are written into one; f_cmp() compares without eval(); an uploaded template
 * finds its data template with bound parameters; a report owner passes the
 * ownership check.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../setup.php';
	require_once __DIR__ . '/../../lib/funct_shared.php';
	require_once __DIR__ . '/../../lib/funct_validate.php';
	require_once __DIR__ . '/../../lib/const_runtime.php';
	require_once __DIR__ . '/../../lib/funct_calculate.php';

	// the formula tokens the metric form accepts, as globals like in Cacti
	(function () {
		require __DIR__ . '/../../lib/const_measurands.php';

		foreach (get_defined_vars() as $name => $value) {
			$GLOBALS[$name] = $value;
		}
	})();
});

beforeEach(function () {
	$GLOBALS['__test_db_calls']  = [];
	$GLOBALS['__test_sql_saves'] = [];
});

afterEach(function () {
	$GLOBALS['__test_db_fetch_assoc_prepared'] = null;
	$GLOBALS['__test_db_fetch_cell_prepared']  = null;
	$GLOBALS['__test_db_fetch_row_prepared']   = null;

	unset($GLOBALS['__test_sql_save_return'], $_FILES['file'], $_SESSION['sess_reportit'], $_SESSION['sess_custom_error'], $_SESSION['sess_error_fields']);
});

/**
 * Answers the template queries with the given metrics and variables.
 */
function reportit_test_template_rows(array $measurands, array $variables = []): void {
	$GLOBALS['__test_db_fetch_assoc_prepared'] = function ($sql, $params) use ($measurands, $variables) {
		if (strpos($sql, 'calc_formula') !== false) {
			return $measurands;
		}

		if (strpos($sql, 'FROM plugin_reportit_variables') !== false) {
			return array_map(fn ($abbreviation) => ['abbreviation' => $abbreviation], $variables);
		}

		return [];
	};
}

/**
 * An exported template, with the hash the export would give it.
 */
function reportit_test_template_xml(string $formula, string|int $data_template_id = 59): string {
	$xml = simplexml_load_string('<cacti><report_template>' .
		'<reportit><version>4.0</version><type>1</type></reportit>' .
		'<settings><name>Traffic</name><data_template_id>' . htmlspecialchars((string) $data_template_id) . '</data_template_id></settings>' .
		'<measurands><measurand><id>1</id><name>Average</name><abbreviation>AVG</abbreviation><calc_formula>' . htmlspecialchars($formula) . '</calc_formula><spanned/></measurand></measurands>' .
		'<variables><variable><id>1</id><abbreviation>c1v</abbreviation><name>Factor</name></variable></variables>' .
		'<data_source_items><data_source_item><id>5</id><data_source_name>traffic_in</data_source_name></data_source_item>' .
		'<data_source_item><id>6</id><data_source_name>overall</data_source_name></data_source_item></data_source_items>' .
		'</report_template></cacti>');

	foreach ($xml as $template) {
		$valid    = true;
		$checksum = '';

		validate_xml_template($template, $valid, $checksum);

		// the template format checksums its sections with md5, this only reproduces it
		$template->reportit->addChild('hash', md5($checksum)); // NOSONAR
	}

	return (string) $xml->asXML();
}

describe('formula variables', function () {
	it('writes only numbers into a formula', function () {
		expect(reportit_formula_value('100'))->toBe('100')
			->and(reportit_formula_value(2.5))->toBe('2.5')
			->and(reportit_formula_value('1e3'))->toBe('1000')
			->and(reportit_formula_value(REPORTIT_NAN))->toBe('NAN')
			->and(reportit_formula_value(INF))->toBe('INF')
			->and(reportit_formula_value(-INF))->toBe('-INF')
			->and(reportit_formula_value("1+system('id')"))->toBe('NAN')
			->and(reportit_formula_value(null))->toBe('NAN');
	});

	it('calculates with a numeric maxValue, and not with one a device made into code', function () {
		$params     = ['rrd_ds_cnt' => 1, 'rras' => [0 => 'traffic_in'], 'rra_indexes' => ['UTIL' => 1]];
		$df_cache   = [1 => []];
		$dm_cache   = ['UTIL' => 'maxValue*2'];
		$dr_cache   = [];
		$dp_cache   = [1 => []];
		$ds_cache   = [];
		$data       = [];
		$variables  = ['maxValue:traffic_in' => '100'];

		expect(calculate($data, $params, $variables, $df_cache, $dm_cache, $dr_cache, $dp_cache, $ds_cache)['traffic_in']['UTIL'])->toBe(200);

		$variables = ['maxValue:traffic_in' => "1+print('injected')"];

		ob_start();
		$result = calculate($data, $params, $variables, $df_cache, $dm_cache, $dr_cache, $dp_cache, $ds_cache);
		$output = ob_get_clean();

		expect($result['traffic_in']['UTIL'])->toBe('NULL')
			->and($output)->not->toContain('injected');
	});
});

describe('f_cmp', function () {
	it('compares the two values for every operator', function () {
		$array = [1];
		$cache = [];

		expect(f_cmp($array, $cache, 'eq', [2, 2]))->toBe(1)
			->and(f_cmp($array, $cache, 'lt', [1, 2]))->toBe(1)
			->and(f_cmp($array, $cache, 'gt', [1, 2]))->toBe(0)
			->and(f_cmp($array, $cache, 'le', [2, 2]))->toBe(1)
			->and(f_cmp($array, $cache, 'ge', [1, 2]))->toBe(0)
			->and(f_cmp($array, $cache, 'uq', [1, 2]))->toBe(1)
			->and(f_cmp($array, $cache, 'xx', [1, 1]))->toBe(0)
			->and($cache['f_lt'])->toBe(1);
	});

	it('returns the values given for true and false', function () {
		$array = [1];
		$cache = [];

		expect(f_cmp($array, $cache, 'gt', [3, 2, 7]))->toBe(7)
			->and(f_cmp($array, $cache, 'gt', [1, 2, 7]))->toBe(0)
			->and(f_cmp($array, $cache, 'gt', [1, 2, 7, 9]))->toBe(9);
	});
});

describe('reportit_invalid_formulas', function () {
	it('accepts the formulas the metric form accepts', function () {
		reportit_test_template_rows([
			['id' => 1, 'abbreviation' => 'AVG', 'calc_formula' => 'f_avg * c1v'],
			['id' => 2, 'abbreviation' => 'UTIL', 'calc_formula' => "f_max/maxValue\n*100"],
		], ['c1v']);

		expect(reportit_invalid_formulas(3))->toBe([]);
	});

	it('refuses an abbreviation that is not letters and digits, as it becomes a formula token', function () {
		reportit_test_template_rows([
			['id' => 1, 'abbreviation' => 'abs(-2)', 'calc_formula' => 'f_avg'],
			['id' => 2, 'abbreviation' => 'OK', 'calc_formula' => 'f_avg'],
		]);

		expect(reportit_invalid_formulas(3))->toBe(['abs(-2)' => 'Invalid abbreviation']);
	});

	it('refuses a formula with anything else, and an empty one', function () {
		reportit_test_template_rows([
			['id' => 1, 'abbreviation' => 'AVG', 'calc_formula' => "f_avg+system('id')"],
			['id' => 2, 'abbreviation' => 'NONE', 'calc_formula' => ''],
			['id' => 3, 'abbreviation' => 'OK', 'calc_formula' => 'f_avg'],
		]);

		$invalid = reportit_invalid_formulas(3);

		expect(array_keys($invalid))->toBe(['AVG', 'NONE'])
			->and($invalid['AVG'])->toStartWith('Invalid characters')
			->and($invalid['NONE'])->toBe('Empty formula');
	});
});

describe('importing a template', function () {
	function reportit_test_import(string $formula, string $abbreviation = 'AVG'): array {
		$GLOBALS['__test_sql_save_return'] = 9;

		$lookups = [];

		$GLOBALS['__test_db_fetch_cell_prepared'] = function ($sql, $params) use (&$lookups) {
			$lookups[] = $params;

			return '42';
		};

		$GLOBALS['__test_db_fetch_assoc_prepared'] = function ($sql, $params) {
			if (strpos($sql, 'calc_formula') !== false) {
				$saved = array_values(array_filter($GLOBALS['__test_sql_saves'], fn ($save) => $save['table'] == 'plugin_reportit_measurands'));

				return [['id' => 9, 'abbreviation' => $saved[0]['row']['abbreviation'], 'calc_formula' => $saved[0]['row']['calc_formula']]];
			}

			return strpos($sql, 'FROM plugin_reportit_variables') !== false ? [['abbreviation' => 'c9v']] : [];
		};

		$xml = simplexml_load_string(str_replace('<abbreviation>AVG</abbreviation>', '<abbreviation>' . htmlspecialchars($abbreviation) . '</abbreviation>', reportit_test_template_xml($formula)));

		$invalid = import_template($xml->report_template, 77);

		return [$invalid, $lookups];
	}

	it('keeps a template whose formulas are valid, matching its data sources to the chosen data template', function () {
		[$invalid, $lookups] = reportit_test_import('f_avg*c1v');

		$deletes = array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], 'DELETE') !== false);

		expect($invalid)->toBe([])
			->and($deletes)->toBeEmpty()
			->and($lookups)->toBe([[77, 'traffic_in'], [77, 'overall']]);
	});

	it('removes a template again when an abbreviation could call a function', function () {
		[$invalid] = reportit_test_import('f_avg', 'abs(-2)');

		expect(array_keys($invalid))->toBe(['abs(-2)']);
	});

	it('removes a template again when a formula is not valid', function () {
		[$invalid] = reportit_test_import("f_avg+system('id')");

		$deletes = array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], 'DELETE') !== false));

		expect(array_keys($invalid))->toBe(['AVG'])
			->and(array_column($deletes, 'sql'))->toBe([
				'DELETE FROM plugin_reportit_measurands WHERE template_id = ?',
				'DELETE FROM plugin_reportit_variables WHERE template_id = ?',
				'DELETE FROM plugin_reportit_data_source_items WHERE template_id = ?',
				'DELETE FROM plugin_reportit_templates WHERE id = ?',
			])
			->and(array_unique(array_merge(...array_column($deletes, 'params'))))->toBe([9]);
	});
});

describe('uploading a template', function () {
	function reportit_test_upload(string $xml, callable $rows): bool {
		$file = tempnam(sys_get_temp_dir(), 'reportit');

		file_put_contents($file, $xml);

		$_FILES['file'] = ['error' => 0, 'type' => 'text/xml', 'tmp_name' => $file];

		$GLOBALS['__test_db_fetch_assoc_prepared'] = $rows;

		$valid = validate_uploaded_templates();

		unlink($file);

		return $valid;
	}

	function reportit_test_upload_queries(): array {
		return array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => $call['fn'] === 'db_fetch_assoc_prepared'));
	}

	it('offers the data template of the same id when it has the data sources', function () {
		$valid = reportit_test_upload(reportit_test_template_xml('f_avg', 59), function ($sql, $params) {
			return strpos($sql, 'data_source_name') !== false ? [['data_source_name' => 'traffic_in'], ['data_source_name' => 'traffic_out']] : [['id' => 59, 'name' => 'Interface - Traffic']];
		});

		expect($valid)->toBeTrue()
			->and(reportit_test_upload_queries()[0]['params'])->toBe([59])
			->and((string) simplexml_load_string($_SESSION['sess_reportit']['report_templates'])->report_template->data_templates->data_template->name)->toBe('Interface - Traffic');
	});

	it('finds a data template by its data sources, binding them and an id that is not a number', function () {
		// the hash is an md5 of the sections, so an attacker can recompute it
		$xml = reportit_test_template_xml('f_avg', '0 UNION SELECT username, password FROM user_auth');

		$valid = reportit_test_upload($xml, function ($sql, $params) {
			return strpos($sql, 'COUNT(*)') !== false ? [['id' => 61, 'name' => 'Local Traffic']] : [];
		});

		$queries = reportit_test_upload_queries();

		expect($valid)->toBeTrue()
			->and($queries[0]['sql'])->not->toContain('UNION')
			->and($queries[0]['params'])->toBe([0])
			->and($queries[1]['sql'])->toContain('data_source_name IN (?)')
			->and($queries[1]['params'])->toBe(['traffic_in', 1]);
	});

	it('refuses a template no local data template has the data sources of', function () {
		expect(reportit_test_upload(reportit_test_template_xml('f_avg'), fn ($sql, $params) => []))->toBeFalse();
	});
});

describe('report ownership', function () {
	it('lets the owner of a private report through, the database giving the owner as a string', function () {
		$_SESSION['sess_user_id']                = 1;
		$GLOBALS['__test_db_fetch_row_prepared'] = fn ($sql, $params) => ['user_id' => '1', 'public' => ''];

		my_report(3);

		expect(true)->toBeTrue();
	});
});
