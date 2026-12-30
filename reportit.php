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
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | This code is designed, written, and maintained by the Cacti Group. See  |
 | about.php and/or the AUTHORS file for specific developer information.   |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

chdir(__DIR__ . '/../../');
require('include/auth.php');

require_once(CACTI_PATH_LIBRARY . '/reports.php');
require_once(CACTI_PATH_LIBRARY . '/poller.php');

if (!defined('REPORTIT_BASE_PATH')) {
	require_once(__DIR__ . '/setup.php');
	reportit_define_constants();
}

require_once(REPORTIT_BASE_PATH . '/include/global_arrays.php');
require_once(REPORTIT_BASE_PATH . '/lib/funct_online.php');
require_once(REPORTIT_BASE_PATH . '/lib/const_runtime.php');
require_once(REPORTIT_BASE_PATH . '/lib/const_reports.php');
require_once(REPORTIT_BASE_PATH . '/lib/const_rrdlist.php');
require_once(REPORTIT_BASE_PATH . '/lib/funct_validate.php');
require_once(REPORTIT_BASE_PATH . '/lib/funct_shared.php');
require_once(REPORTIT_BASE_PATH . '/lib/funct_html.php');
require_once(REPORTIT_BASE_PATH . '/lib/funct_reports.php');

set_default_action();

switch (get_request_var('action')) {
	case 'actions':
		form_actions();

		break;
	case 'report_edit':
		top_header();
		report_edit();
		bottom_footer();

		break;
	case 'rrdlist_edit':
		top_header();
		rrdlist_edit();
		bottom_footer();

		break;
	case 'report_add':
		top_header();
		report_wizard();
		bottom_footer();

		break;
	case 'recipient_add':
		$add_recipients = true;
	case 'save':
		form_save();

		break;
	case 'remove':
		remove_recipient();

		break;
	default:
		top_header();
		standard();
		bottom_footer();

		break;
}

/**
 * Renders the first step of the new-report wizard: a template-selection
 * form, listing only unlocked/enabled templates (raising an error and
 * redirecting away if none are available). Called from this script's
 * main request-dispatch switch when action=report_add.
 *
 * @return void
 */
