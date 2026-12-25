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
 * html_calc_syntax()
 * generates the links for the measurand configurator to add variables and existing interim results
 * to the calculation formula
 * @param int $measurand_id contains the id of the current measurand
 * @param int $template_id  contains the id of the template which contains the measurand
 *
 * @return string The rendered variable/interim-result link HTML.
 */
function html_calc_syntax($measurand_id, $template_id): string {
	global $rubrics;

	$rubrics[__('Variables', 'reportit')] = get_possible_variables($template_id);

	$dq_variables                                    = array_flip(get_possible_data_query_variables($template_id));
	$rubrics[__('Data Query Variables', 'reportit')] = $dq_variables;

	$interim_results                            = array_flip(get_interim_results($measurand_id, $template_id, false));
	$rubrics[__('Interim Results', 'reportit')] = $interim_results;

	$output = '';

	foreach ($rubrics as $key => $value) {
		$output .= "<div style='line-height: 1.5em;'><b>$key:</b></div><div style='line-height: 1.5em;'>";

		$measurand = false;

		foreach ($value as $name => $properties) {
			if ($key == 'Interim Results') {
				if ($measurand === false) {
					$measurand = $name;
				} else {
					$temp = str_replace($measurand, '', $name);

					if (strpos($temp, ':') !== 0 && strlen($name) !== 0) {
						$output .= '<br>';
						$measurand = $name;
					}
				}
			}

			$title  = "<div class='header'>" . (isset($properties['title']) ? $properties['title'] : $name) . '</div>';

			if (isset($properties['description'])) {
				$title .= "<div class='content preformatted'><br>"
					. __('Description: %s', $properties['description'], 'reportit') . '<br>'
					. __('Syntax:      %s', $properties['syntax'], 'reportit') . '<br>'
					. __('Parameters:  %s', $properties['params'], 'reportit') . '<br>'
					. __('Examples:    %s', $properties['examples'], 'reportit') . '</div>';
			}

			$output .= '<a id="' . $name . '" class="linkOverDark1 reportItHover reportitAddCalc" data-title="' . base64_encode($title) . '" data-calc-name="' . $name . '" style="cursor:pointer;">' . $name . '&nbsp;&nbsp;</a>';
		}

		$output .= '</div>';
	}

	return $output;
}

/**
 * Builds the form field definitions for a report's user-configurable
 * variables (using stored per-report values where set, falling back to
 * each variable's default), rendering either a stepped drop-down or a
 * free-text box per the variable's configured input type. Called when
 * rendering the report run/edit form's variable inputs.
 *
 * @param int $report_id   The report id whose stored variable values (if
 *                         any) should be used.
 * @param int $template_id The report's template id, whose variable
 *                         definitions are used.
 *
 * @return array|false The form field definitions array, or false if
 *                     the template defines no variables.
 */
function html_report_variables(int $report_id, int $template_id): array|false {
	// Define some variables
	$array           = [];
	$form_array_vars = [];
	$input_types     = [1 => 'drop_array', 2 => 'textbox'];

	// Load the possible variables
	$variables = db_fetch_assoc_prepared('SELECT a.*, b.value
		FROM plugin_reportit_variables AS a
	    LEFT JOIN plugin_reportit_rvars AS b
	    ON a.id = b.variable_id
		AND report_id = ?
	    WHERE a.template_id = ?',
		[$report_id, $template_id]);

	if (count($variables) == 0) {
		$variables = db_fetch_assoc_prepared('SELECT *
			FROM plugin_reportit_variables
			WHERE template_id = ?',
			[$template_id]);
	}

	// Exit if there are no variables necessary for using this template
	if (count($variables) == 0) {
		return false;
	}

	// Put the headerline in
	$header = [
		'friendly_name' => __('Variables', 'reportit'),
		'method'        => 'spacer'
	];

	$form_array_vars['report_var_header'] =  $header;

	// Start with a transformation
	foreach ($variables as $v) {
		$value	  = (isset($v['value']) ? $v['value'] : $v['default_value']);
		$method  = $input_types[$v['input_type']];
		$index 	 = 'var_' . $v['id'];

		if ($method == 'drop_array') {
			$i     = 0;
			$array = [];

			$a = $v['min_value'];
			$b = $v['max_value'];
			$c = $v['stepping'];

			for ($i = $a; $i <= $b; $i += $c) {
				$array[] = strval($i);
			}

			$var = [
				'friendly_name' => ($v['name']),
				'method'        => $method,
				'description'   => html_escape($v['description']),
				'value'         => array_search($value, $array, true),
				'array'         => $array
			];

			$form_array_vars[$index] = $var;
		} else {
			$var = [
				'friendly_name' => $v['name'],
				'method'        => $method,
				'description'   => html_escape($v['description']),
				'max_length'    => 10,
				'value'         => $value,
				'default'       => $v['default_value']
			];

			$form_array_vars[$index] = $var;
		}
	}

	return $form_array_vars;
}

/**
 * This function creates the necessary HTML output for several input boxes
 * displayed in the report template editor, which will be used to define
 * an alias for every internal data source item.
 * @param int $template_id      - report template id, if available (new template => 0)
 * @param int $data_template_id - internal Cacti id of the used data template
 *
 * @return array The form field definitions for each data source item alias.
 */
