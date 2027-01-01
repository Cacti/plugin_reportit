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

		// the metrics before this one, whose results a formula can use
		if (strpos($sql, 'SELECT abbreviation, spanned') !== false) {
			return array_values(array_filter($measurands, fn ($measurand) => $measurand['id'] < $params[1]));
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
			->and(reportit_formula_value(-INF))->toBe('(-INF)')
			->and(reportit_formula_value(-2.5))->toBe('(-2.5)')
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
			['id' => 1, 'abbreviation' => 'AVG', 'calc_formula' => 'f_avg * c1v', 'spanned' => ''],
			['id' => 2, 'abbreviation' => 'UTIL', 'calc_formula' => "f_max/maxValue\n*100", 'spanned' => ''],
			['id' => 3, 'abbreviation' => 'BOTH', 'calc_formula' => 'UTIL+AVG', 'spanned' => ''],
		], ['c1v']);

		expect(reportit_invalid_formulas(3))->toBe([]);
	});

	it('refuses an abbreviation that is not letters and digits, as it becomes a formula token', function () {
		reportit_test_template_rows([
			['id' => 1, 'abbreviation' => 'abs(-2)', 'calc_formula' => 'f_avg', 'spanned' => ''],
			['id' => 2, 'abbreviation' => 'OK', 'calc_formula' => 'f_avg'],
		]);

		expect(reportit_invalid_formulas(3))->toBe(['abs(-2)' => 'Invalid abbreviation']);
	});

	it('refuses a formula with anything else, and an empty one', function () {
		reportit_test_template_rows([
			['id' => 1, 'abbreviation' => 'AVG', 'calc_formula' => "f_avg+system('id')", 'spanned' => ''],
			['id' => 2, 'abbreviation' => 'NONE', 'calc_formula' => '', 'spanned' => ''],
			['id' => 3, 'abbreviation' => 'OK', 'calc_formula' => 'f_avg'],
		]);

		$invalid = reportit_invalid_formulas(3);

		expect(array_keys($invalid))->toBe(['AVG', 'NONE'])
			->and($invalid['AVG'])->toStartWith('Invalid characters')
			->and($invalid['NONE'])->toBe('Empty formula');
	});

	it('refuses a name that only consists of parts of allowed names', function () {
		// removing YH leaves SAI, so the text holds nothing but allowed names
		reportit_test_template_rows([
			['id' => 1, 'abbreviation' => 'YH', 'calc_formula' => 'f_avg', 'spanned' => ''],
			['id' => 2, 'abbreviation' => 'SAI', 'calc_formula' => 'f_avg', 'spanned' => ''],
			['id' => 3, 'abbreviation' => 'SUM', 'calc_formula' => 'SAYHI(1)', 'spanned' => ''],
		]);

		expect(array_keys(reportit_invalid_formulas(3)))->toBe(['SUM']);
	});

	it('refuses an abbreviation used like a function when a shorter one is part of it', function () {
		reportit_test_template_rows([
			['id' => 1, 'abbreviation' => 'A', 'calc_formula' => 'f_avg', 'spanned' => ''],
			['id' => 2, 'abbreviation' => 'SAYHI', 'calc_formula' => 'f_avg', 'spanned' => ''],
			['id' => 3, 'abbreviation' => 'SUM', 'calc_formula' => 'SAYHI(1)', 'spanned' => ''],
		]);

		expect(array_keys(reportit_invalid_formulas(3)))->toBe(['SUM']);
	});
});

