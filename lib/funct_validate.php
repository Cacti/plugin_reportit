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

require_once(CACTI_PATH_LIBRARY . '/xml.php');

$error = false;

/**
 * PHP error handler used to capture the most recent error into a
 * global variable instead of letting it be displayed/logged normally.
 * Called by PHP as the registered error handler during operations
 * (e.g. XML parsing) where errors are inspected in code rather than
 * surfaced directly.
 *
 * @param int    $errno   The PHP error level.
 * @param string $errstr  The error message text.
 * @param string $errfile The file the error occurred in (unused; present
 *                        for error-handler signature compatibility).
 * @param int    $errline The line the error occurred on (unused; present
 *                        for error-handler signature compatibility).
 *
 * @return bool Always true, to suppress PHP's normal error handler for
 *              the captured error.
 *
 * @global array|false $error Set here to ['Number' => ..., 'Message' =>
 *                            ...] describing the captured error.
 */
function last_error($errno, $errstr, $errfile = '', $errline = 0): bool {
	global $error;

	$error = [
		'Number'  => $errno,
		'Message' => $errstr
	];

	return true;
}

/**
 * Validates a calculation formula's syntax by tokenizing it against
 * known valid signs/operators/functions/variables/numbers, checking for
 * balanced parentheses, leading/trailing operators, divide-by-zero
 * literals, and invalid token-adjacency combinations. Called from the
 * measurand/calculation editing UI before accepting a user-entered
 * formula.
 *
 * @param string $calc_formula              The formula text to
 *                                          validate.
 * @param array  $calc_intersizes           Valid "intersize" tokens
 *                                          (interval-size placeholders)
 *                                          usable in the formula.
 * @param array  $calc_var_names            Valid variable name tokens
 *                                          usable in the formula.
 * @param array  $calc_data_query_variables Valid data-query variable
 *                                          tokens usable in the
 *                                          formula.
 *
 * @return string 'VALID' if the formula passes all checks, otherwise a
 *                descriptive error message (optionally with inline HTML
 *                highlighting).
 *
 * @global array $calc_fct_names        Valid calculation function name
 *                                     tokens.
 * @global array $calc_fct_names_params Valid "function with params"
 *                                     tokens.
 * @global array $calc_fct_aliases      Valid function alias "with
 *                                     params" tokens.
 */
