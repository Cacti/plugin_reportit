<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * The report template and variable forms post their fields under the names
 * of their draw_edit_form() arrays, and form_save() in templates.php has to
 * read the same names. templates.php runs its request handling when it is
 * included, so these tests take form_save() from the page source, post what
 * the forms post, and check what is saved.
 */

beforeAll(function () {
	$_SESSION['sess_user_id'] = 1;

	require_once __DIR__ . '/../../lib/funct_online.php';
	require_once __DIR__ . '/../../lib/funct_shared.php';
	require __DIR__ . '/../../include/global_forms.php';

	$GLOBALS['fields_template_edit'] = $fields_template_edit;

	if (!function_exists('reportit_test_templates_form_save')) {
		preg_match('/^function form_save\(\): void \{\n.*?^\}\n/ms', plugin_test_read_source('templates.php'), $matches);

		expect($matches)->toHaveCount(1, 'form_save() not found in templates.php');

		// runs form_save() as read from this plugin's own page source
		eval(str_replace('function form_save(', 'function reportit_test_templates_form_save(', $matches[0])); // NOSONAR
	}
});

beforeEach(function () {
	$GLOBALS['__test_db_calls']    = [];
	$GLOBALS['__test_sql_saves']   = [];
	$GLOBALS['__test_messages']    = [];
	$_SESSION['sess_error_fields'] = [];

	unset($_SESSION['sess_custom_error']);

	reportit_test_set_db_fetch_assoc_return([]);
});

afterEach(function () {
	$_POST = [];

	reportit_test_set_db_fetch_assoc_return([]);
});

/**
 * @param string $table The table name.
 *
 * @return array<int, array<string, mixed>> The rows saved to the table.
 */
function reportit_test_saved_rows(string $table): array {
	return array_values(array_map(function ($save) {
		return $save['row'];
	}, array_filter($GLOBALS['__test_sql_saves'], function ($save) use ($table) {
		return $save['table'] === $table;
	})));
}

it('saves a new report template from the fields its edit form posts', function () {
	global $fields_template_edit;

	$values = [
		'id'               => '0',
		'data_template_id' => '7',
		'name'             => 'Traffic (rfix)',
		'description'      => 'Traffic in and out',
		'version'          => '1.0',
		'author'           => 'admin',
		'enabled'          => 'on',
		'locked'           => 'on',
		'pre_filter'       => '',
		'export_folder'    => '',
	];

	// post every field the form draws, as a browser does, plus one data source
	$_POST = ['save_component_template' => '1', 'ds_enabled__0' => 'on'];

	foreach ($values as $field => $value) {
		expect($fields_template_edit)->toHaveKey($field);

		$_POST[$field] = $value;
	}

	$_POST['ds_enabled__11'] = 'on';
	$_POST['ds_alias__11']   = 'in';
	$_POST['ds_alias__0']    = '';

	reportit_test_set_db_fetch_assoc_return([['id' => '11', 'data_source_name' => 'traffic_in']]);

	reportit_test_templates_form_save();

	$templates = reportit_test_saved_rows('plugin_reportit_templates');

	expect($templates)->toHaveCount(1);
	expect($templates[0])->toMatchArray([
		'name'             => 'Traffic (rfix)',
		'description'      => 'Traffic in and out',
		'version'          => '1.0',
		'author'           => 'admin',
		'data_template_id' => '7',
		'enabled'          => 'on',
		'locked'           => 'on',
	]);

	$items = array_column(reportit_test_saved_rows('plugin_reportit_data_source_items'), 'data_source_name', 'id');

	expect($items)->toBe(['0' => 'overall', '11' => 'traffic_in']);
	expect(array_unique(array_column(reportit_test_saved_rows('plugin_reportit_data_source_items'), 'data_template_id')))->toBe(['7']);
});