describe('reserved metric names', function () {
	it('are the words for a missing number and the variables of the plugin', function (string $name) {
		expect(reportit_is_reserved_name($name))->toBeTrue();
	})->with(['NAN', 'nan', 'INF', 'Inf', 'NULL', 'null', 'maxValue', 'maxRRDValue', 'step', 'c1v', 'c12v']);

	it('are not other names, words of PHP among them', function (string $name) {
		expect(reportit_is_reserved_name($name))->toBeFalse();
	})->with(['AVG', 'MAX', 'SUM', 'P95', 'STEP', 'MAXVALUE', 'C1V', 'PRINT', 'EXIT', 'INCLUDE', 'NEW', 'AND', 'TRUE', 'LIST', 'PUBLIC', "c1v\n"]);

	it('are refused for a new metric and kept for a stored one', function () {
		reportit_test_template_rows([
			['id' => 1, 'abbreviation' => 'NULL', 'calc_formula' => 'f_avg', 'spanned' => ''],
			['id' => 2, 'abbreviation' => 'SUM', 'calc_formula' => 'NULL+1', 'spanned' => ''],
		]);

		expect(reportit_invalid_formulas(3, true))->toBe(['NULL' => 'Reserved abbreviation'])
			->and(reportit_invalid_formulas(3))->toBe([]);
	});
});

describe('validate_calc_formula', function () {
	$names = ['AVG:traffic_in', 'AVG:traffic-out', 'AVG', 'A', 'AV'];

	it('accepts every kind of name, longest first', function (string $formula) use ($names) {
		expect(validate_calc_formula($formula, $names, ['maxValue', 'c1v', 'c11v'], ['ifSpeed', 'ifHighSpeed', 'disk.io-total']))->toBe('VALID');
	})->with([
		'interim results'         => '(AVG:traffic_in+AVG:traffic-out-AVG)*A/AV',
		'functions'               => 'f_if(f_gt(f_max,0.95*maxValue),f_xth(95.5),f_nan+f_isNaN(f_1st,1,0))',
		'aliases and variables'   => 'f_int(f_avg*c11v/c1v)+f_rnd(69.5)',
		'data query variables'    => 'f_max*100/ifHighSpeed+ifSpeed',
		'other data query names'  => 'f_max*disk.io-total',
		'line breaks'             => "f_avg\r\n* 8\n+ 1",
	]);

	it('refuses joined names, unknown names and a name used as a function', function (string $formula) use ($names) {
		expect(validate_calc_formula($formula, $names, ['maxValue', 'c1v'], ['ifSpeed']))->not->toBe('VALID');
	})->with(['AVAVG', 'f_avg2', '2f_avg', 'f_avgmaxValue', 'maxValues', 'f_if', 'f_avg(1)', 'AVG(1)', 'c1v(1)', 'ifSpeed(1)', 'maxVf_avgalue', '5f_int(1)', 'Ef_int(1)', 'f_avg$', '(1', '1+', '+1', '1/0', '']);
});