function validate_calc_formula(string $calc_formula, array $calc_intersizes, array $calc_var_names, array $calc_data_query_variables): string {
	global $calc_fct_names, $calc_fct_names_params, $calc_fct_aliases;

	$calc_formula = str_replace([' ', "\r\n", "\n"], '', $calc_formula);

	if ($calc_formula === '') {
		return 'Empty formula';
	}

	// Valid signs:
	$valids['intersizes']['S']   = $calc_intersizes;
	$valids['intersizes']['R']   = 'E';
	$valids['functions']['S']    = $calc_fct_names;
	$valids['functions']['R']    = 'E';
	$valids['fct_nwp']['S']      = $calc_fct_names_params;
	$valids['fct_nwp']['R']      = 'P';
	$valids['fct_awp']['S']      = $calc_fct_aliases;
	$valids['fct_awp']['R']      = 'P';

	$valids['variables']['S']    = $calc_var_names;
	$valids['variables']['R']    = 'E';

	$valids['dq_variables']['S'] = $calc_data_query_variables;
	$valids['dq_variables']['R'] = 'E';

	$valids['signs']['S']        = ['(', ')', '.', ','];
	$valids['signs']['R']        = ['L', 'R', '.', ','];
	$valids['operators']['S']    = ['+', '-', '*', '/'];
	$valids['operators']['R']    = ['+', '-', '*', '/'];
	$valids['numbers']['S']      = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0'];
	$valids['numbers']['R']      = 'N';

	// Invalid combinations of signs:
	$invalids = [
		'++', '+*', '+/', '--', '-*', '-/', '**', '*/', '/*', '//',
		'NE', 'EN',
		'LR', 'L*', 'L/', '.L', 'EL', 'NL',
		'RL', '+R', '-R', '*R', '/R', 'R.', 'RE', 'RN', 'RP',
		'EE', '..', ',,', '.,', 'L,', ',R'
	];

	// Sometime it's better and easier to work with whitelists
	$whitelist = [
		'P' => ['PL']
	];

	// Invalid divisions:
	$invaldiv = ['/0'];

	// Read the formula name by name, so that a name is always a whole allowed name
	$classes = reportit_formula_classes($calc_formula, $valids);

	if ($classes === false) {
		// name what is not allowed, if removing the allowed names leaves any
		$debug = $calc_formula;

		foreach ($valids as $array) {
			$debug = str_replace($array['S'], '', $debug);
		}

		return strlen($debug) != 0 ? 'Invalid characters: ' . html_escape($debug) : "Syntax error:  <span style='color:blue'>$calc_formula<span>";
	}

	// Check the number of parenthensis;
	if (substr_count($calc_formula, '(') != substr_count($calc_formula, ')')) {
		return "Missing parenthensis:  <span style='color:blue'>$calc_formula<span>";
	}

	// Check if the formula begins or ends with an operator
	if (in_array($calc_formula[0], $valids['operators']['S'], true)) {
		return 'Formula begins with an operator.';
	}

	if (in_array($calc_formula[strlen($calc_formula) - 1], $valids['operators']['S'], true)) {
		return 'Formula ends with an operator.';
	}

	// Search invalid divisions
	$debug = $calc_formula;

	foreach ($invaldiv as $div) {
		$position = strpos($debug, $div);

		if ($position !== false) {
			return "Division by zero: <span style='color:blue'>$calc_formula<span>";
		}
	}

	// Search invalid combinations of operators, functions and operands:
	$debug = $classes;

	// Blacklist
	foreach ($invalids as $invalid) {
		$position = strpos($debug, $invalid);

		if ($position !== false) {
			return "Syntax error:  <span style='color:blue'>$calc_formula<span>";
		}
	}

	// Whitelist
	foreach ($whitelist as $key => $valids) {
		$debug_w  = $debug;
		$position = strpos($debug_w, $key);

		while ($position !== false) {
			foreach ($valids as $valid) {
				if (substr($debug_w, $position, strlen($valid)) != $valid) {
					return "Syntax error w:  <span style='color:blue'>$calc_formula<span>";
				}
			}

			$debug_w  = substr($debug_w, $position + 1, strlen($debug_w));
			$position = strpos($debug_w, $key);
		}
	}

	// If no error occurs the formula seems to be valid
	return 'VALID';
}

/**
 * Reads a formula from left to right as a list of names, numbers and signs.
 *
 * A name is the longest allowed one at its position and has to end there.
 * Removing the allowed names one after the other is not the same, as the
 * text left around a removed name can form another allowed name.
 *
 * @param string $formula The formula, without spaces and line breaks.
 * @param array  $names   The allowed names, as keys.
 *
 * @return array|false A list of ['name', 'number' or 'sign', text], or false
 *                     when the formula holds anything else.
 */
function reportit_read_formula(string $formula, array $names): array|false {
	$longest = 0;

	foreach ($names as $name => $value) {
		$longest = max($longest, strlen((string) $name));
	}

	$tokens = [];
	$offset = 0;
	$end    = strlen($formula);

	while ($offset < $end) {
		$token = false;

		for ($length = min($longest, $end - $offset); $length > 0; $length--) {
			$name = substr($formula, $offset, $length);

			if (!isset($names[$name])) {
				continue;
			}

			$next = substr($formula, $offset + $length, 1);

			// a name that ends in a letter or digit must not run into another one
			if (preg_match('/\w$/', $name) && preg_match('/^[\w:]/', $next)) {
				continue;
			}

			// a name of digits only is not a part of a decimal number
			if (ctype_digit($name) && ($next === '.' || ($offset > 0 && $formula[$offset - 1] === '.'))) {
				continue;
			}

			$token = ['name', $name];

			break;
		}

		if ($token === false) {
			if (preg_match('/\G\d+(?![\w:])/', $formula, $match, 0, $offset)) {
				$token = ['number', $match[0]];
			} elseif (strpos('().,+-*/', $formula[$offset]) !== false) {
				$token = ['sign', $formula[$offset]];
			} else {
				return false;
			}
		}

		$tokens[] = $token;
		$offset += strlen($token[1]);
	}

	return $tokens;
}