it('saves a drop-down report variable from the fields its edit form posts', function () {
	$_POST = [
		'save_component_variable' => '1',
		'id'                      => '5',
		'template_id'             => '3',
		'name'                    => 'Threshold',
		'description'             => 'Upper limit',
		'max_value'               => '100',
		'min_value'               => '0',
		'default_value'           => '50',
		'input_type'              => '1',
		'stepping'                => '10',
	];

	reportit_test_templates_form_save();

	expect($_SESSION['sess_error_fields'])->toBe([]);

	$variables = reportit_test_saved_rows('plugin_reportit_variables');

	expect($variables)->toHaveCount(1);
	expect($variables[0])->toMatchArray(['name' => 'Threshold', 'default_value' => '50', 'input_type' => '1', 'stepping' => '10']);
});

it('rejects invalid dropdown bounds before calculating the step range', function (string $field, string $value) {
	$_POST = [
		'save_component_variable' => '1',
		'id'                      => '5',
		'template_id'             => '3',
		'name'                    => 'Threshold',
		'description'             => 'Upper limit',
		'max_value'               => '100',
		'min_value'               => '0',
		'default_value'           => '50',
		'input_type'              => '1',
		'stepping'                => '5',
	];
	$_POST[$field] = $value;

	reportit_test_templates_form_save();

	expect($_SESSION['sess_error_fields'])->toHaveKey($field);
	expect(reportit_test_saved_rows('plugin_reportit_variables'))->toBe([]);
})->with([['max_value', ''], ['min_value', 'invalid']]);

it('refuses a variable whose default is out of range and marks its field', function () {
	$_POST = [
		'save_component_variable' => '1',
		'id'                      => '5',
		'template_id'             => '3',
		'name'                    => 'Threshold',
		'description'             => 'Upper limit',
		'max_value'               => '100',
		'min_value'               => '0',
		'default_value'           => '150',
		'input_type'              => '2',
	];

	reportit_test_templates_form_save();

	expect($_SESSION['sess_error_fields'])->toHaveKey('default_value');
	expect(reportit_test_saved_rows('plugin_reportit_variables'))->toBe([]);
});

it('refuses a reserved word as the abbreviation of a metric, unless it is stored already', function (string $id, string $abbreviation, bool $refused) {
	require_once __DIR__ . '/../../lib/funct_validate.php';

	(function () {
		require __DIR__ . '/../../lib/const_measurands.php';

		foreach (get_defined_vars() as $name => $value) {
			$GLOBALS[$name] = $value;
		}
	})();

	$GLOBALS['type_specifier'] = [0 => 'None'];
	$GLOBALS['precision']      = [0 => 'None'];

	$GLOBALS['__test_db_fetch_cell_prepared'] = fn ($sql) => strpos($sql, 'COUNT(*)') !== false ? '0' : 'NAN';

	$_POST = [
		'save_component_measurand' => '1',
		'id'                       => $id,
		'template_id'              => '3',
		'name'                     => 'Average',
		'abbreviation'             => $abbreviation,
		'unit'                     => 'Bit',
		'calc_formula'             => 'f_avg',
		'cf'                       => '1',
		'rounding'                 => '0',
		'data_type'                => '0',
		'data_precision'           => '0',
	];

	reportit_test_templates_form_save();

	expect(isset($_SESSION['sess_error_fields']['abbreviation']))->toBe($refused)
		->and(reportit_test_saved_rows('plugin_reportit_measurands'))->toHaveCount($refused ? 0 : 1);

	unset($GLOBALS['__test_db_fetch_cell_prepared'], $_SESSION['reportit_measurand_post']);
})->with([
	'new, reserved'     => ['0', 'Null', true],
	'changed, reserved' => ['5', 'INF', true],
	'with a line break' => ['0', "AVG\n", true],
	'new, usual'        => ['0', 'AVG', false],
	'changed, usual'    => ['5', 'AVG', false],
	'stored, reserved'  => ['5', 'NAN', false],
	'a word of PHP'     => ['0', 'PRINT', false],
]);