function report_wizard(): void {
	$templates_list = [];
	$templates      = [];

	$templates_list = db_fetch_assoc("SELECT id, description
		FROM plugin_reportit_templates
		WHERE `locked` = '' AND `enabled` = 'on' ORDER BY description");

	$templates_locked = db_fetch_cell("SELECT count(id) as rower
		FROM plugin_reportit_templates
		WHERE NOT (`locked` = '' AND `enabled` = 'on') ORDER BY description");

	if (isset($_SESSION['reportit'])) {
		unset($_SESSION['reportit']);
	}

	form_start('reportit.php');

	html_start_box(__('New Report', 'reportit'), '60%', false, 3, 'center', '');

	if (cacti_sizeof($templates_list) == 0) {
		raise_message('no_unlocked', __('There are no unlocked and enabled report templates available (%s locked or disabled).', $templates_locked, 'reportit'), MESSAGE_LEVEL_ERROR);
		header('Location: reportit.php');
		exit;
	} else {
		$save_html = "<input class='cactiReturnTo' data-url='reportit.php' type='button' value='" . __esc('Cancel', 'reportit') . "'>&nbsp;<input type='submit' value='" . __esc('Continue', 'reportit') . "' title='" . __esc('Create a new report', 'reportit') . "'>";

		foreach ($templates_list as $tmp) {
			$templates[$tmp['id']] = $tmp['name'];
		}

		print "<tr class='even'>
			<td>
				<p>" . __('Choose a template this report should depend on.', 'reportit') . '</p>
			</td>
		<td>';

		form_dropdown('template', $templates, '', '', '', '', '');

		print '</td>
		</tr>';
	}

	print "<tr>
		<td class='saveRow' colspan='2'>
			<input type='hidden' name='action' value='report_edit'>
			$save_html
		</td>
	</tr>";

	html_end_box();

	form_end();
}

/**
 * Renders the Reports list's filter box (row-count selector and text
 * filter input) along with its supporting client-side JS handlers for
 * applying/clearing the filter. Called from standard() before
 * rendering the report list table.
 *
 * @return void
 *
 * @global array $item_rows Cacti's standard row-count option list,
 *                         used to populate the rows-per-page dropdown.
 */
function report_filter(): void {
	global $item_rows;

	html_start_box(__('Report Filters', 'reportit'), '100%', false, 3, 'center', 'reportit.php?action=report_add');
	?>
	<tr class='even'>
		<td>
			<form id='form_reports' action='reportit.php'>
				<table class='filterTable'>
					<tr>
						<td>
							<?php print __('Search', 'reportit'); ?>
						</td>
						<td>
							<input type='text' id='filter' size='25' value='<?php print html_escape_request_var('filter'); ?>'>
						</td>
						<td>
							<?php print __('Reports', 'reportit'); ?>
						</td>
						<td>
							<select id='rows'>
								<option value='-1'<?php print (get_request_var('rows') == '-1' ? ' selected>' : '>') . __('Default', 'reportit'); ?></option>
								<?php
								if (cacti_sizeof($item_rows)) {
									foreach ($item_rows as $key => $value) {
										print "<option value='" . $key . "'";

										if (get_request_var('rows') == $key) {
											print ' selected';
										} print '>' . $value . '</option>';
									}
								}
	?>
							</select>
						</td>
						<td>
							<span>
								<input type='submit' value='<?php print __esc_x('Button: use filter settings', 'Go', 'reportit'); ?>' id='refresh'>
								<input type='button' value='<?php print __esc_x('Button: reset filter settings', 'Clear', 'reportit'); ?>' id='clear'>
							</span>
						</td>
					</tr>
				</table>
			</form>
			<script type='text/javascript' <?php print plugin_reportit_csp_nonce(); ?>>

			function applyFilter() {
				strURL = 'reportit.php?filter='+
					escape($('#filter').val())+
					'&rows='+$('#rows').val()+
					'&page='+$('#page').val();
				loadUrl({ url: strURL });
			}

			function clearFilter() {
				strURL = 'reportit.php?clear=1';
				loadUrl({ url: strURL });
			}

			$(function() {
				$('#rows').change(function() {
					applyFilter();
				});

				$('#refresh').click(function() {
					applyFilter();
				});

				$('#clear').click(function() {
					clearFilter();
				});

				$('#form_reports').submit(function(event) {
					event.preventDefault();
					applyFilter();
				});
			});

			</script>
		</td>
	</tr>
	<?php

	html_end_box();
}

/**
 * Renders the main Reports list page: validates/stores this view's
 * filter request variables (rows, page, text filter, sort), renders
 * the filter box, then queries and displays a sortable/paginated table
 * of reports the current user is permitted to see, along with each
 * report's schedule/state info and the bulk-actions dropdown. Called
 * from this script's main request-dispatch switch as the default view.
 *
 * @return void
 *
 * @global array $report_actions             Map of drp_action value =>
 *                                          action label, used for the
 *                                          bulk-actions dropdown.
 * @global array $minutes                    Option list of minute
 *                                          values used in schedule
 *                                          displays.
 * @global array $report_states              Map of report state code
 *                                          => display label.
 * @global array $report_schedule_frequency  Map of schedule frequency
 *                                          code => display label.
 */
function standard(): void {
	global $report_actions, $minutes, $report_states, $report_schedule_frequency;

	$sched_types = reportit_schedule_types();

	$columns     = 0;
	$myId        = my_id();
	$myName      = my_name();
	$reportAdmin = re_admin();
	$tmz         = (read_config_option('reportit_show_tmz') == 'on') ? '(' . date('T') . ')' : '';
	$enable_tmz  = read_config_option('reportit_use_tmz');

	// ================= input validation and session storage =================
	$filters = [
		'rows' => [
			'filter'  => FILTER_VALIDATE_INT,
			'pageset' => true,
			'default' => '-1'
		],
		'page' => [
			'filter'  => FILTER_VALIDATE_INT,
			'default' => '1'
		],
		'filter' => [
			'filter'  => FILTER_CALLBACK,
			'pageset' => true,
			'default' => '',
			'options' => ['options' => 'sanitize_search_string']
		],
		'sort_column' => [
			'filter'  => FILTER_CALLBACK,
			'default' => 'name',
			'options' => ['options' => 'sanitize_search_string']
		],
		'sort_direction' => [
			'filter'  => FILTER_CALLBACK,
			'default' => 'ASC',
			'options' => ['options' => 'sanitize_search_string']
		],
		'owner' => [
			'filter'  => FILTER_VALIDATE_INT,
			'default' => '-1'
		],
		'template' => [
			'filter'  => FILTER_VALIDATE_INT,
			'default' => '-1'
		],
	];

	validate_store_request_vars($filters, 'sess_reportit_reports');
	// ================= Input validation =================

	if ($reportAdmin) {
		// fetch user names
		$ownerlist = db_fetch_assoc('SELECT DISTINCT a.user_id as id, c.username
			FROM plugin_reportit_reports AS a
			LEFT JOIN plugin_reportit_templates AS b
			ON b.id = a.template_id
			LEFT JOIN user_auth AS c
			ON c.id = a.user_id
			ORDER BY c.username');

		// fetch template list
		$sql = 'SELECT DISTINCT b.id, b.description
			FROM plugin_reportit_reports AS a
			INNER JOIN plugin_reportit_templates AS b
			ON b.id = a.template_id';

		if (get_request_var('owner') !== '-1' && !isempty_request_var('owner')) {
			$sql .= ' WHERE a.user_id = ' . get_filter_request_var('owner') . ' ORDER BY b.description';
			$templatelist = db_fetch_assoc($sql);

			if (cacti_sizeof($templatelist) > 0) {
				foreach ($templatelist as $template) {
					if ($template['id'] == get_request_var('template')) {
						$a = 1;

						break;
					}
				}

				if (!isset($a)) {
					get_request_var('template', '-1');
				}
			}
		} else {
			$templatelist = db_fetch_assoc($sql);
		}
	}

	// form the 'where' clause for our main sql query
	$sql_where  = '';
	$sql_params = [];

	if (get_request_var('filter') != '') {
		$sql_where .= ($sql_where != '' ? ' AND ' : 'WHERE ') . 'a.name LIKE ?';
		$sql_params[] = '%' . get_request_var('filter') . '%';
	}

	// check admin's filter settings
	if ($reportAdmin) {
		if (get_request_var('owner') == '-1') {
			// filter nothing
		} elseif (!isempty_request_var('owner')) {
			// show only data items of selected report owner
			$sql_where .= ($sql_where != '' ? ' AND ' : 'WHERE ') . 'a.user_id = ?';
			$sql_params[] = get_filter_request_var('owner');
		}

		if (get_request_var('template') == '-1') {
			// filter nothing
		} elseif (!isempty_request_var('template')) {
			// show only data items of selected template
			$sql_where .= ($sql_where != '' ? ' AND ' : 'WHERE ') . 'a.template_id = ?';
			$sql_params[] = get_filter_request_var('template');
		}
	} else {
		// filter for user
		$sql_where .= ($sql_where != '' ? ' AND ' : 'WHERE ') . 'a.user_id = ?';
		$sql_params[] = (int) $myId;
	}

	if (get_request_var('rows') == '-1') {
		$rows = read_config_option('num_rows_table');
	} else {
		$rows = get_request_var('rows');
	}

	$total_rows  = db_fetch_cell_prepared("SELECT COUNT(a.id) FROM plugin_reportit_reports AS a $sql_where", $sql_params);

	// only a listed column sorts the reports, the request never becomes SQL
	$sort_columns = [
		'name'         => 'a.name',
		'frequency'    => 'a.sched_type',
		'state'        => 'a.state',
		'next_start'   => 'a.next_start',
		'last_started' => 'a.last_started',
		'last_runtime' => 'a.last_runtime',
		'public'       => 'a.public',
		'enabled'      => 'a.enabled',
		'ds_cnt'       => 'c.ds_cnt',
	];

	$sort_column    = $sort_columns[get_request_var('sort_column')] ?? 'a.name';
	$sort_direction = strtoupper((string) get_request_var('sort_direction')) == 'DESC' ? 'DESC' : 'ASC';

	$report_list = db_fetch_assoc_prepared('SELECT a.*, b.description AS template_description, c.ds_cnt, d.username, b.locked
		FROM plugin_reportit_reports AS a
		LEFT JOIN plugin_reportit_templates AS b
		ON b.id = a.template_id
		LEFT JOIN
		(SELECT report_id, count(*) as ds_cnt FROM `plugin_reportit_data_items` GROUP BY report_id) AS c
		ON c.report_id = a.id
		LEFT JOIN user_auth AS d
		ON d.id = a.user_id ' . $sql_where .
		" ORDER BY $sort_column $sort_direction" .
		' LIMIT ' . ($rows * (get_request_var('page') - 1)) . ',' . $rows,
		$sql_params);

	$desc_array = [
		'name' => [
			'display' => __('Name', 'reportit'),
			'sort'    => 'ASC',
		],
		'nosort0' => [
			'display' => __('Period %s From - To', $tmz, 'reportit')
		],
		'frequency' => [
			'display' => __('Schedule', 'reportit'),
			'sort'    => 'ASC'
		],
		'state' => [
			'display' => __('State', 'reportit'),
			'sort'    => 'ASC',
		],
		'next_start' => [
			'display' => __('Next Start %s', $tmz, 'reportit'),
			'align'   => 'right',
			'sort'    => 'ASC',
		],
		'last_started' => [
			'display' => __('Last Started %s', $tmz, 'reportit'),
			'align'   => 'right',
			'sort'    => 'ASC',
		],
		'last_runtime' => [
			'display' => __('Last Runtime', 'reportit'),
			'align'   => 'right',
			'sort'    => 'ASC',
		],
		'public' => [
			'display' => __('Public', 'reportit'),
			'align'   => 'right',
			'sort'    => 'ASC',
		],
		'enabled' => [
			'display' => __('Enabled', 'reportit'),
			'align'   => 'right',
			'sort'    => 'ASC',
		],
		'ds_cnt' => [
			'display' => __('Data Sources', 'reportit'),
			'align'   => 'right',
			'sort'    => 'DESC',
		],
	];

	// start with HTML output
	report_filter();

	$nav = html_nav_bar('reportit.php?filter=' . rawurlencode(get_request_var('filter')), MAX_DISPLAY_PAGES, get_request_var('page'), $rows, $total_rows, sizeof($desc_array), __('Reports', 'reportit'), 'page', 'main');

	print $nav;

	form_start('reportit.php');

	html_start_box('', '100%', false, 3, 'center', '');

	html_header_sort_checkbox($desc_array, get_request_var('sort_column'), get_request_var('sort_direction'), false, 'reportit.php');

	if (cacti_sizeof($report_list)) {
		foreach ($report_list as $report) {
			$link = 'reportit.php?action=report_edit&id=' . $report['id'];

			form_alternate_row('line' . $report['id'], true);

			form_selectable_cell(filter_value($report['name'], get_request_var('filter'), $link), $report['id']);

			if ($report['sliding'] == 'on' && $report['last_started'] == '0000-00-00 00:00:00') {
				$dates = rp_get_timespan($report['preset_timespan'], $report['present'], $enable_tmz);
				form_selectable_cell(date(config_date_format(), strtotime($dates['start_date'])) . ' - ' . date(config_date_format(), strtotime($dates['end_date'])), $report['id']);
			} else {
				form_selectable_cell(($report['start_date'] == '0000-00-00' ? '00-00-0000' : date(config_date_format(), strtotime($report['start_date']))) . ' - ' . ($report['start_date'] == '0000-00-00' ? '00-00-0000' : date(config_date_format(), strtotime($report['end_date']))), $report['id']);
			}

			form_selectable_cell($sched_types[$report['sched_type']] ?? '', $report['id']);

			form_selectable_cell($report_states[$report['state']], $report['id']);

			form_selectable_cell($report['next_start'], $report['id'], '', 'right');

			if ($report['last_started'] == '0000-00-00 00:00:00') {
				form_selectable_cell(__('N/A', 'reportit'), $report['id'], '', 'right');
			} else {
				$link = "view.php?action=show_report&id={$report['id']}";

				form_selectable_cell(filter_value($report['last_started'], '', $link), $report['id'], '', 'right');
			}

			form_selectable_cell(sprintf('%0.2f sec', $report['last_runtime']), $report['id'], '', 'right');
			form_selectable_cell(html_check_icon($report['public']), $report['id'], '', 'right');
			form_selectable_cell(html_check_icon($report['enabled']), $report['id'], '', 'right');

			$link = "reportit.php?action=report_edit&tab=items&id={$report['id']}";

			print "<td class='right'><a class='linkEditMain href='$link'>" . html_sources_icon($report['ds_cnt'], __('Edit sources', 'reportit'), __('Add sources', 'reportit')) . '</a></td>';

			if (!$report['locked'] && $report['state'] < 1) {
				form_checkbox_cell(__esc('Select %s', $report['name'], 'reportit'), $report['id'], false, false);
			} else {
				print '<td class="right">' . html_lock_icon('on', __('Report has been locked', 'reportit')) . '</td>';
			}

			form_end_row();
		}
	} else {
		print "<tr><td colspan='10'><em>" . __('No reports', 'reportit') . '</em></td></tr>';
	}

	html_end_box(true);

	if ($total_rows > $rows) {
		print $nav;
	}

	draw_actions_dropdown($report_actions);

	form_end();
}

/**
 * Removes a single email recipient from a report (after verifying the
 * current user is authorized to edit that report) and redirects back
 * to the report's email tab. Called from this script's main
 * request-dispatch switch when action=remove_recipient.
 *
 * @return void
 */
function remove_recipient(): void {
	csrf_require_post();

	// ================= input validation =================
	get_filter_request_var('id');
	get_filter_request_var('rec');
	// ====================================================

	// ==================== Checkpoint ====================
	my_report(get_request_var('id'));
	// ====================================================

	db_execute_prepared('DELETE FROM plugin_reportit_recipients
		WHERE id = ?
		AND report_id = ?',
		[get_request_var('rec'), get_request_var('id')]);

	// a pending retry would mail the recipients it was queued with
	db_execute_prepared('UPDATE plugin_reportit_reports
		SET retry_count = 0, retry_time = 0
		WHERE id = ?',
		[get_request_var('id')]);

	header('Location: reportit.php?action=report_edit&id=' . get_request_var('id') . '&tab=email');
	exit;
}

/**
 * Top-level POST handler for the report edit form: validates access to
 * the target report, then, based on which sub-tab (general/presets/
 * admin/email/items) was submitted, persists the corresponding subset
 * of report configuration (metadata, timespan/schedule presets,
 * ownership/permissions, email recipients, or included RRD/graph
 * items). Called from this script's main request-dispatch switch when
 * action=save.
 *
 * @return void
 *
 * @global array $templates      Reserved/declared for use by included
 *                               form-rendering code; not set directly
 *                               here.
 * @global array $timespans      Reserved/declared for use by included
 *                               form-rendering code; not set directly
 *                               here.
 * @global array $frequency      Reserved/declared for use by included
 *                               form-rendering code; not set directly
 *                               here.
 * @global mixed $timezone       Reserved/declared for use by included
 *                               form-rendering code; not set directly
 *                               here.
 * @global mixed $shifttime      Reserved/declared for use by included
 *                               form-rendering code; not set directly
 *                               here.
 * @global mixed $shifttime2     Reserved/declared for use by included
 *                               form-rendering code; not set directly
 *                               here.
 * @global mixed $weekday        Reserved/declared for use by included
 *                               form-rendering code; not set directly
 *                               here.
 * @global mixed $format         Reserved/declared for use by included
 *                               form-rendering code; not set directly
 *                               here.
 * @global array $add_recipients Reserved/declared for use by included
 *                               form-rendering code; not set directly
 *                               here.
 */
function form_save(): void {
	global $templates, $timespans, $frequency, $timezone, $shifttime, $shifttime2, $weekday, $format, $add_recipients;

	global $timezone, $shifttime, $shifttime2, $weekday;

	csrf_require_post();

	$owner = [];
	$post  = $_POST;

	$sql = 'SELECT DISTINCT a.id, a.username as name FROM user_auth AS a
		INNER JOIN user_auth_realm AS b
		ON a.id = b.user_id WHERE (b.realm_id = ' . REPORTIT_USER_OWNER . ' OR b.realm_id = ' . REPORTIT_USER_VIEWER . ')
		ORDER BY username';

	$owner = db_custom_fetch_assoc($sql, 'id', false);

	// ================= Input Validation =================
	get_filter_request_var('tab', FILTER_VALIDATE_REGEXP, ['options' => ['regexp' => '/^(general|presets|admin|email|items)$/']]);
	get_filter_request_var('id');
	get_filter_request_var('template_id');
	get_filter_request_var('site_id');
	get_filter_request_var('host_template_id');
	get_filter_request_var('id');
	get_filter_request_var('owner');

	// item specific validation
	get_filter_request_var('report_id');
	get_filter_request_var('timezone');
	get_filter_request_var('start_time');
	get_filter_request_var('end_time');
	get_filter_request_var('start_day');
	get_filter_request_var('end_day');
	// ====================================================

	if (!isset($post['tab'])) {
		$post['tab'] = 'general';
	}

	// stop if user is not authorised to save a report config; only the
	// general settings create a report, every other tab needs an existing one
	$checked_id = (int) ($post['tab'] == 'items' ? ($post['report_id'] ?? 0) : ($post['id'] ?? 0));

	if ($checked_id == 0 && $post['tab'] != 'general' && $post['tab'] != 'admin') {
		die_html_custom_error(__('Permission denied', 'reportit'), true);
	}

	my_report($checked_id);

	// a data item is changed here, never added
	if ($post['tab'] == 'items' && !cacti_sizeof(reportit_get_data_item((int) ($post['id'] ?? 0), $checked_id))) {
		die_html_custom_error(__('Permission denied', 'reportit'), true);
	}

	if (!re_owner()) {
		die_html_custom_error(__('Not Authorized', 'reportit'), true); // this should normally done by Cacti itself
	}

	// check for the type of saving if it was sent through the email tab
	switch($post['tab']) {
		case 'presets':
			input_validate_input_blacklist($post['id'], [0]);

			if (isset($post['timezone'])) {
				input_validate_input_key($post['timezone'], $timezone, true);
			}

			input_validate_input_key($post['start_time'], $shifttime);
			input_validate_input_key($post['end_time'], $shifttime2);
			input_validate_input_key($post['start_day'], $weekday);
			input_validate_input_key($post['end_day'], $weekday);

			form_input_validate($post['subhead'], 'subhead', '' , true, 3);

			form_input_validate($post['data_source_filter'], 'data_source_filter', '', true, 3);

			break;
		case 'email':
			if (!$add_recipients) {
				form_input_validate($post['email_subject'], 'email_subject', '' ,false,3);
				form_input_validate($post['email_body'], 'email_body', '', false, 3);
				input_validate_input_key($post['email_format'], $format);
			} else {
				// if javascript is disabled
				form_input_validate($post['email_address'], 'email_address', '', false, 3);
			}

			break;
		case 'items':
			if (isset($post['save_component_rrdlist'])) {
				// ================= input validation =================
				locked((int) my_template($post['report_id']));
				// ====================================================

				// check start and end of shifttime
				$a = $post['start_time'];
				$b = $post['end_time'];

				if ($a == $b && $b == 0) {
					$b = count($shifttime);
				}

				// prepare data array
				$rrdlist_data['id']          = $post['id'];
				$rrdlist_data['report_id']   = $post['report_id'];
				$rrdlist_data['start_day']   = $weekday[$post['start_day']];
				$rrdlist_data['end_day']     = $weekday[$post['end_day']];
				$rrdlist_data['start_time']  = $shifttime[$post['start_time']];
				$rrdlist_data['end_time']    = $shifttime2[$post['end_time']];
				$rrdlist_data['description'] = $post['subhead'];

				if (isset($post['timezone'])) {
					$rrdlist_data['timezone'] = $timezone[$post['timezone']];
				}

				// save settings
				sql_save($rrdlist_data, 'plugin_reportit_data_items', ['id', 'report_id'], false);

				// return to list view
				raise_message(1);

				header('Location: reportit.php?action=report_edit&tab=items&id=' . $post['report_id']);
				exit;
			}

			break;
		default:
			if (isset($post['preset_timespan'])) {
				input_validate_input_key($post['preset_timespan'], $timespans, true);
			}

			// if template is locked we don't know if the variables have been changed
			locked($post['template_id']);

			form_input_validate($post['name'], 'name', '', false, 3);

			// validate start- and end date if sliding time should not be used
			if (!isset($post['sliding'])) {
				if (!preg_match('/^\d{4}\-\d{2}\-\d{2}$/', $post['start_date'])) {
					session_custom_error_message('start_date', 'Invalid date');
				}

				if (!preg_match('/^\d{4}\-\d{2}\-\d{2}$/', $post['end_date'])) {
					session_custom_error_message('end_date', 'Invalid date');
				}

				if (!is_error_message()) {
					[$ys, $ms, $ds] = array_map('intval', explode('-', $post['start_date']));
					[$ye, $me, $de] = array_map('intval', explode('-', $post['end_date']));

					if (!checkdate($ms, $ds, $ys)) {
						session_custom_error_message('start_date', 'Invalid date');
					}

					if (!checkdate($me, $de, $ye)) {
						session_custom_error_message('end_date', 'Invalid date');
					}

					if (($start_date = mktime(0,0,0,$ms,$ds,$ys)) > ($end_date = mktime(0,0,0,$me,$de,$ye)) || $ys > $ye || $ys > date('Y')) {
						session_custom_error_message('start_date', 'Start date lies ahead');
					}

					if (($end_date = mktime(0,0,0,$me,$de,$ye)) > time() || $ye > date('Y')) {
						session_custom_error_message('start_date', 'End date lies ahead');
					}
				}
			}
	}

	// return if validation failed
	if (is_error_message()) {
		header('Location: reportit.php?action=report_edit&id=' . $post['id'] . '&tab=' . $post['tab']);
		exit;
	}

	switch($post['tab']) {
		case 'presets':
			$rrdlist_data['id']         = $post['id'];
			$rrdlist_data['start_day']  = $weekday[$post['start_day']];
			$rrdlist_data['end_day']    = $weekday[$post['end_day']];
			$rrdlist_data['start_time'] = $shifttime[$post['start_time']];
			$rrdlist_data['end_time']   = $shifttime2[$post['end_time']];

			if (isset($post['timezone'])) {
				$rrdlist_data['timezone']      = $timezone[$post['timezone']];
			}

			if (isset($post['subhead'])) {
				$rrdlist_data['description']   = $post['subhead'];
			}

			$report_data['id']                 = $post['id'];
			$report_data['site_id']            = $post['site_id'];
			$report_data['host_template_id']   = $post['host_template_id'];
			$report_data['data_source_filter'] = $post['data_source_filter'];
			$report_data['autorrdlist']        = (isset($post['autorrdlist']) ? 'on' : '');

			// save settings
			sql_save($report_data, 'plugin_reportit_reports');
			sql_save($rrdlist_data, 'plugin_reportit_presets', 'id', false);

			break;
		case 'email':
			if (!$add_recipients) {
				$report_data['id']            = $post['id'];
				$report_data['notify_list']   = $post['notify_list'];
				$report_data['email_subject'] = $post['email_subject'];
				$report_data['email_body']    = $post['email_body'];
				$report_data['email_format']  = $post['email_format'];
				$report_data['email']         = $post['email'];
				$report_data['bcc']           = $post['bcc'];
				$report_data['retry_count']   = 0;
				$report_data['retry_time']    = 0;

				// save settings
				sql_save($report_data, 'plugin_reportit_reports');
			} else {
				$id = $post['id'];

				$addresses = [];

				if ($post['email_address'] != '' && strpos($post['email_address'], ';')) {
					$addresses   = explode(';', $post['email_address']);
				} elseif ($post['email_address'] != '' && strpos($post['email_address'], ',')) {
					$addresses   = explode(',', $post['email_address']);
				} else {
					$addresses[] = $post['email_address'];
				}

				$recipients = [];

				if ($post['email_recipient'] != '' && strpos($post['email_recipient'], ';')) {
					$recipients   = explode(';', $post['email_recipient']);
				} elseif ($post['email_recipient'] != '' && strpos($post['email_recipient'], ',')) {
					$recipients   = explode(',', $post['email_recipient']);
				} else {
					$recipients[] = $post['email_recipient'];
				}

				if (cacti_sizeof($addresses)) {
					foreach ($addresses as $key => $value) {
						$value = trim($value);

						if (!preg_match('/(^[0-9a-zA-Z]([-_.]?[0-9a-zA-Z])*@[0-9a-zA-Z]([-_.]?[0-9a-zA-Z])*\\.[a-zA-Z]{2,3}$)/', $value)) {
							cacti_log('WARNING: Unable to add email address "' . $value . '" to RIReport[' . $id . ']', false, 'REPORTIT');
							session_custom_error_message('email_address', 'Invalid email address');
						} else {
							if (array_key_exists($key, $recipients) && $recipients[$key][1] != '[') {
								$name = $recipients[$key];
							} else {
								$name = '';
							}

							db_execute_prepared('INSERT INTO plugin_reportit_recipients
								(report_id, email, name) VALUES (?,?,?)',
								[$id, $value, $name]);
						}
					}
				}

				// changed recipients get a fresh set of retries
				db_execute_prepared('UPDATE plugin_reportit_reports
					SET retry_count = 0, retry_time = 0
					WHERE id = ?',
					[$id]);
			}

			break;
		case 'items':
			// ================= input validation =================
			locked((int) my_template($post['report_id']));
			// ====================================================

			// check start and end of shifttime
			$a = $post['start_time'];
			$b = $post['end_time'];

			if ($a == $b && $b == 0) {
				$b = count($shifttime);
			}

			// prepare data array
			$rrdlist_data['id']           = $post['id'];
			$rrdlist_data['report_id']    = $post['report_id'];
			$rrdlist_data['start_day']    = $weekday[$post['start_day']];
			$rrdlist_data['end_day']      = $weekday[$post['end_day']];
			$rrdlist_data['start_time']   = $shifttime[$post['start_time']];
			$rrdlist_data['end_time']     = $shifttime2[$post['end_time']];
			$rrdlist_data['description']  = $post['subhead'];

			if (isset($post['timezone'])) {
				$rrdlist_data['timezone'] = $timezone[$post['timezone']];
			}

			// save settings
			sql_save($rrdlist_data, 'plugin_reportit_data_items', ['id', 'report_id'], false);

			// return to list view
			raise_message(1);

			break;
		default:
			$report_data['id']               = $post['id'];

			$report_data['user_id']          = reportit_report_owner_to_save((int) $post['id'], $post['owner'] ?? null);
			$report_data['name']             = $post['name'];
			$report_data['template_id']      = $post['template_id'];
			$report_data['public']           = (isset($post['public']) ? 'on' : '');

			$report_data['preset_timespan']  = isset($post['preset_timespan']) ? $timespans[$post['preset_timespan']] : '';

			$report_data['start_date']       = $post['start_date'];
			$report_data['end_date']         = $post['end_date'];

			$report_data['sliding']          = (isset($post['sliding']) ? 'on' : '');
			$report_data['present']          = (isset($post['present']) ? 'on' : '');

			$report_data['enabled']          = (isset($post['enabled']) ? 'on' : '');
			$report_data['autorrdlist']      = (isset($post['autorrdlist']) ? 'on' : '');
			$report_data['auto_email']       = (isset($post['auto_email']) ? 'on' : '');
			$report_data['graph_permission'] = reportit_graph_permission_to_save(isset($post['graph_permission']), $report_data['user_id']);

			$report_data = reportit_scheduler_augment_save($report_data, $post);

			$report_data['retry_count']      = 0;
			$report_data['retry_time']       = 0;

			// Now we've to keep our variables
			$vars     = [];
			$rvars    = [];
			$var_data = [];

			foreach ($post as $key => $value) {
				if (strstr($key, 'var_')) {
					$id        = substr($key, 4);
					$vars[$id] = $value;
				}
			}

			$rvars = db_fetch_assoc_prepared('SELECT a.*, b.id AS b_id, b.value
				FROM plugin_reportit_variables AS a
				LEFT JOIN plugin_reportit_rvars AS b
				ON a.id = b.variable_id
				AND report_id = ?
				WHERE a.template_id = ?',
				[$post['id'], $post['template_id']]);

			foreach ($rvars as $key => $v) {
				$value = $vars[$v['id']];

				if ($v['input_type'] == 1) {
					$i     = 0;
					$array = [];
					$a     = $v['min_value'];
					$b     = $v['max_value'];
					$c     = $v['stepping'];

					for ($i = $a; $i <= $b; $i += $c) {
						$array[] = $i;
					}

					$value = $array[$value];

					if ($value > $v['max_value'] || $value < $v['min_value']) {
						die_html_custom_error('', true);
					}
				} else {
					if ($value > $v['max_value'] || $value < $v['min_value']) {
						session_custom_error_message($v['name'], "{$v['name']} is out of range");

						break;
					}
				}

				// If there's no error we can go on
				$var_data[] = [
					'id'          => (($v['b_id'] != null) ? $v['b_id'] : 0),
					'template_id' => $post['template_id'],
					'report_id'   => $post['id'],
					'variable_id' => $v['id'],
					'value'       => $value
				];
			}

			// start saving process or return is_error_message()
			if (is_error_message()) {
				header('Location: reportit.php?action=report_edit&id=' . $post['id'] . '&tab=' . $post['tab']);

				exit;
			} else {
				// save report config
				$report_id = sql_save($report_data, 'plugin_reportit_reports');

				// save additional report variables
				foreach ($var_data as $data) {
					if ($post['id'] == 0) {
						$data['report_id'] = $report_id;
					}

					sql_save($data, 'plugin_reportit_rvars');
				}
			}
	}

	header('Location: reportit.php?action=report_edit&id=' . (isset($report_id) ? $report_id : $post['id']) . '&tab=' . $post['tab']);

	raise_message(1);
}

/**
 * Renders the tabbed report edit page (general/presets/admin/email/
 * items tabs) for a report the current user is authorized to edit,
 * defaulting to the 'general' tab. Called from this script's main
 * request-dispatch switch when action=report_edit.
 *
 * @return void
 *
 * @global array $templates            Available report templates,
 *                                     used to populate the general
 *                                     tab.
 * @global array $timespans            Timespan option list used by
 *                                     the presets tab.
 * @global array $graph_timespans      Graph timespan option list used
 *                                     by the presets tab.
 * @global array $frequency            Schedule frequency option list
 *                                     used by the presets tab.
 * @global array $tabs                  The tab definitions rendered
 *                                     at the top of the page.
 * @global mixed $weekday               Reserved/declared for use by
 *                                     included tab-rendering code; not
 *                                     set directly here.
 * @global mixed $timezone              Reserved/declared for use by
 *                                     included tab-rendering code; not
 *                                     set directly here.
 * @global mixed $shifttime             Reserved/declared for use by
 *                                     included tab-rendering code; not
 *                                     set directly here.
 * @global mixed $shifttime2            Reserved/declared for use by
 *                                     included tab-rendering code; not
 *                                     set directly here.
 * @global mixed $format                Reserved/declared for use by
 *                                     included tab-rendering code; not
 *                                     set directly here.
 * @global array $form_array_admin      Field definitions for the admin
 *                                     tab.
 * @global array $form_array_presets    Field definitions for the
 *                                     presets tab.
 * @global array $form_array_general    Field definitions for the
 *                                     general tab.
 * @global array $form_array_email      Field definitions for the email
 *                                     tab.
 * @global array $rrdlist_actions       Bulk-action definitions for the
 *                                     items tab's RRD list.
 * @global array $link_array            Reserved/declared for use by
 *                                     included tab-rendering code; not
 *                                     set directly here.
 * @global array $item_rows             Cacti's standard row-count
 *                                     option list, used on the items
 *                                     tab.
 */
function report_edit(): void {
	global $templates, $timespans, $graph_timespans, $frequency, $tabs;
	global $weekday, $timezone, $shifttime, $shifttime2, $format;
	global $form_array_admin, $form_array_presets, $form_array_general, $form_array_email;
	global $rrdlist_actions, $link_array, $item_rows;

	if (!isset_request_var('tab')) {
		set_request_var('tab', 'general');
	}

	// ================= input validation =================
	get_filter_request_var('tab', FILTER_VALIDATE_REGEXP, ['options' => ['regexp' => '/^(general|presets|admin|email|items)$/']]);
	get_filter_request_var('id');
	get_filter_request_var('template');
	// ====================================================

	// ==================== Checkpoint ====================
	my_report(get_request_var('id'));
	// ====================================================

	$report_recipients = [];
	$rrdlist_data      = [];

	// load config settings if it's not a new one
	if (!isempty_request_var('id')) {
		$report_data = db_fetch_row_prepared('SELECT *
			FROM plugin_reportit_reports
			WHERE id = ?',
			[get_request_var('id')]);

		$rrdlist_data = db_fetch_row_prepared('SELECT *
			FROM plugin_reportit_presets
			WHERE id = ?',
			[get_request_var('id')]);

		$report_recipients = db_fetch_assoc_prepared('SELECT *
			FROM plugin_reportit_recipients
			WHERE report_id = ?',
			[get_request_var('id')]);

		if (!is_array($report_data)) {
			$report_data = [];
		}

		if (!is_array($rrdlist_data)) {
			$rrdlist_data = [];
		}

		if (!is_array($report_recipients)) {
			$report_recipients = [];
		}

		$header_label = '[edit: ' . html_escape($report_data['name']) . ']';

		// update rrdlist_data
		if (cacti_sizeof($rrdlist_data)) {
			$rrdlist_data['timezone']   = array_search($rrdlist_data['timezone'],$timezone, true);
			$rrdlist_data['start_time'] = array_search($rrdlist_data['start_time'],$shifttime, true);
			$rrdlist_data['end_time']   = array_search($rrdlist_data['end_time'],$shifttime2, true);
			$rrdlist_data['start_day']  = array_search($rrdlist_data['start_day'],$weekday, true);
			$rrdlist_data['end_day']    = array_search($rrdlist_data['end_day'],$weekday, true);
		}

		// update report_data array for getting compatible to Cacti's drawing functions
		$report_data['preset_timespan'] = array_search($report_data['preset_timespan'], $timespans, true);

		// replace all binary settings to get compatible with Cacti's draw functions
		$rpm = [
			'public',
			'sliding',
			'present',
			'enabled',
			'autorrdlist',
			'subhead',
			'graph_permission',
			'auto_email',
			'email_compression',
			'autoexport_no_formatting'
		];

		foreach ($report_data as $key => $value) {
			if (in_array($key, $rpm, true)) {
				if ($value == 1) {
					$report_data[$key] = 'on';
				}
			}
		}

		// load values for host_template_filter
		$filter = db_fetch_cell_prepared('SELECT pre_filter
			FROM plugin_reportit_templates
			WHERE id = ?',
			[$report_data['template_id']]);

		$tmp = db_fetch_assoc_prepared('SELECT id, description
			FROM plugin_reportit_templates
			WHERE pre_filter = ?',
			[$filter]);
	} else {
		$header_label	          = '[new]';
		$report_data            = [];
		$report_data['user_id'] = my_id();
	}

	$id	                = (isset_request_var('id') ? get_request_var('id') : '0');
	$rrdlist_data['id'] = $id;

	if (isset_request_var('template')) {
		if (!isset($_SESSION['reportit']['template'])) {
			$_SESSION['reportit']['template'] = get_request_var('template');
		}
	}

	if (isset($report_data['template_id'])) {
		$template_id = $report_data['template_id'];
	} elseif (isset($_SESSION['reportit']['template'])) {
		$template_id = $_SESSION['reportit']['template'];
	} else {
		$template_id = 0;
	}

	// leave if base template is locked
	if ($template_id) {
		locked($template_id);
	}

	$report_data['template_id'] = $template_id;

	$report_data['template'] = db_fetch_cell_prepared('SELECT description
		FROM plugin_reportit_templates
		WHERE id = ?',
		[$template_id]);

	// start with HTML output
	if ($id != 0) {
		// remove the email tab if emailing is deactivated globally
		if (read_config_option('reportit_email') != 'on') {
			unset($tabs['email']);
		}
	} else {
		unset($tabs['presets']);
		unset($tabs['email']);
	}

	// draw the categories tabs on the top of the page
	$current_tab = get_request_var('tab');

	if (cacti_sizeof($tabs)) {
		$i = 0;

		// draw the tabs
		print "<div class='tabs'><nav><ul role='tablist'>";

		foreach ($tabs as $tab => $name) {
			print "<li class='subTab'><a class='tab" . ($tab == $current_tab ? " selected'" : "'") .
				" href='" . html_escape(CACTI_PATH_URL . 'plugins/reportit/reportit.php' .
				'?action=report_edit' .
				'&id=' . $id .
				'&tab=' . $tab) .
				"'>" . html_escape($name) . '</a></li>';
		}

		print '</ul></nav></div>';
	}

	if (get_request_var('tab') !== 'items') {
		form_start('reportit.php');
	}

	html_start_box(__('Report Configuration (%s) %s', $tabs[$current_tab], $header_label, 'reportit'), '100%', false, 3, 'center', '');

	switch(get_request_var('tab')) {
		case 'presets':
			draw_edit_form(
				[
					'config' => ['no_form_tag'=> true],
					'fields' => inject_form_variables($form_array_presets, $rrdlist_data, $report_data)
				]
			);

			break;
		case 'email':
			draw_edit_form(
				[
					'config' => ['no_form_tag'=> true],
					'fields' => inject_form_variables($form_array_email, $report_data)
				]
			);

			html_end_box();

			html_start_box('Individual Email Recipients', '100%', false, 3, 'center', '');

			$display_text = [
				'name'   => ['display' => __('Name', 'reportit'), 'width' => '50%'],
				'email'  => ['display' => __('Email', 'reportit')],
				'action' => ['display' => __('Action', 'reportit')]
			];

			html_header($display_text);

			if (cacti_sizeof($report_recipients)) {
				foreach ($report_recipients as $recipient) {
					form_alternate_row();
					print '<td>' . html_escape($recipient['name']) . '</td>';
					print '<td>' . html_escape($recipient['email']) . '</td>';
					print '<td class="right">';
					print html_recipient_remove_link((int) get_request_var('id'), (int) $recipient['id']) . '</td>';
					print '</tr>';
				}
			} else {
				print '<tr><td colspan="3"><em>' . __('No recipients found', 'reportit') . '</em></td></tr>';
			}

			break;
		case 'items':
			$subhead    = '';
			$enable_tmz = read_config_option('reportit_use_tmz');

			// ================= input validation and session storage =================
			$filters = [
				'rows' => [
					'filter'  => FILTER_VALIDATE_INT,
					'pageset' => true,
					'default' => '-1'
				],
				'page' => [
					'filter'  => FILTER_VALIDATE_INT,
					'default' => '1'
				],
				'filter' => [
					'filter'  => FILTER_CALLBACK,
					'pageset' => true,
					'default' => '',
					'options' => ['options' => 'sanitize_search_string']
				],
				'associated' => [
					'filter'  => FILTER_VALIDATE_REGEXP,
					'options' => ['options' => ['regexp' => '(true|false)']],
					'pageset' => true,
					'default' => 'true'
				],
				'sort_column' => [
					'filter'  => FILTER_CALLBACK,
					'default' => 'name_cache',
					'options' => ['options' => 'sanitize_search_string']
				],
				'sort_direction' => [
					'filter'  => FILTER_CALLBACK,
					'default' => 'ASC',
					'options' => ['options' => 'sanitize_search_string']
				],
			];

			validate_store_request_vars($filters, 'sess_reportit_rrdlist');
			// ================= input validation =================

			// ==================== checkpoint ====================
			my_report(get_filter_request_var('id'));
			locked((int) my_template(get_filter_request_var('id')));
			// ====================================================

			if (get_request_var('rows') == '-1') {
				$rows = read_config_option('num_rows_table');
			} else {
				$rows = get_request_var('rows');
			}

			$report_data = db_fetch_row_prepared('SELECT *
				FROM plugin_reportit_reports
				WHERE id = ?',
				[get_request_var('id')]);

			if (!is_array($report_data)) {
				$report_data = [];
			}

			$template_data = db_fetch_row_prepared('SELECT *
				FROM plugin_reportit_templates
				WHERE id = ?',
				[$report_data['template_id']]);

			if (!is_array($template_data)) {
				$template_data = [];
			}

			if (get_request_var('associated') != 'true') {
				$sql_where    = 'WHERE ri.report_id = ? AND dtd.data_template_id = ? AND dtd.local_data_id > 0';
				$sql_params[] = get_request_var('id');
				$sql_params[] = $template_data['data_template_id'];
			} else {
				$sql_where    = 'WHERE (ri.report_id = ? OR ri.report_id IS NULL) AND dtd.data_template_id = ? AND dtd.local_data_id > 0';
				$sql_params[] = get_request_var('id');
				$sql_params[] = $template_data['data_template_id'];
			}

			// first filter comes from the report
			if ($report_data['site_id'] > 0) {
				$sql_where .= ($sql_where != '' ? ' AND ' : 'WHERE ') . ' h.site_id = ?';
				$sql_params[] = $report_data['site_id'];
			}

			if ($report_data['host_template_id'] > 0) {
				$sql_where .= ($sql_where != '' ? ' AND ' : 'WHERE ') . ' h.host_template_id = ?';
				$sql_params[] = $report_data['host_template_id'];
			}

			// the names of data sources are shown and searched only on Devices the user may view
			$user_sql  = reportit_device_sql((int) my_id(), 'dl.host_id');
			$owner_sql = reportit_report_device_sql((int) get_request_var('id'), 'dl.host_id');

			if ($report_data['data_source_filter'] != '') {
				$sql_where .= ($sql_where != '' ? ' AND ' : 'WHERE ') . " (dtd.name_cache LIKE ? OR NOT ($user_sql))";
				$sql_params[] = '%' . $report_data['data_source_filter'] . '%';
			}

			// form the 'where' clause for our main sql query
			if (get_request_var('filter') != '') {
				$sql_where .= ($sql_where != '' ? ' AND ' : 'WHERE ') . " dtd.name_cache LIKE ? AND $user_sql";
				$sql_params[] = '%' . get_request_var('filter') . '%';
			}

			if (get_request_var('associated') != 'true') {
				$sql_where .= ($sql_where != '' ? ' AND ' : 'WHERE ') . ' ri.id IS NOT NULL';
			}

			// the data items of the report stay listed, others are offered if they may be added
			$sql_where .= " AND (ri.id IS NOT NULL OR ($user_sql AND $owner_sql))";

			$total_rows = db_fetch_cell_prepared("SELECT COUNT(dtd.id)
				FROM data_template_data AS dtd
				INNER JOIN data_local AS dl
				ON dtd.local_data_id = dl.id
				INNER JOIN host AS h
				ON h.id = dl.host_id
				LEFT JOIN plugin_reportit_data_items AS ri
				ON dtd.local_data_id = ri.id
				$sql_where",
				$sql_params);

			$sql_order = get_order_string();
			$sql_limit = ' LIMIT ' . ($rows * (get_request_var('page') - 1)) . ',' . $rows;

			$rrdlist = db_fetch_assoc_prepared("SELECT dtd.local_data_id AS id,
				IF($user_sql, dtd.name_cache, " . db_qstr(__('Restricted', 'reportit')) . ") AS name_cache,
				IF($owner_sql, 1, 0) AS usable,
				ri.id AS ri_id, ri.report_id, ri.description, ri.start_day, ri.end_day, ri.start_time, ri.end_time, ri.timezone
				FROM data_template_data AS dtd
				INNER JOIN data_local AS dl
				ON dtd.local_data_id = dl.id
				INNER JOIN host AS h
				ON h.id = dl.host_id
				LEFT JOIN plugin_reportit_data_items AS ri
				ON dtd.local_data_id = ri.id
				$sql_where
				$sql_order
				$sql_limit",
				$sql_params);

			// define subheader description
			$desc_array = [
				'name_cache' => [
					'display' => __('Data Source Name', 'reportit'),
					'sort'    => 'ASC',
					'align'   => 'left'
				],
				'id' => [
					'display' => __('ID', 'reportit'),
					'sort'    => 'ASC',
					'align'   => 'left'
				],
				'nosort0' => [
					'display' => __('Associated', 'reportit'),
					'align'   => 'left'
				],
				'description' => [
					'display' => __('Subhead', 'reportit'),
					'sort'    => 'ASC',
					'align'   => 'left'
				],
				'nosort1' => [
					'display' => __('Shifttime (From - To)', 'reportit')
				],
				'nosort2' => [
					'display' => __('Weekdays (From - To)', 'reportit')
				],
				'timezone' => [
					'display' => __('Time Zone', 'reportit'),
					'sort'    => 'ASC',
					'align'   => 'left'
				],
			];

			// start with HTML output
			html_start_box('', '100%', false, 3, 'center', '');

			?>
			<tr class='odd'>
				<td>
				<form id='form_rrdlist' action='reportit.php?tab=items&id=<?php print get_filter_request_var('id'); ?>'>
					<table class='filterTable'>
						<tr>
							<td>
								<?php print __('Search', 'reportit'); ?>
							</td>
							<td>
								<input type='text' id='filter' size='25' value='<?php print html_escape_request_var('filter'); ?>'>
							</td>
							<td>
								<?php print __('RRDs', 'reportit'); ?>
							</td>
							<td>
								<select id='rows'>
									<option value='-1'<?php print (get_request_var('rows') == '-1' ? ' selected>' : '>') . __('Default', 'reportit'); ?></option>
									<?php
									if (cacti_sizeof($item_rows)) {
										foreach ($item_rows as $key => $value) {
											print "<option value='" . $key . "'";

											if (get_request_var('rows') == $key) {
												print ' selected';
											} print '>' . $value . "</option>\n";
										}
									}
			?>
								</select>
							</td>
							<td>
								<span>
									<input type='checkbox' id='associated' <?php print(get_request_var('associated') == 'true' || get_request_var('associated') == 'on' ? 'checked' : ''); ?>>
									<label for='associated'><?php print __('Show All'); ?></label>
								</span>
							</td>
							<td>
							</td>
							<td>
								<span>
									<input type='submit' value='<?php print __esc_x('Button: use filter settings', 'Go', 'reportit'); ?>' id='refresh'>
									<input type='button' value='<?php print __esc_x('Button: reset filter settings', 'Clear', 'reportit'); ?>' id='clear'>
								</span>
							</td>
						</tr>
					</table>
				</form>
				<script type='text/javascript' <?php print plugin_reportit_csp_nonce(); ?>>
				function applyFilter() {
					strURL  = 'reportit.php?action=report_edit&tab=items';
					strURL += '&id=<?php print get_filter_request_var('id'); ?>';
					strURL += '&filter='+escape($('#filter').val());
					strURL += '&associated=' + $('#associated').is(':checked');
					strURL += '&rows='+$('#rows').val();
					loadUrl({ url: strURL });
				}

				function clearFilter() {
					strURL  = 'reportit.php?action=report_edit&tab=items'
					strURL += '&clear=1';
					strURL += '&id=<?php print get_filter_request_var('id'); ?>';
					loadUrl({ url: strURL });
				}

				$(function() {
					$('#rows').change(function() {
						applyFilter();
					});

					$('#refresh').click(function() {
						applyFilter();
					});

					$('#clear').click(function() {
						clearFilter();
					});

					$('#associated').change(function() {
						applyFilter();
					});

					$('#form_rrdlist').submit(function(event) {
						event.preventDefault();
						applyFilter();
					});
				});
				</script>
				</td>
			</tr>
			<?php

			html_end_box();

			$nav = html_nav_bar('reportit.php?tab=items&id=' . get_request_var('id') . '&filter=' . get_request_var('filter'), MAX_DISPLAY_PAGES, get_request_var('page'), $rows, $total_rows, sizeof($desc_array), __('Data Sources', 'reportit'), 'page', 'main');

			print $nav;

			form_start('reportit.php?tab=items&id=' . get_request_var('id'));

			html_start_box('', '100%', false, 3, 'center', '');

			html_header_sort_checkbox($desc_array, get_request_var('sort_column'), get_request_var('sort_direction'), false, 'reportit.php?action=report_edit&tab=items&id=' . get_request_var('id'));

			if (cacti_sizeof($rrdlist)) {
				foreach ($rrdlist as $rrd) {
					if ($rrd['description'] == '') {
						$rrd['description'] = '-';
					}

					form_alternate_row('line' . $rrd['id'], true);

					if ($rrd['name_cache'] == null) {
						form_selectable_cell(__('Does not exist anymore', 'reportit'), $rrd['id']);
					} else {
						$link = 'reportit.php?tab=items&action=rrdlist_edit&id=' . $rrd['id'] . '&report_id=' . get_request_var('id');

						form_selectable_cell(filter_value($rrd['name_cache'], get_request_var('filter'), $link), $rrd['id']);
					}

					form_selectable_cell($rrd['id'], $rrd['id']);

					if ($rrd['ri_id'] > 0 && !$rrd['usable']) {
						form_selectable_cell('<span class="accessRestricted">' . __('Included, but not used: the owner may not view the Device', 'reportit') . '</span>', $rrd['id']);
					} elseif ($rrd['ri_id'] > 0) {
						form_selectable_cell('<span class="accessGranted">' . __('Included in Report', 'reportit') . '</span>', $rrd['id']);
					} else {
						form_selectable_cell('<span class="accessRestricted">' . __('Not Included in Report', 'reportit') . '</span>', $rrd['id']);
					}

					form_selectable_ecell($rrd['description'], $rrd['id']);

					if ($rrd['start_time'] != '') {
						form_selectable_ecell($rrd['start_time'] . ' - ' . $rrd['end_time'], $rrd['id']);
					} else {
						form_selectable_cell('-', $rrd['id']);
					}

					if ($rrd['start_time'] != '') {
						form_selectable_ecell($rrd['start_day'] . ' - ' . $rrd['end_day'], $rrd['id']);
					} else {
						form_selectable_cell('-', $rrd['id']);
					}

					if ($rrd['timezone'] != '') {
						form_selectable_ecell($rrd['timezone'], $rrd['id']);
					} else {
						form_selectable_cell('-', $rrd['id']);
					}

					form_checkbox_cell(__('Select', 'reportit'), $rrd['id']);

					form_end_row();
				}
			} else {
				print "<tr><td colspan='6'><em>" . __('No data items found', 'reportit') . '</em></td></tr>';
			}

			html_end_box(true);

			if ($total_rows > $rows) {
				print $nav;
			}

			draw_actions_dropdown($rrdlist_actions);

			form_end();

			break;
		default:
			draw_edit_form(
				[
					'config' => ['no_form_tag'=> true],
					'fields' => inject_form_variables($form_array_general, $report_data)
				]
			);

			reportit_scheduler_javascript();

			$template_variables = html_report_variables($id, $template_id);

			// draw input fields for variables
			if ($template_variables !== false) {
				draw_edit_form(
					[
						'config' => ['no_form_tag'=> true],
						'fields' => $template_variables
					]
				);
			}
	}

	html_end_box();

	if (get_request_var('tab') !== 'items') {
		form_save_button('reportit.php');

		?>
		<script type='text/javascript' <?php print plugin_reportit_csp_nonce(); ?>>
		$(function() {
			if ($('#_dynamic').length > 0) {
				dyn_general_tab();
				$('#dynamic').click(function() {
					dyn_general_tab();
				});
			}

			if ($('#enabled').length > 0) {
				dyn_admin_tab();
				$('#enabled').click(function() {
					dyn_admin_tab();
				});
			}

			$('#add_recipients_x').click(function(e) {
				e.preventDefault();
				var request = cactiPreparePostRequest('reportit.php', {
					tab: 'email',
					action: 'recipient_add',
					id: $('#id').val(),
					email_address: $('#email_address').val(),
					email_recipient: $('#email_recipient').val()
				});

				$.post(request.url, request.data).done(function(data) {
					checkForLogout(data);
					$('#main').empty().hide();
					$('div[class^="ui-"]').remove();
					$('#main').html(data);
					applySkin();

					$('#email_address').attr('placeholder', <?php print json_encode(__('Email address of a recipient (or comma separated list)', 'reportit')); ?>);
					$('#email_recipient').attr('placeholder', <?php print json_encode(__('[OPTIONAL] Name of a recipient (or comma separated list of names)', 'reportit')); ?>);
				});
			});

			$('#email_address').attr('placeholder', <?php print json_encode(__('Email address of a recipient (or comma separated list)', 'reportit')); ?>);
			$('#email_recipient').attr('placeholder', <?php print json_encode(__('[OPTIONAL] Name of a recipient (or comma separated list of names)', 'reportit')); ?>);
		});

		function dyn_general_tab() {
			if ($('#dynamic').is(':checked')) {
				$('#start_date').val('yyyy-mm-dd');
				$('#start_date').prop('disabled', true);
				$('#end_date').val('yyyy-mm-dd');
				$('#end_date').prop('disabled', true);
				$('#present').prop('disabled', false);
				$('#timespan').prop('disabled', false);
			} else {
				$('#start_date').prop('disabled', false);
				$('#end_date').prop('disabled', false);
				$('#present').prop('disabled', true);
				$('#timespan').prop('disabled', true);
			}
		}

		function dyn_admin_tab() {
			if ($('#enabled').is(':checked')) {
				$('#frequency').prop('disabled', false);
				$('#autorrdlist').prop('disabled', false);

				if ($('#email').length) {
					$('#email').prop('disabled', false);
				}

				if ($('#autoexport').length) {
					$('#autoexport').prop('disabled', false);
				}
			} else {
				$('#frequency').prop('disabled', true);
				$('#autorrdlist').prop('disabled', true);

				if ($('#email').length) {
					$('#email').prop('disabled', true);
				}

				if ($('#autoexport').length) {
					$('#autoexport').prop('disabled', true);
				}
			}
		}
		</script>
		<?php
	}
}

/**
 * Renders the RRD/graph item editor for a report (after verifying
 * access to the report), letting the user add/configure the individual
 * RRD data items included in the report's 'items' tab. Called from
 * report_edit()'s items tab / this script's main request-dispatch
 * switch when action=rrdlist_edit.
 *
 * @return void
 *
 * @global mixed $timezone   Reserved/declared for use by included
 *                          form-rendering code; not set directly here.
 * @global mixed $shifttime  Reserved/declared for use by included
 *                          form-rendering code; not set directly here.
 * @global mixed $shifttime2 Reserved/declared for use by included
 *                          form-rendering code; not set directly here.
 * @global mixed $weekday    Reserved/declared for use by included
 *                          form-rendering code; not set directly here.
 */
function rrdlist_edit(): void {
	global $timezone, $shifttime, $shifttime2, $weekday;

	// ================= input validation =================
	get_filter_request_var('id');
	get_filter_request_var('report_id');
	// ====================================================

	// ==================== checkpoint ====================
	my_report(get_request_var('report_id'));
	locked((int) my_template(get_request_var('report_id')));
	// ====================================================

	$enable_tmz = read_config_option('reportit_use_tmz');

	// only a data item of the report checked above
	$rrdlist_data = reportit_get_data_item((int) get_request_var('id'), (int) get_request_var('report_id'));

	if (!cacti_sizeof($rrdlist_data)) {
		die_html_custom_error(__('Permission denied', 'reportit'), true);
	}

	$rrdlist_data['name_cache'] = reportit_data_source_name((int) $rrdlist_data['id'], (int) my_id());

	$header_label = __esc('Data Source [edit: %s]', $rrdlist_data['name_cache'], 'reportit');

	// start with HTML output

	form_start('reportit.php?action=rrdlist_edit&tab=items&id=' . get_request_var('id') . '&report_id=' . get_request_var('report_id'));

	html_start_box($header_label, '100%', false, 3, 'center', '');

	$form_array = [
		'header1' => [
			'friendly_name' => __('General', 'reportit'),
			'method'        => 'spacer'
		],
		'save_component_rrdlist' => [
			'method' => 'hidden',
			'value'  => '1'
		],
		'subhead' => [
			'friendly_name' => __('Subhead (optional)', 'reportit'),
			'description'   => __('Define an additional subhead that should be on display under the interface description.<br> Following variables will be supported (without quotes): \'|t1|\' \'|t2|\' \'|tmz|\' \'|d1|\' \'|d2|\'', 'reportit'),
			'method'        => 'textarea',
			'textarea_rows' => '2',
			'textarea_cols' => '45',
			'default'       => '',
			'value'         => $rrdlist_data['description']
		]
	];

	if ($enable_tmz) {
		$rrdlist_timezone = [
			'friendly_name' => __('Time Zone', 'reportit'),
			'description'   => __('Select the time zone your following shifttime information will be based on.', 'reportit'),
			'method'        => 'drop_array',
			'default'       => '17',
			'value'         => array_search($rrdlist_data['timezone'], $timezone, true),
			'array'         => $timezone
		];

		$form_array['timezone'] = $rrdlist_timezone;
	}

	draw_edit_form(
		[
			'config' => [],
			'fields' => $form_array
		]
	);

	$shift_array = [
		'header2' => [
			'friendly_name' => __('Working Time', 'reportit'),
			'method'        => 'spacer',
		],
		'start_time' => [
			'friendly_name' => __('From', 'reportit'),
			'description'   => __('The startpoint of duration you want to analyse', 'reportit'),
			'method'        => 'drop_array',
			'default'       => '0',
			'value'         => array_search($rrdlist_data['start_time'], $shifttime, true),
			'array'         => $shifttime
		],
		'end_time' => [
			'friendly_name' => __('To', 'reportit'),
			'description'   => __('The end of analysing time.', 'reportit'),
			'method'        => 'drop_array',
			'default'       => '287',
			'value'         => array_search($rrdlist_data['end_time'], $shifttime2, true),
			'array'         => $shifttime2
		],
		'id' => [
			'method' => 'hidden_zero',
			'value'  => get_request_var('id')
		],
		'report_id' => [
			'method' => 'hidden_zero',
			'value'  => get_request_var('report_id')
		]
	];

	draw_edit_form(
		[
			'config' => [],
			'fields' => $shift_array
		]
	);

	$weekday_array = [
		'header3' => [
			'friendly_name' => __('Working Days', 'reportit'),
			'method'        => 'spacer',
		],
		'start_day' => [
			'friendly_name' => __('From', 'reportit'),
			'description'   => __('Define the band of days where shift STARTS!', 'reportit'),
			'method'        => 'drop_array',
			'value'         => array_search($rrdlist_data['start_day'], $weekday, true),
			'array'         => $weekday
		],
		'end_day' => [
			'friendly_name' => __('To', 'reportit'),
			'description'   => __('Example: For a nightshift from Mo(22:30) till Sat(06:30) define Monday to Friday', 'reportit'),
			'method'        => 'drop_array',
			'value'         => array_search($rrdlist_data['end_day'], $weekday, true),
			'array'         => $weekday
		]
	];

	draw_edit_form(
		[
			'config' => [],
			'fields' => $weekday_array
		]
	);

	html_end_box();

	form_save_button('reportit.php?action=report_edit&tab=items&id=' . get_request_var('report_id'));
}

/**
 * Stops the request unless the posted report id names an existing report
 * the current user may change. Called from form_actions() for the data
 * item actions, which always act on the items of one report.
 *
 * @return void
 */
function reportit_items_report_check(): void {
	$report_id = (int) get_filter_request_var('id');

	if ($report_id == 0) {
		die_html_custom_error(__('Permission denied', 'reportit'), true);
	}

	my_report($report_id);
}

/**
 * Handles the bulk-action confirmation page/submission for either the
 * Reports list or a report's RRD items list (which list depends on the
 * current 'tab'): on first display, renders a confirmation box listing
 * the selected items; on confirmed submission, performs the selected
 * action (e.g. delete, enable/disable) for each item and redirects back
 * to the appropriate view. Called from this script's main
 * request-dispatch switch when action=actions.
 *
 * @return void
 *
 * @global array $report_actions  Map of drp_action value => action
 *                                label, used for the Reports list bulk
 *                                actions.
 * @global array $report_states   Map of report state code => display
 *                                label.
 * @global array $rrdlist_actions Map of drp_action value => action
 *                                label, used for the RRD items list
 *                                bulk actions.
 */
function form_actions(): void {
	global $report_actions, $report_states, $rrdlist_actions;

	csrf_require_post();

	// ================= input validation =================
	get_filter_request_var('drp_action');
	get_filter_request_var('tab', FILTER_VALIDATE_REGEXP, ['options' => ['regexp' => '/^(general|presets|admin|email|items)$/']]);
	// ====================================================

	// only report managers take ownership, on the confirmation page as well
	if (get_request_var('tab') != 'items' && get_request_var('drp_action') == '6' && !re_admin()) {
		die_html_custom_error(__('Permission denied', 'reportit'), true);
	}

	if (get_request_var('tab') != 'items') {
		if (isset_request_var('selected_items')) {
			$selected_items = sanitize_unserialize_selected_items(get_nfilter_request_var('selected_items'));

			if (!is_array($selected_items)) {
				$selected_items = [];
			}

			// every report acted on is the user's own, unless they manage reports
			foreach ($selected_items as $id) {
				my_report((int) $id);
			}

			if (get_request_var('drp_action') == '1') { // Run Report Now
				foreach ($selected_items as $id) {
					api_reportit_run_report($id);
				}

				sleep(2);
			} elseif (get_request_var('drp_action') == '2') { // Delete Report
				$report_datas = db_fetch_assoc('SELECT id
					FROM plugin_reportit_reports
					WHERE ' . array_to_sql_or($selected_items, 'id'));

				if (cacti_sizeof($report_datas) > 0) {
					$counter_data_items = 0;

					foreach ($report_datas as $report_data) {
						api_reportit_delete_report($report_data['id']);
					}

					if ($counter_data_items > 200) {
						db_execute('OPTIMIZE TABLE `plugin_reportit_data_items`');
					}
				}
			} elseif (get_request_var('drp_action') == '3') { // Duplicate Report
				foreach ($selected_items as $id) {
					api_reportit_duplicate_report($id, get_request_var('report_addition'));
				}
			} elseif (get_request_var('drp_action') == '4') { // Disable Report
				foreach ($selected_items as $id) {
					api_reportit_disable_report($id);
				}
			} elseif (get_request_var('drp_action') == '5') { // Enable Report
				foreach ($selected_items as $id) {
					api_reportit_enable_report($id);
				}
			} elseif (get_request_var('drp_action') == '6') { // Take Ownership
				foreach ($selected_items as $id) {
					api_reportit_take_ownership($id, (int) my_id());
				}
			}

			header('Location: reportit.php');
			exit;
		}
	} elseif (isset_request_var('selected_items')) {
		reportit_items_report_check();

		$selected_items = sanitize_unserialize_selected_items(get_request_var('selected_items'));

		if (get_request_var('drp_action') == '1') { // Remove Data Source from the Report
			api_reportit_remove_data_sources(get_request_var('id'), $selected_items);
		} elseif (get_request_var('drp_action') == '3') { // Add Data Source to the Report
			if (!api_reportit_add_data_source((int) get_request_var('id'), (array) $selected_items)) {
				raise_message('reportit_not_added', __('Data Sources on Devices that you or the owner of the report may not view were not added.', 'reportit'), MESSAGE_LEVEL_WARN);
			}
		} elseif (get_request_var('drp_action') == '2') { // Copy RRD's reference settings to all other RRDs
			if (!api_reportit_update_data_source((int) get_request_var('id'), (int) get_filter_request_var('reference_item'))) {
				raise_message('reportit_not_copied', __('The settings were not copied, because the selected Data Source is not part of the Report.', 'reportit'), MESSAGE_LEVEL_ERROR);
			}
		}

		header('Location: reportit.php?action=report_edit&tab=items&id=' . get_request_var('id'));
		exit;
	}

	// the data items confirmed below are those of this report
	if (get_request_var('tab') == 'items') {
		reportit_items_report_check();
	}

	top_header();

	form_start('reportit.php?tab=' . rawurlencode(get_request_var('tab')) . '&id=' . get_filter_request_var('id'));

	if (get_request_var('tab') != 'items') {
		// Set preconditions
		$limit_state = (get_filter_request_var('drp_action') == 1 ? ' LIMIT 1' : '');

		$report_ids = [];

		foreach ($_POST as $key => $value) {
			if (strstr($key, 'chk_')) {
				// Fetch report id
				$id = substr($key, 4);
				// ================= input validation =================
				input_validate_input_number($id);
				// ====================================================
				$report_ids[] = $id;
			}
		}

		// Fetch report details, of the reports the user may act on only
		$report_ids = reportit_my_report_ids($report_ids);

		if (cacti_sizeof($report_ids)) {
			$reports = db_fetch_assoc_prepared('SELECT id, name, state
				FROM plugin_reportit_reports
				WHERE id IN (' . implode(',', array_fill(0, count($report_ids), '?')) . ")
				AND state <> 1
				$limit_state",
				$report_ids);
		} else {
			$reports = [];
		}

		$section = '';

		html_start_box($report_actions[get_request_var('drp_action')], '60%', false, 3, 'center', '');

		if (cacti_sizeof($reports)) {
			if (get_request_var('drp_action') == '1') { // Run Report Now
				$section = '<p>' . __('Click \'Continue\' to Run the following Report:', 'reportit') . '</p>';
			} elseif (get_request_var('drp_action') == '2') { // Delete Report
				$section = '<p>' . __('Click \'Continue\' to Delete the following Reports:', 'reportit') . '</p>';
			} elseif (get_request_var('drp_action') == '3') { // Duplicate Report
				$section = '<p>' . __('Click \'Continue\' to duplicate the following Report configurations.  You may also change the title format during this operation.', 'reportit') . '</p>';
				$section .= '<p>' . __('Title Format:', 'reportit') . '</p>';
				ob_start();
				form_text_box('report_addition', __('<report_title> (1)', 'reportit'), '', '255', '30', 'text');
				$section .= '<p>' . ob_get_clean() . '</p>';
			} elseif (get_request_var('drp_action') == '4') { // Disable REPORT
				$section = '<p>' . __('Click \'Continue\' to Disable the following Report:', 'reportit') . '</p>';
			} elseif (get_request_var('drp_action') == '5') { // Enable REPORT
				$section = '<p>' . __('Click \'Continue\' to Enable the following Report:', 'reportit') . '</p>';
			} elseif (get_request_var('drp_action') == '6') { // Take Ownership
				$section = '<p>' . __('Click \'Continue\' to Take Ownership of the following Report:', 'reportit') . '</p>';
			}
		}

		$report_ids = [];

		if ($reports === false || empty($reports)) {
			print "<tr><td class='textArea'><span class='textError'>" . __('You must select at least one unlocked, not running, report.', 'reportit') . '</span></td></tr>';
			$save_html = "<input class='cactiReturnTo' data-url='reportit.php' type='button' value='" . __('Cancel', 'reportit') . "'>";
		} else {
			print "<tr><td class='textArea'>$section</td></tr><tr><td>";
			print '<div class="itemlist"><ul>';

			foreach ($reports as $report) {
				print '<li>' . html_escape($report['name']) . '</li>';
				$report_ids[] = $report['id'];
			}

			print '</ul></div>';
			print '</td></tr>';
			$save_html = "<input class='cactiReturnTo' data-url='reportit.php' type='button' value='" . __('Cancel', 'reportit') . "'>&nbsp;<input type='submit' value='" . __('Continue', 'reportit') . "'>";
		}

		print "<tr>
			<td class='saveRow'>
				<input type='hidden' name='action' value='actions'>
				<input type='hidden' name='tab' value='" . html_escape(get_request_var('tab')) . "'>
				<input type='hidden' name='selected_items' value='" . serialize($report_ids) . "'>
				<input type='hidden' name='drp_action' value='" . get_request_var('drp_action') . "'>
				$save_html
			</td>
		</tr>";
	} else {
		html_start_box($rrdlist_actions[get_request_var('drp_action')], '60%', false, 3, 'center', '');

		// Set preconditions
		$ds_list = [];
		$rrd_ids = [];

		foreach ($_POST as $key => $value) {
			if (strstr($key, 'chk_')) {
				// Fetch rrd id
				$id        = substr($key, 4);
				$rrd_ids[] = $id;

				// ================= input validation =================
				input_validate_input_number($id);
				// ====================================================

				// Fetch rrd description
				$ds_list[] = reportit_data_source_name((int) $id, (int) my_id());
			}
		}

		if (get_request_var('drp_action') == '1') { // Remove Data Source from Report
			print "<tr><td class='textArea'>
				<p>" . __('Click \'Continue\' to Remove the following Data Sources from the Report.', 'reportit') . '</p>';

			if (is_array($ds_list)) {
				print '<p>' . __('List of selected Data Sources below.', 'reportit') . '<p>';

				print '<div class="itemlist"><ul>';

				foreach ($ds_list as $key => $value) {
					print '<li>' . __esc('Data Source: %s', $value, 'reportit') . '</li>';
				}

				print '</ul></div>';
			}

			print '</td></tr>';
		} elseif (get_request_var('drp_action') == '3') { // Add Data Source to Report
			print "<tr><td class='textArea'>
				<p>" . __('Click \'Continue\' to Add the following Data Sources to the Report.', 'reportit') . '</p>';

			if (is_array($ds_list)) {
				print '<p>' . __('List of selected Data Sources below.', 'reportit') . '<p>';

				print '<div class="itemlist"><ul>';

				foreach ($ds_list as $key => $value) {
					print '<li>' . __esc('Data Source: %s', $value, 'reportit') . '</li>';
				}

				print '</ul></div>';
			}

			print '</td></tr>';
		} elseif (get_request_var('drp_action') == '2') { // Copy Report Settings
			// Copy the settings from selected RRD to all
			// Select the first selected checkbox as reference. The others will be ignored.
			// Fetch first's settings

			$rrd_settings = reportit_get_data_item((int) ($rrd_ids[0] ?? 0), (int) get_request_var('id'));

			if (cacti_sizeof($rrd_settings)) {
				print "<tr><td class='textArea'>
					<p>" . __('Click \'Continue\' to Copy the Settings to the other Data Sources.', 'reportit') . '</p>';

				print __('Selected Data Source as Reference:', 'reportit');

				print '<b><br>&#160' . html_escape($ds_list[0]) . '</b><p></p>';
				print __('Time Zone:', 'reportit') . '<br>&#160 <b>' . html_escape($rrd_settings['timezone']) . '</b><p></p>';
				print __('Weekdays:', 'reportit') . '<br>&#160 <b>' . html_escape($rrd_settings['start_day'] . '-' . $rrd_settings['end_day']) . '</b><p></p>';
				print __('Shifttime:', 'reportit') . '<br>&#160 <b>' . html_escape($rrd_settings['start_time'] . '-' . $rrd_settings['end_time']) . '</b><p></p>';

				print '</td></tr>';
			} elseif (cacti_sizeof($ds_list)) {
				print "<tr><td class='odd'><span class='textError'>" . __('The settings were not copied, because the selected Data Source is not part of the Report.', 'reportit') . '</span></td></tr>';
			}
		}

		if (empty($ds_list)) {
			print "<tr><td class='odd''><span class='textError'>" . __('You must select at least one Report.', 'reportit') . '</span></td></tr>';

			$save_html = "<input class='cactiReturnTo' data-url='reportit.php' type='button' value='" . __('Cancel', 'reportit') . "'>";
		} elseif (get_request_var('drp_action') == '2' && !cacti_sizeof($rrd_settings)) {
			$save_html = "<input class='cactiReturnTo' data-url='reportit.php' type='button' value='" . __('Cancel', 'reportit') . "'>";
		} else {
			$save_html = "<input class='cactiReturnTo' data-url='reportit.php' type='button' value='" . __('Cancel', 'reportit') . "'>&nbsp;
				<input type='submit' value='" . __('Continue', 'reportit') . "'>";
		}

		print "<tr>
			<td class='saveRow'>
				<input type='hidden' name='id' value='" . get_request_var('id') . "'>
				<input type='hidden' name='action' value='actions'>
				<input type='hidden' name='selected_items' value='" . serialize($rrd_ids) . "'>
				<input type='hidden' name='tab' value='items'>
				<input type='hidden' name='reference_item' value='" . (int) ($rrd_settings['id'] ?? 0) . "'>
				<input type='hidden' name='drp_action' value='" . get_request_var('drp_action') . "'>
				$save_html
			</td>
		</tr>";
	}

	html_end_box();

	form_end();

	bottom_footer();
}