/**
 * Returns the class letter of each name, number and sign of a formula.
 *
 * @param string $formula The formula, without spaces and line breaks.
 * @param array  $valids  The allowed names as 'S' and their class letter as
 *                        'R', per kind of name.
 *
 * @return string|false The class letters, or false when the formula holds
 *                      anything that is not allowed.
 */
function reportit_formula_classes(string $formula, array $valids): string|false {
	$names   = [];
	$classes = '';
	$signs   = ['(' => 'L', ')' => 'R'];

	foreach (['intersizes', 'functions', 'fct_nwp', 'fct_awp', 'variables', 'dq_variables'] as $kind) {
		foreach ($valids[$kind]['S'] as $name) {
			$names[$name] = $names[$name] ?? $valids[$kind]['R'];
		}
	}

	$tokens = reportit_read_formula($formula, $names);

	if ($tokens === false) {
		return false;
	}

	foreach ($tokens as [$kind, $text]) {
		if ($kind == 'name') {
			$classes .= $names[$text];
		} else {
			$classes .= $kind == 'number' ? 'N' : ($signs[$text] ?? $text);
		}
	}

	return $classes;
}

/**
 * Tells whether a metric name already has a meaning in a formula: the words
 * for a missing or infinite number in any case, and the variables of the
 * plugin in their own spelling. Such a name is not given to a new metric.
 *
 * @param string $name The metric name.
 *
 * @return bool Whether the name is reserved.
 */
function reportit_is_reserved_name(string $name): bool {
	return preg_match('/^(?:(?i:nan|inf|null)|maxValue|maxRRDValue|step|c\d+v)$/D', $name) === 1;
}

/**
 * The metric formulas of a template that the metric form would refuse.
 *
 * Formulas are calculated with eval(), so a formula that did not come
 * through the metric form, such as one in an imported template or one
 * saved by an older release, is checked before it is imported or run.
 * Every built-in variable is accepted, so a formula using maxValue stays
 * valid when its data template has no numeric maximum.
 *
 * @param int  $template_id The template.
 * @param bool $new         Whether the metrics are new and may not have a
 *                          reserved name. A stored metric keeps its name.
 *
 * @return array The reason each refused formula was refused, keyed by
 *               the metric abbreviation.
 *
 * @global array $calc_variables The built-in formula variables.
 */
function reportit_invalid_formulas(int $template_id, bool $new = false): array {
	global $calc_variables;

	$measurands = db_fetch_assoc_prepared('SELECT id, abbreviation, calc_formula
		FROM plugin_reportit_measurands
		WHERE template_id = ?
		ORDER BY id',
		[$template_id]);

	$own_variables = db_fetch_assoc_prepared('SELECT abbreviation
		FROM plugin_reportit_variables
		WHERE template_id = ?',
		[$template_id]);

	$variables    = array_merge(array_keys((array) $calc_variables), array_column((array) $own_variables, 'abbreviation'));
	$dq_variables = get_possible_data_query_variables($template_id);
	$invalid      = [];

	foreach ((array) $measurands as $measurand) {
		$formula = str_replace([' ', "\r\n", "\n"], '', (string) $measurand['calc_formula']);

		// abbreviations become formula tokens, so they take the metric form's rule too
		if (!preg_match('/^[a-zA-Z0-9]+$/D', (string) $measurand['abbreviation'])) {
			$result = 'Invalid abbreviation';
		} elseif ($new && reportit_is_reserved_name((string) $measurand['abbreviation'])) {
			$result = 'Reserved abbreviation';
		} elseif ($formula == '') {
			$result = 'Empty formula';
		} else {
			$result = validate_calc_formula($formula, get_interim_results((int) $measurand['id'], $template_id), $variables, $dq_variables);
		}

		if ($result != 'VALID') {
			$invalid[$measurand['abbreviation']] = $result;
		}
	}

	return $invalid;
}