function html_template_ds_alias($template_id, $data_template_id): array {
	$form_array_alias  = [];
	$data_source_items = [];

	// load information about defined data sources of that data template
	$data_source_items = db_fetch_assoc_prepared('SELECT a.id, a.data_source_name,
		b.data_source_alias, b.id AS enabled
		FROM data_template_rrd as a
		LEFT JOIN (
			SELECT *
			FROM plugin_reportit_data_source_items
			WHERE template_id = ?
		) AS b
		ON a.data_source_name = b.data_source_name
		WHERE a.local_data_id = 0
		AND a.data_template_id = ?',
		[$template_id, $data_template_id]);

	// create the necessary input field for defining the alias
	if (cacti_sizeof($data_source_items)) {
		foreach ($data_source_items as $data_source_item) {
			$item = [
				'friendly_name' => __('Enable [%s]', $data_source_item['data_source_name'], 'reportit'),
				'description'   => __('Activate data source item \'%s\' for the calculation process.', $data_source_item['data_source_name'], 'reportit'),
				'method'        => 'checkbox',
				'default'       => 'on',
				'value'         => ($data_source_item['enabled'] == true) ? 'on' : 'off'
			];

			$form_array_alias['ds_enabled__' . $data_source_item['id']] = $item;

			$var = [
				'friendly_name' => __('Data Source Alias', 'reportit'),
				'description'   => __('Optional: You can define an alias which should be displayed instead of the internal data source name \'%s\' in the reports.', $data_source_item['data_source_name'], 'reportit'),
				'method'        => 'textbox',
				'max_length'    => '25',
				'default'       => '',
				'value'         => ($data_source_item['data_source_alias'] !== null) ? stripslashes($data_source_item['data_source_alias']) : '',
			];

			$form_array_alias['ds_alias__' . $data_source_item['id']] = $var;
		}
	}

	// add the alias for the group of separate measurands
	$separate_group_alias = db_fetch_cell_prepared('SELECT data_source_alias
		FROM plugin_reportit_data_source_items
		WHERE id = 0
		AND template_id = ?',
		[$template_id]);

	$var = [
		'friendly_name' => __('Separate Group Title [overall]', 'reportit'),
		'description'   => __('Optional: You can define an group name which should be displayed as the title for all separate measurands within the reports.', 'reportit'),
		'method'        => 'textbox',
		'max_length'    => '25',
		'default'       => '',
		'value'         => ($separate_group_alias !== null) ? stripslashes($separate_group_alias) : '',
	];

	$form_array_alias['ds_alias__0'] = $var;

	return $form_array_alias;
}

/**
 * Renders one of two Font Awesome icons based on a boolean-ish 'on'/
 * other value, with the corresponding tooltip title. Called from
 * html_lock_icon()/html_check_icon() and other status-icon renderers.
 *
 * @param string $value     The value to test ('on' selects the 'on'
 *                          icon).
 * @param string $class_on  The Font Awesome class to use when $value is
 *                          'on'.
 * @param string $title_on  The tooltip title to use when $value is
 *                          'on'.
 * @param string $class_off The Font Awesome class to use otherwise.
 * @param string $title_off The tooltip title to use otherwise.
 *
 * @return string The rendered &lt;i&gt; icon HTML.
 */
function html_onoff_icon(string $value, string $class_on, string $title_on, string $class_off, string $title_off): string {
	return $value == 'on'
		? "<i class='fa $class_on' ria-hidden='true' title='$title_on'></i>"
		: "<i class='fa $class_off' ria-hidden='true' title='$title_off'></i>";
}

/**
 * Renders the link that removes one email recipient from a report. Cacti
 * refuses action=remove by GET, so the link carries core's cactiPostAction
 * class, which sends the URL's fields as a POST with the CSRF token. Called
 * from the email tab of report_edit().
 *
 * @param int $report_id    The report the recipient belongs to.
 * @param int $recipient_id The plugin_reportit_recipients id to remove.
 *
 * @return string The link HTML.
 */
function html_recipient_remove_link(int $report_id, int $recipient_id): string {
	$url = 'reportit.php?action=remove&id=' . $report_id . '&rec=' . $recipient_id;

	return '<a class="deletequery fa fa-times cactiPostAction" href="#" data-url="' . html_escape($url) . '"></a>';
}

/**
 * Renders a lock/unlock status icon. Called when displaying a
 * template's locked/unlocked state.
 *
 * @param string $value     The value to test ('on' means locked).
 * @param string $title_on  The tooltip title when locked.
 * @param string $title_off The tooltip title when unlocked.
 *
 * @return string The rendered lock/unlock icon HTML.
 */
function html_lock_icon(string $value, string $title_on = 'Locked', string $title_off = 'Unlocked'): string {
	return html_onoff_icon($value, 'fa-lock', $title_on, 'fa-lock-open', $title_off);
}

/**
 * Renders a check/cross status icon. Called when displaying a simple
 * yes/no boolean field.
 *
 * @param string $value     The value to test ('on' means yes/checked).
 * @param string $title_on  The tooltip title when checked.
 * @param string $title_off The tooltip title when unchecked.
 *
 * @return string The rendered check/cross icon HTML.
 */
function html_check_icon(string $value, string $title_on = 'Yes', string $title_off = 'No'): string {
	return html_onoff_icon($value, 'fa-check deviceUp', $title_on, 'fa-times deviceDown', $title_off);
}

/**
 * Renders a data-sources status icon with an optional count suffix.
 * Called when displaying how many data source items are
 * enabled/associated with a template.
 *
 * @param array|int $values    The data source count, or an array whose
 *                             count will be used.
 * @param string    $title_on  The tooltip title to use.
 * @param string    $title_off The tooltip title to use when there are
 *                             no sources.
 *
 * @return string The rendered icon HTML, with a '(N)' count suffix
 *                when applicable.
 */
function html_sources_icon($values, string $title_on, string $title_off): string {
	if (is_array($values)) {
		$values = count($values);
	}

	$value_text = ($values == null ? '' : ' (' . $values . ')');
	$value_on   = ($values == null ? '' : 'on');

	return html_onoff_icon((string) $values, 'fa-plus', $title_off, 'fa-wrench', $title_on) . $value_text;
}
