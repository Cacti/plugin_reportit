<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * Page titles, confirmation lists, table cells and the SpreadsheetML export
 * print report, template, variable and data source names that users store.
 * The page files run their request handling when they are included, so each
 * page test takes the statement that builds the output from the page source,
 * runs it with a stored name holding markup and quotes, and checks that the
 * name comes out escaped.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../lib/funct_export.php';
	require_once __DIR__ . '/../../lib/funct_html.php';
});

if (!function_exists('form_selectable_cell')) {
	/**
	 * Prints a table cell as Cacti core does: the contents unchanged.
	 *
	 * @param mixed $contents The cell contents.
	 * @param mixed $id       The row id.
	 *
	 * @return bool Always true.
	 */
	function form_selectable_cell($contents, $id): bool {
		print '<td>' . $contents . '</td>';

		return true;
	}
}

if (!function_exists('form_selectable_ecell')) {
	/**
	 * Prints a table cell as Cacti core does: the contents escaped.
	 *
	 * @param mixed $contents The cell contents.
	 * @param mixed $id       The row id.
	 *
	 * @return bool Always true.
	 */
	function form_selectable_ecell($contents, $id): bool {
		return form_selectable_cell(html_escape((string) $contents), $id);
	}
}

const REPORTIT_TEST_STORED_NAME = '<script>x</script>"q"';

/**
 * Returns the single statement of a page file that matches a pattern.
 *
 * @param string $file    The page file, relative to the plugin directory.
 * @param string $pattern A regular expression that matches the statement.
 *
 * @return string The matched statement.
 */
function reportit_test_page_statement(string $file, string $pattern): string {
	$count = preg_match_all($pattern, plugin_test_read_source($file), $matches);

	expect($count)->toBe(1, "expected one statement in $file matching $pattern");

	return $matches[0][0];
}

/**
 * Runs page code with the given variables and returns what it printed
 * followed by what it returned. The code is a statement taken from this
 * plugin's own page source, never request input.
 *
 * @param string $code The PHP code to run, without an opening tag.
 * @param array  $vars The variables the code reads, by name.
 *
 * @return string The printed output and the returned value.
 */
function reportit_test_run_page_code(string $code, array $vars): string {
	extract($vars);

	ob_start();
	// runs a statement read from this plugin's page source, not outside input
	$result = eval($code); // NOSONAR
	$output = ob_get_clean();

	return $output . (is_string($result) ? $result : '');
}

/**
 * Checks that the stored name appears only in escaped form.
 *
 * @param string $html The rendered output.
 *
 * @return void
 */
function reportit_test_expect_escaped_name(string $html): void {
	expect($html)
		->not->toContain('<script>')
		->not->toContain('"q"')
		->toContain(html_escape(REPORTIT_TEST_STORED_NAME));
}

describe('stored names in page titles', function () {
	it('escapes the template name and description in the variables title', function () {
		$statement = reportit_test_page_statement('templates.php', '/\$header_label = __(?:esc)?\(\'Variables \[ Template: %s - %s \]\'[^\n]*;/');

		$html = reportit_test_run_page_code($statement . ' return $header_label;', [
			'template' => ['name' => REPORTIT_TEST_STORED_NAME, 'description' => REPORTIT_TEST_STORED_NAME],
		]);

		reportit_test_expect_escaped_name($html);
	});

	it('escapes the template name and description in the metrics title', function () {
		$statement = reportit_test_page_statement('templates.php', '/\$header_label = __(?:esc)?\(\'Metrics \[ Template: %s - %s \]\'[^\n]*;/');

		$html = reportit_test_run_page_code($statement . ' return $header_label;', [
			'template' => ['name' => REPORTIT_TEST_STORED_NAME, 'description' => REPORTIT_TEST_STORED_NAME],
		]);

		reportit_test_expect_escaped_name($html);
	});

	it('escapes the data source alias in the report data source title', function () {
		$statement = reportit_test_page_statement('view.php', '/html_start_box\((__(?:esc)?\(\'Data Source: %s\', \$description, \'reportit\'\)),/');

		preg_match('/html_start_box\((.*?\'reportit\'\)),/', $statement, $title);

		$html = reportit_test_run_page_code('return ' . $title[1] . ';', [
			'description' => REPORTIT_TEST_STORED_NAME,
		]);

		reportit_test_expect_escaped_name($html);
	});

	it('escapes the data source name in the data source edit title', function () {
		$statement = reportit_test_page_statement('reportit.php', '/\$header_label = __(?:esc)?\(\'Data Source \[edit: %s\]\'[^\n]*;/');

		$html = reportit_test_run_page_code($statement . ' return $header_label;', [
			'rrdlist_data' => ['name_cache' => REPORTIT_TEST_STORED_NAME],
		]);

		reportit_test_expect_escaped_name($html);
	});
});