/**
 * Renders a minimal page displaying a validation error message (inside
 * the standard header/footer chrome) and terminates the request. Called
 * from the various input_validate_input_*() helpers when a submitted
 * value fails validation.
 *
 * @param string $msg        The error message to display; defaults to
 *                           'Validation error' when empty.
 * @param bool   $top_header Reserved/declared for parity with other
 *                           validation helpers; not used to alter
 *                           behavior here.
 *
 * @return void This function calls exit() and never returns.
 */
function die_html_custom_error(string $msg = '', bool $top_header = false): void {
	$message = '';
	$message = ($msg == '') ? 'Validation error' : $msg;

	top_header();

	print "<table width='98%' align='center'>
		<tr>
			<td>
				$message
			</td>
		</tr>
	</table>";

	bottom_footer();
	exit;
}

/**
 * Validates that a value is present in an allow-list, terminating the
 * request with an error page if not (unless the value is empty and
 * explicitly marked as an allowed 'undefined' state). Called throughout
 * this plugin to validate request variables against known-good value
 * sets.
 *
 * @param mixed $value      The value to validate.
 * @param array $valid_list The list of allowed values.
 * @param bool  $undefined  Whether an empty/false $value should be
 *                          silently accepted.
 * @param bool  $header     Passed through to die_html_custom_error() if
 *                          validation fails.
 *
 * @return void
 */
function input_validate_input_whitelist($value, array $valid_list, bool $undefined = false, bool $header = true): void {
	if ($value == false && $undefined == true) {
		return;
	}

	if (!in_array($value, $valid_list, true)) {
		die_html_custom_error('', $header);
	}
}

/**
 * Validates that a value is NOT present in a deny-list, terminating the
 * request with an error page if it is (unless the value is empty and
 * explicitly marked as an allowed 'undefined' state). Called throughout
 * this plugin to reject known-bad request variable values.
 *
 * @param mixed $value      The value to validate.
 * @param array $black_list The list of disallowed values.
 * @param bool  $undefined  Whether an empty/false $value should be
 *                          silently accepted.
 * @param bool  $header     Passed through to die_html_custom_error() if
 *                          validation fails.
 *
 * @return void
 */
function input_validate_input_blacklist($value, array $black_list, bool $undefined = false, bool $header = true): void {
	if ($value == false && $undefined == true) {
		return;
	}

	if (in_array($value, $black_list, true)) {
		die_html_custom_error('', $header);
	}
}

/**
 * Validates that a value exists as a key in a given array, terminating
 * the request with an error page if not (unless the value is empty and
 * explicitly marked as an allowed 'undefined' state). Called throughout
 * this plugin to validate request variables that should reference a
 * known map's keys (e.g. an id).
 *
 * @param mixed $value      The value to validate as a key.
 * @param array $valid_list The map whose keys are the allowed values.
 * @param bool  $undefined  Whether an empty/false $value should be
 *                          silently accepted.
 * @param bool  $header     Passed through to die_html_custom_error() if
 *                          validation fails.
 *
 * @return void
 */
function input_validate_input_key($value, array $valid_list, bool $undefined = false, bool $header = true): void {
	if ($value == false && $undefined == true) {
		return;
	}

	if (!array_key_exists($value, $valid_list)) {
		die_html_custom_error('', $header);
	}
}

/**
 * input_validate_input_limits()
 *
 * @param float $value       The input number that has to be checked
 * @param float $lower_limit First limiting value
 * @param float $upper_limit Second limiting value
 * @param bool  $inside      Returns an error if the value is outside the limits.
 *                           If 'false', function returns an error if value is inside the limits
 * @param bool  $header      show top_header_graph
 */
function input_validate_input_limits($value, $lower_limit, $upper_limit, $inside = true, $header = true): void {
	if ($inside) {
		if ($value < $lower_limit && $value > $upper_limit) {
			die_html_custom_error('', $header);
		}
	} elseif ($value > $lower_limit && $value < $upper_limit) {
		die_html_custom_error('', $header);
	}
}

