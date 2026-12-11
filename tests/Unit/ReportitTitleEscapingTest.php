<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * Page titles and confirmation lists print report, template and data source
 * names that users store. The page files run their request handling when they
 * are included, so each test takes the statement that builds the output from
 * the page source, runs it with a stored name holding markup and quotes, and
 * checks that the name comes out escaped.
 */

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
	$result = eval($code);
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
		expect($html)->toStartWith("<a href='./reports.php?action=report_edit&id=7'>");
	});
});