describe('validate_calc_formula with many names', function () {
	it('reads a formula when 5,000 names are allowed', function () {
		$names = array_map(fn ($i) => 'METRIC' . $i . ':traffic_in', range(1, 5000));

		expect(validate_calc_formula('METRIC1:traffic_in+METRIC4999:traffic_in*f_avg', $names, ['maxValue'], []))->toBe('VALID')
			->and(validate_calc_formula('METRIC1:traffic_in+METRIC5001:traffic_in', $names, ['maxValue'], []))->not->toBe('VALID');
	});

	it('reads a name of digits as a name only where it is not part of a number', function (string $formula, string $result) {
		expect(validate_calc_formula($formula, ['95', '95TH'], [], []))->toBe($result);
	})->with([['95TH*2', 'VALID'], ['9.95', 'VALID'], ['95.5+195', 'VALID'], ['95+1', 'VALID']]);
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

	it('removes a template again when an abbreviation is a reserved word', function () {
		[$invalid] = reportit_test_import('f_avg', 'NULL');

		expect($invalid)->toBe(['NULL' => 'Reserved abbreviation']);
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

	it('asks Cacti for the realm of the given user', function () {
		$GLOBALS['__test_db_fetch_cell_prepared'] = fn ($sql, $params) => $params === [1, 7, 7, 1] ? '7' : '';

		expect(user_auth_realm(7, 1))->toBeTrue()
			->and(user_auth_realm(8, 1))->toBeFalse();
	});
});

/**
 * Answers the realm lookups as for a user with or without the ReportIt admin
 * realm, and any other single value query with $cell.
 */
function reportit_test_admin_realm(bool $admin, mixed $cell = ''): void {
	$GLOBALS['__test_db_fetch_cell_prepared'] = function ($sql, $params) use ($admin, $cell) {
		if (strpos($sql, 'user_auth_realm') !== false) {
			return ($admin && $params[1] === REPORTIT_USER_ADMIN) ? '1' : '';
		}

		return $cell;
	};
}

describe('the reports a user may act on', function () {
	it('keeps only the user\'s own reports for a user without the admin realm, binding every id', function () {
		$_SESSION['sess_user_id'] = 1;

		reportit_test_admin_realm(false);
		reportit_test_set_db_fetch_assoc_return([['id' => '3']]);

		expect(reportit_my_report_ids(['3', '4', '3', '0', 'x']))->toBe([3]);

		$call = $GLOBALS['__test_db_calls'][0];

		expect($call['sql'])->toContain('WHERE user_id = ?')
			->toContain('id IN (?,?)')
			->and($call['params'])->toBe([1, 3, 4]);

		reportit_test_set_db_fetch_assoc_return([]);
	});

	it('keeps none when the user owns none of them', function () {
		reportit_test_admin_realm(false);
		reportit_test_set_db_fetch_assoc_return(false);

		expect(reportit_my_report_ids(['4']))->toBe([]);

		reportit_test_set_db_fetch_assoc_return([]);
	});

	it('keeps every report for a user with the admin realm', function () {
		reportit_test_admin_realm(true);

		expect(reportit_my_report_ids(['3', '4']))->toBe([3, 4])
			->and($GLOBALS['__test_db_calls'])->toBe([]);
	});

	it('asks nothing when no report was selected', function () {
		reportit_test_admin_realm(false);

		expect(reportit_my_report_ids(['0', '']))->toBe([])
			->and($GLOBALS['__test_db_calls'])->toBe([]);
	});
});

describe('the owner a report is saved with', function () {
	beforeEach(function () {
		$_SESSION['sess_user_id'] = 1;
	});

	it('gives a new report to its creator, whatever owner was posted', function (bool $admin) {
		reportit_test_admin_realm($admin);

		expect(reportit_report_owner_to_save(0, '7'))->toBe(1);
	})->with(['without the admin realm' => false, 'with the admin realm' => true]);

	it('keeps a report with its owner for a user without the admin realm', function () {
		reportit_test_admin_realm(false);

		expect(reportit_report_owner_to_save(3, '7'))->toBe(1);
	});

	it('gives a report the posted owner for a user with the admin realm', function () {
		reportit_test_admin_realm(true);

		expect(reportit_report_owner_to_save(3, '7'))->toBe(7);
	});

	it('keeps the current owner when a user with the admin realm posts none', function (mixed $owner) {
		reportit_test_admin_realm(true, '5');

		expect(reportit_report_owner_to_save(3, $owner))->toBe(5);
	})->with(['none' => null, 'empty' => '', 'zero' => '0', 'not a number' => 'x']);
});

describe('the devices a user or a report may use', function () {
	beforeEach(function () {
		$this->auth_method = '1';
		$this->report      = ['user_id' => '5', 'graph_permission' => 'on'];

		$GLOBALS['__test_simple_perms']           = [4];
		$GLOBALS['__test_read_config_option']     = fn ($name) => ['auth_method' => $this->auth_method, 'graph_auth_method' => '1'][$name] ?? '';
		$GLOBALS['__test_db_fetch_row_prepared']  = fn ($sql, $params) => $this->report;
		$GLOBALS['__test_db_fetch_cell_prepared'] = function ($sql, $params) {
			if (strpos($sql, 'user_auth_realm') !== false) {
				return $params[0] === 6 && $params[1] === REPORTIT_USER_ADMIN ? '1' : '';
			}

			return in_array($params[0], [4, 5, 6], true) ? (string) $params[0] : '';
		};
	});

	afterEach(function () {
		$_SESSION['sess_user_id'] = 1;

		unset($GLOBALS['__test_simple_perms'], $GLOBALS['__test_read_config_option'], $GLOBALS['__test_db_fetch_row_prepared'], $GLOBALS['__test_db_fetch_cell_prepared']);
		reportit_test_set_db_fetch_assoc_return([]);
	});

	it('uses the graph permissions of the user', function () {
		expect(reportit_device_sql(4, 'dl'))->toBe('1 = 1')
			->and(reportit_device_sql(5, 'dl'))->toStartWith('(dl.host_id IN (SELECT h.id')->toContain("h.deleted = ''")->toContain('dl.host_id = 0')->toContain('user_id = 5')
			->and(reportit_device_sql(9, 'dl'))->toBe('1 = 0')
			->and(reportit_device_sql(0, 'dl'))->toBe('1 = 0');

		$this->auth_method = '0';

		expect(reportit_device_sql(5, 'dl'))->toBe('1 = 1');
	});

	it('uses the graph permissions of the report owner, unless a report manager turned that off', function (mixed $report, string $expected) {
		$this->report = $report;

		expect(reportit_report_device_sql(3, 'dl'))->toContain($expected);
	})->with([
		'on'                   => [['user_id' => '5', 'graph_permission' => 'on'], 'user_id = 5'],
		'off'                  => [['user_id' => '5', 'graph_permission' => ''], 'user_id = 5'],
		'on, report manager'   => [['user_id' => '6', 'graph_permission' => 'on'], 'user_id = 6'],
		'off, report manager'  => [['user_id' => '6', 'graph_permission' => ''], '1 = 1'],
		'an owner who is gone' => [['user_id' => '9', 'graph_permission' => ''], '1 = 0'],
		'no report'            => [[], '1 = 0'],
	]);

	it('saves the graph permission setting as off only by a report manager for a report manager', function (int $user, int $owner, bool $enabled, string $expected) {
		$_SESSION['sess_user_id'] = $user;

		expect(reportit_graph_permission_to_save($enabled, $owner))->toBe($expected);
	})->with([
		'turned off by a report manager, for a report manager' => [6, 6, false, ''],
		'turned off by a report manager, for another owner'    => [6, 5, false, 'on'],
		'turned off by the owner'                              => [5, 5, false, 'on'],
		'turned off by a user, for a report manager'           => [5, 6, false, 'on'],
		'left on by a report manager'                          => [6, 6, true, 'on'],
	]);

	it('returns the ids of the data items a run uses, none when they cannot be read', function () {
		reportit_test_set_db_fetch_assoc_return([['id' => '11'], ['id' => '12']]);

		expect(reportit_usable_data_items(3))->toBe([11, 12]);

		reportit_test_set_db_fetch_assoc_return(false);

		expect(reportit_usable_data_items(3))->toBe([]);
	});

	it('checks the data sources to add for the user and the owner', function () {
		reportit_test_set_db_fetch_assoc_return([['id' => '11']]);

		$GLOBALS['__test_db_calls'] = [];

		expect(reportit_addable_data_sources(3, ['11', '12', '11', 'x'], 6))->toBe([11]);

		$call = array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], 'data_local') !== false))[0];

		expect($call['params'])->toBe([11, 12])
			->and($call['sql'])->toContain('user_id = 6')->toContain('user_id = 5')
			->and(reportit_addable_data_sources(3, ['x'], 6))->toBe([]);
	});

	it('names a data source only when the query for the user finds it', function () {
		$GLOBALS['__test_db_fetch_cell_prepared'] = fn ($sql, $params) => strpos($sql, 'name_cache') === false ? '5' : ($params === [11] ? 'Traffic' : '');

		expect(reportit_data_source_name(11, 5))->toBe('Traffic')
			->and(reportit_data_source_name(12, 5))->toBe('Restricted');
	});
});