/**
 * Validates one section (reportit/settings/variables/measurands/
 * data_source_items) of an uploaded template XML document is present
 * and well-formed, accumulating a canonical checksum string across all
 * validated sections and short-circuiting once any section fails.
 * Called from validate_xml_template() once per required section.
 *
 * @param SimpleXMLElement $xml_template Reference, the parsed XML template
 *                                       object being validated.
 * @param string           $section      The XML section name to validate.
 * @param bool             $valid        Reference, the running validity flag;
 *                                       cleared if this section is missing/
 *                                       malformed.
 * @param string           $checksum     Reference, the running checksum string,
 *                                       appended with this section's canonical
 *                                       XML text when valid.
 *
 * @return bool The (possibly newly cleared) $valid flag.
 */
function validate_xml_template_section(&$xml_template, string $section, bool &$valid, string &$checksum): bool {
	// print "validate_xml_template_section:start(xml_template, $section, $valid, $checksum)\n";
	if ($valid) {
		if (isset($xml_template->$section) && $xml_template->$section instanceof SimpleXMLElement) {
			$checksum .= xml_to_string($xml_template->$section, false);
		} else {
			$valid = false;
		}
	}

	// print "validate_xml_template_section:end  (xml_template, $section, $valid, $checksum)\n";
	return $valid;
}

/**
 * Validates an uploaded template XML document's overall structure
 * (requiring a single 'reportit' root element), temporarily strips out
 * its 'hash' field before computing section checksums (restoring it
 * afterward), and validates each of its required sections via
 * validate_xml_template_section(). Called from validate_uploaded_templates()
 * to check a parsed template before accepting it for import.
 *
 * @param SimpleXMLElement $xml_template Reference, the parsed XML template object
 *                                       to validate.
 * @param bool             $valid        Reference, set to false if the document or
 *                                       any required section is missing/
 *                                       malformed.
 * @param string           $checksum     Reference, accumulates the canonical
 *                                       checksum text across all validated
 *                                       sections.
 *
 * @return void
 */
function validate_xml_template(&$xml_template, bool &$valid, string &$checksum): void {
	// print "validate_xml_template:begin(xml_template, $valid, $checksum)\n";
	if (isset($xml_template->reportit)) {
		$count = 0;

		// Loop through the values of the first reportit element (there should be only one)
		foreach (($xml_template->reportit[0] ?? []) as $key => $value) {
			if ($key == 'hash') {
				// Lets do some magic and remove the hash, saving it for later
				$hash = $value;
				unset($xml_template->reportit[0]->{$key});

				break;
			}
			$count++;
		}
	} else {
		$valid = false;
	}

	validate_xml_template_section($xml_template, 'reportit', $valid, $checksum);
	validate_xml_template_section($xml_template, 'settings', $valid, $checksum);
	validate_xml_template_section($xml_template, 'variables', $valid, $checksum);
	validate_xml_template_section($xml_template, 'measurands', $valid, $checksum);
	validate_xml_template_section($xml_template, 'data_source_items', $valid, $checksum);

	if (isset($hash)) {
		$xml_template->reportit->hash = $hash;
	}
	// print "validate_xml_template:end  (report_template, $valid, $checksum)\n";
}

/**
 * Validates an uploaded report template file: checks for upload errors,
 * verifies the MIME type is XML, parses it, and validates its structure
 * via validate_xml_template(), storing the raw XML in the session for
 * the subsequent import confirmation step on success. Called from
 * template_wizard()'s 'import' step when a template file has been
 * submitted.
 *
 * @return bool True if the uploaded file was valid and stored in the
 *              session for import, false otherwise (with a session error
 *              message set describing the failure).
 */