describe('stored names on confirmation pages', function () {
	it('escapes the reference data source name when copying data source settings', function () {
		$statement = reportit_test_page_statement('reportit.php', '/print \'<b><br>&#160\' \. [^\n]*\$rrd_settings\[0\]\[\'name_cache\'\][^\n]*;/');

		$html = reportit_test_run_page_code($statement, [
			'rrd_settings' => [['name_cache' => REPORTIT_TEST_STORED_NAME]],
		]);

		reportit_test_expect_escaped_name($html);
	});

	it('escapes the report names listed when deleting a template', function () {
		$statement = reportit_test_page_statement('templates.php', '/\$ds_list\[\$template_identifier\]\[\] = [^\n]*;/');

		$html = reportit_test_run_page_code($statement . ' return implode(\'\', $ds_list[$template_identifier]);', [
			'template_identifier' => 'template',
			'ds_list'             => ['template' => []],
			'template_reports'    => [['id' => 7, 'description' => REPORTIT_TEST_STORED_NAME]],
			'key'                 => 0,
		]);

		reportit_test_expect_escaped_name($html);
		expect($html)->toStartWith("<a href='reportit.php?action=report_edit&id=7'>");
		expect(is_file(__DIR__ . '/../../reportit.php'))->toBeTrue();
	});
});

describe('stored values in table cells', function () {
	it('escapes the data source subhead in the data source list', function () {
		$statement = reportit_test_page_statement('reportit.php', '/form_selectable_e?cell\(\$rrd\[\'description\'\], \$rrd\[\'id\'\]\);/');

		reportit_test_expect_escaped_name(reportit_test_run_page_code($statement, [
			'rrd' => ['id' => 1, 'description' => REPORTIT_TEST_STORED_NAME],
		]));
	});

	it('escapes the owner and template description in the report list', function () {
		foreach (['other_name\(\$ownerId\)', '\$report\[\'template_description\'\]'] as $value) {
			$statement = reportit_test_page_statement('view.php', '/form_selectable_e?cell\(' . $value . ', \$ownerId\);/');
			$statement = str_replace('other_name($ownerId)', 'REPORTIT_TEST_STORED_NAME', $statement);

			reportit_test_expect_escaped_name(reportit_test_run_page_code($statement, [
				'ownerId' => 1,
				'report'  => ['template_description' => REPORTIT_TEST_STORED_NAME],
			]));
		}
	});

	it('escapes the variable values in the variable list', function () {
		foreach (['max_value', 'min_value', 'default_value', 'stepping'] as $field) {
			$statement = reportit_test_page_statement('templates.php', '/form_selectable_e?cell\(\$variable\[\'' . $field . '\'\], \$variable\[\'id\'\]\);/');

			reportit_test_expect_escaped_name(reportit_test_run_page_code($statement, [
				'variable' => ['id' => 1, $field => REPORTIT_TEST_STORED_NAME],
			]));
		}
	});

	it('escapes the metric abbreviation, unit and formula in the metric list', function () {
		foreach (['abbreviation', 'unit', 'calc_formula'] as $field) {
			$statement = reportit_test_page_statement('templates.php', '/form_selectable_e?cell\(\$measurand\[\'' . $field . '\'\], \$measurand\[\'id\'\]\);/');

			reportit_test_expect_escaped_name(reportit_test_run_page_code($statement, [
				'measurand' => ['id' => 1, $field => REPORTIT_TEST_STORED_NAME],
			]));
		}
	});
});