function validate_uploaded_templates(): bool {
	// check file transfer if used
	if (isset($_FILES['file'])) {
		// check for errors first
		if ($_FILES['file']['error'] != 0) {
			switch ($_FILES['file']['error']) {
				case 1:
					session_custom_error_message('file', __('The file is to big.', 'reportit'), false);

					break;
				case 2:
					session_custom_error_message('file', __('The file is to big.', 'reportit'), false);

					break;
				case 3:
					session_custom_error_message('file', __('Incomplete file transfer.', 'reportit'), false);

					break;
				case 4:
					session_custom_error_message('file', __('No file uploaded.', 'reportit'), false);

					break;
				case 6:
					session_custom_error_message('file', __('Temporary folder missing.', 'reportit'), false);

					break;
				case 7:
					session_custom_error_message('file', __('Failed to write file to disk', 'reportit'), false);

					break;
				case 8:
					session_custom_error_message('file', __('File upload stopped by extension', 'reportit'), false);

					break;
			}

			if (is_error_message()) {
				return false;
			}
		}

		// check mine type of the uploaded file
		if ($_FILES['file']['type'] != 'text/xml') {
			session_custom_error_message('file', __('Invalid file extension.', 'reportit'), false);

			return false;
		}

		$template_data = file_get_contents($_FILES['file']['tmp_name']);
	} else {
		session_custom_error_message('file', __('No file uploaded.', 'reportit'), false);

		return false;
	}

	// try to parse the report template
	$xmldata    = simplexml_load_string((string) $template_data);
	$checksum   = '';
	$valid      = true;
	$hash       = false;
	$compatible = false;

	if (!($xmldata instanceof SimpleXMLElement)) {
		session_custom_error_message('file', __('Unable to parse template file.', 'reportit'));
	} else {
		// generate a hash to check the data structure and to find changes
		$report_count = 0;

		foreach ($xmldata as $report_template) {
			$report_count++;
			$valid             = true;
			$report_compatible = false;
			$checksum          = '';
			$hash              = (string)$report_template->reportit->hash;
			validate_xml_template($report_template, $valid, $checksum);

			if ($hash == false || $hash !== md5($checksum) || $valid === false) {
				print __('Checksum error with Template %s in XML file', $report_count, 'reportit') . PHP_EOL;
				session_custom_error_message('file', __('Checksum error with Template %s in XML file', $report_count, 'reportit'), false);

				return false;
			}

			// check dependences with existing data templates...
			$data_template_id   = (int) $report_template->settings->data_template_id;
			$template_ds_items  = $report_template->data_source_items[0];
			$template_ds_names  = [];

			foreach ($template_ds_items as $template_ds_item) {
				$template_ds_names[] = (string)$template_ds_item->data_source_name;
			}

			// the data template ids are local to the exporting system, so a
			// data template is found by the data sources the template uses
			$needed_ds_names = array_values(array_diff($template_ds_names, ['overall']));

			$ds_names = array_column((array) db_fetch_assoc_prepared('SELECT data_source_name
				FROM data_template_rrd
				WHERE local_data_id = 0
				AND data_template_id = ?',
				[$data_template_id]), 'data_source_name');

			if (cacti_sizeof($ds_names) && !cacti_sizeof(array_diff($needed_ds_names, $ds_names))) {
				$report_compatible = true;

				$data_templates = array_column((array) db_fetch_assoc_prepared('SELECT id, name
					FROM data_template
					WHERE id = ?',
					[$data_template_id]), 'name', 'id');
			} else {
				$data_templates = [];

				if (cacti_sizeof($needed_ds_names)) {
					$data_templates = array_column((array) db_fetch_assoc_prepared('SELECT a.id, b.name
						FROM (
							SELECT data_template_id AS id, COUNT(*) AS cnt
							FROM data_template_rrd
							WHERE local_data_id = 0
							AND data_source_name IN (' . implode(', ', array_fill(0, cacti_sizeof($needed_ds_names), '?')) . ')
							GROUP BY data_template_id
						) AS a
						INNER JOIN data_template AS b
						ON b.id = a.id
						WHERE a.cnt >= ?',
						array_merge($needed_ds_names, [cacti_sizeof($needed_ds_names)])), 'name', 'id');
				}

				if (cacti_sizeof($data_templates)) {
					$report_compatible = true;
				}
			}

			if ($report_compatible) {
				$tmp_node = $report_template->addChild('data_templates');

				foreach ((array) $data_templates as $id => $name) {
					$tmp_child = $tmp_node->addChild('data_template');
					$tmp_child->addChild('id',$id);
					$tmp_child->addChild('name',$name);
				}
				$report_template->compatible = true;
				$compatible                  = true;
			} else {
				$report_template->compatible = false;
			}
		}

		// save data in the user session
		if (!isset($_SESSION['sess_reportit'])) {
			$_SESSION['sess_reportit'] = [];
		}

		$xmlstring                                     = xml_to_string($xmldata);
		$_SESSION['sess_reportit']['report_templates'] = $xmlstring;
	}

	return $valid && $compatible;
}