describe('template fields in the import summary', function () {
	it('escapes the name, version, author, data template and description of an uploaded template', function () {
		// either quote style, as the PHP formatter rewrites them
		$row = reportit_test_page_statement('templates.php', '/print "<tr class=\'textArea\'>\s*<td>[^\n]*\$info->name.*?<td>[\'"];/s');
		$dt  = reportit_test_page_statement('templates.php', '/^\t+print [^"\n]*\$data_template->name[^"\n]*;$/m');
		$end = reportit_test_page_statement('templates.php', '/print [\'"]<\/td>\s*<td>[^\n]*\$info->description[^\n]*\s*<\/tr>[\'"];/');

		$name = htmlspecialchars(REPORTIT_TEST_STORED_NAME, ENT_XML1);
		$xml  = simplexml_load_string('<report_template><compatible>1</compatible><settings>' .
			"<name>$name</name><version>$name</version><author>$name</author><description>$name</description>" .
			"</settings><data_templates><data_template><id>1</id><name>$name</name></data_template></data_templates></report_template>");

		$html = reportit_test_run_page_code($row . ' ' . $end, [
			'info'            => $xml->settings,
			'report_template' => $xml,
		]);

		expect(substr_count($html, html_escape(REPORTIT_TEST_STORED_NAME)))->toBe(4);
		reportit_test_expect_escaped_name($html);

		reportit_test_expect_escaped_name(reportit_test_run_page_code($dt, [
			'data_template' => $xml->data_templates->data_template,
		]));
	});

	it('escapes the data template id of an uploaded template in its hidden input', function () {
		$statement = reportit_test_page_statement('templates.php', '/print "<input type=\'hidden\' name=\'tds\$report_count\'[^;]*;/');

		$name = htmlspecialchars(REPORTIT_TEST_STORED_NAME, ENT_XML1);
		$xml  = simplexml_load_string("<report_template><data_templates><data_template><id>$name</id></data_template></data_templates></report_template>");

		reportit_test_expect_escaped_name(reportit_test_run_page_code($statement, [
			'report_count'    => 0,
			'report_template' => $xml,
		]));
	});
});

describe('the export header in the XML export', function () {
	it('escapes the header and keeps the XML comment well formed', function () {
		$statement = reportit_test_page_statement('lib/funct_export.php', '/print [^\n]*<!--[^\n]*\$header[^\n]*;/');

		$xml = reportit_test_run_page_code($statement, [
			'header' => "Report --> \x01" . REPORTIT_TEST_STORED_NAME . ' ---',
		]);

		expect($xml)->not->toContain('<script>')->not->toContain('"q"');
		expect(substr_count($xml, '--'))->toBe(2);
		expect(simplexml_load_string($xml . '<cacti/>'))->not->toBeFalse();
	});
});

describe('stored names in the SpreadsheetML export', function () {
	it('escapes cell text as XML and keeps numbers numeric', function () {
		$cell = sml_cell('# Report title: ' . REPORTIT_TEST_STORED_NAME, true);

		expect($cell)
			->not->toContain('<script>')
			->not->toContain('"q"')
			->toContain('&lt;script&gt;x&lt;/script&gt;&quot;q&quot;')
			->toContain("ss:Type='String'");

		expect(sml_cell('42.5'))->toContain("ss:Type='Number'")->toContain('>42.5<');
		expect(simplexml_load_string('<Row xmlns:ss="urn:x">' . sml_cell("\x01" . REPORTIT_TEST_STORED_NAME) . '</Row>'))->not->toBeFalse();
	});

	it('escapes the report title in the worksheet name', function () {
		$statement = reportit_test_page_statement('lib/funct_export.php', '/print "\\\\t<Worksheet ss:Name=[^\n]*;/');

		$xml = reportit_test_run_page_code($statement, [
			'eol'         => '',
			'report_data' => ['description' => "it's " . REPORTIT_TEST_STORED_NAME],
		]);

		expect($xml)->not->toContain('<script>')->not->toContain("it's");
		expect(simplexml_load_string('<Workbook xmlns:ss="urn:x">' . $xml . '</Worksheet></Workbook>'))->not->toBeFalse();
	});
});

describe('stored variable descriptions on the report form', function () {
	afterEach(function () {
		$GLOBALS['__test_db_fetch_assoc_prepared'] = null;
	});

	it('escapes the description of drop-down and text box variables', function () {
		$GLOBALS['__test_db_fetch_assoc_prepared'] = fn () => [
			['id' => 1, 'input_type' => 1, 'name' => 'A', 'description' => REPORTIT_TEST_STORED_NAME, 'value' => '1', 'default_value' => '1', 'min_value' => '0', 'max_value' => '2', 'stepping' => '1'],
			['id' => 2, 'input_type' => 2, 'name' => 'B', 'description' => REPORTIT_TEST_STORED_NAME, 'value' => '1', 'default_value' => '1', 'min_value' => '0', 'max_value' => '2', 'stepping' => '1'],
		];

		$form = html_report_variables(1, 1);

		reportit_test_expect_escaped_name($form['var_1']['description']);
		reportit_test_expect_escaped_name($form['var_2']['description']);
	});
});

test('report run messages link to pages that exist', function () {
	$source = file_get_contents(dirname(__DIR__, 2) . '/poller_reportit.php');

	expect($source)->not->toContain('reports.php?action=')
		->and(substr_count($source, 'reportit.php?action=report_edit'))->toBe(2)
		->and(substr_count($source, 'reportit.php?action=rrdlist_edit'))->toBe(2)
		->and(file_exists(dirname(__DIR__, 2) . '/reportit.php'))->toBeTrue();
});
