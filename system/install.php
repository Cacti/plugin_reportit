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
 * Drops and recreates this plugin's three cache tables
 * (plugin_reportit_cache_measurands, plugin_reportit_cache_reports,
 * plugin_reportit_cache_variables), which hold temporary data read in
 * from an archived report while it is being viewed. Called during
 * plugin install/upgrade to ensure the cache schema is current.
 *
 * @return void
 */
function reportit_recreate_cache_tables(): void {
	// rebuild the cache tables
	$tables = [
		'plugin_reportit_cache_measurands',
		'plugin_reportit_cache_reports',
		'plugin_reportit_cache_variables'
	];

	foreach ($tables as $t) {
		db_execute("DROP TABLE IF EXISTS $t");
	}

	/**
	 * Table `plugin_reportit_cache_reports`
	 * - contains report definition parameters of archived reports read in temporarily
	 */
	$data              = [];
	$data['columns'][] = ['name' => 'cache_id', 'type' => 'varchar(30)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'user_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'name', 'type' => 'varchar(128)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'enabled', 'type' => 'varchar(2)', 'NULL' => false, 'default' => ''];

	// status column
	$data['columns'][] = ['name' => 'state', 'type' => 'tinyint(1)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'last_state', 'type' => 'timestamp', 'NULL' => true];

	// archive specific columns
	$data['columns'][] = ['name' => 'owner', 'type' => 'varchar(20)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'template_name', 'type' => 'varchar(64)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'data_template_alias', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];

	// scheduling attributes
	$data['columns'][] = ['name' => 'sched_type', 'unsigned' => true, 'type' => 'int(10)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'run_limit', 'unsigned' => true, 'type' => 'int(10)', 'NULL' => true, 'default' => '0'];
	$data['columns'][] = ['name' => 'start_at', 'type' => 'varchar(20)', 'NULL' => true, 'default' => ''];
	$data['columns'][] = ['name' => 'next_start', 'type' => 'timestamp', 'NULL' => false, 'default' => '0000-00-00 00:00:00'];
	$data['columns'][] = ['name' => 'recur_every', 'unsigned' => true, 'type' => 'int(10)', 'NULL' => true, 'default' => '1'];
	$data['columns'][] = ['name' => 'day_of_week', 'type' => 'varchar(45)', 'NULL' => true, 'default' => ''];
	$data['columns'][] = ['name' => 'month', 'type' => 'varchar(45)', 'NULL' => true, 'default' => ''];
	$data['columns'][] = ['name' => 'day_of_month', 'type' => 'varchar(45)', 'NULL' => true, 'default' => ''];
	$data['columns'][] = ['name' => 'monthly_week', 'type' => 'varchar(45)', 'NULL' => true, 'default' => ''];
	$data['columns'][] = ['name' => 'monthly_day', 'type' => 'varchar(45)', 'NULL' => true, 'default' => ''];
	$data['columns'][] = ['name' => 'last_runtime', 'type' => 'double', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'last_started', 'type' => 'timestamp', 'NULL' => false, 'default' => '0000-00-00 00:00:00'];
	$data['columns'][] = ['name' => 'last_status', 'type' => 'varchar(128)', 'NULL' => false, 'default' => ''];

	// reportit specific attributes
	$data['columns'][] = ['name' => 'description', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'template_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'site_id', 'type' => 'int(11)', 'unsigned' => true, 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'host_template_id', 'type' => 'mediumint(8)', 'unsigned' => true,	'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'data_source_filter', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'preset_timespan', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'public', 'type' => 'varchar(2)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'start_date', 'type' => 'date', 'NULL' => true];
	$data['columns'][] = ['name' => 'end_date', 'type' => 'date', 'NULL' => true];
	$data['columns'][] = ['name' => 'ds_description', 'type' => 'varchar(5000)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'rs_def', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'sp_def', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'sliding', 'type' => 'varchar(2)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'present', 'type' => 'varchar(2)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'autorrdlist', 'type' => 'varchar(2)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'auto_email', 'type' => 'varchar(2)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'email_subject', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'email_body', 'type' => 'varchar(1000)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'email_format', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'email', 'type' => 'text', 'NULL' => true];
	$data['columns'][] = ['name' => 'bcc', 'type' => 'text', 'NULL' => true];
	$data['columns'][] = ['name' => 'notify_list', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'subhead', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'graph_permission', 'type' => 'varchar(2)', 'NULL' => false, 'default' => 'on'];
	$data['primary']   = 'cache_id';
	$data['type']      = 'InnoDB';
	$data['comment']   = 'report definition parameters of archived reports read in temporarily';

	api_plugin_db_table_create('reportit', 'plugin_reportit_cache_reports', $data);

	/**
	 * Table `plugin_reportit_cache_measurands`
	 * - defined measurands as part of an archived report
	 */
	$data                  = [];
	$data['columns'][]     = ['name' => 'cache_id', 'type' => 'varchar(30)', 'NULL' => false, 'default' => ''];
	$data['columns'][]     = ['name' => 'id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'template_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'group_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'name', 'type' => 'varchar(128)', 'NULL' => false, 'default' => ''];
	$data['columns'][]     = ['name' => 'abbreviation', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][]     = ['name' => 'calc_formula', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][]     = ['name' => 'unit', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][]     = ['name' => 'visible', 'type' => 'varchar(2)', 'NULL' => false, 'default' => 'on'];
	$data['columns'][]     = ['name' => 'spanned', 'type' => 'varchar(2)', 'NULL' => false, 'default' => ''];
	$data['columns'][]     = ['name' => 'rounding', 'type' => 'tinyint(1)', 'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'cf', 'type' => 'tinyint(1)', 'NULL' => false, 'default' => '1'];
	$data['columns'][]     = ['name' => 'data_type', 'type' => 'smallint', 'NULL' => false, 'default' => '1'];
	$data['columns'][]     = ['name' => 'data_precision', 'type' => 'smallint', 'NULL' => false, 'default' => '2'];
	$data['keys'][]        = ['name' => 'cache_id', 'columns' => 'cache_id'];
	$data['unique_keys'][] = ['name' => 'unique_cache_key', 'columns' => 'cache_id`, `id'];
	$data['type']          = 'InnoDB';
	$data['comment']       = 'holds measurands as part of an archived report';

	api_plugin_db_table_create('reportit', 'plugin_reportit_cache_measurands', $data);

	/**
	 * Table `plugin_reportit_cache_variables`
	 * - definition of variables as part of an archived report
	 */
	$data                  = [];
	$data['columns'][]     = ['name' => 'cache_id', 'type' => 'varchar(30)', 'NULL' => false, 'default' => ''];
	$data['columns'][]     = ['name' => 'id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'template_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'abbreviation', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][]     = ['name' => 'name', 'type' => 'varchar(128)', 'NULL' => false, 'default' => ''];
	$data['columns'][]     = ['name' => 'description', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][]     = ['name' => 'max_value', 'type' => 'float', 'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'min_value', 'type' => 'float', 'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'value', 'type' => 'float', 'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'default_value', 'type' => 'float', 'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'input_type', 'type' => 'tinyint(1)', 'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'stepping', 'type' => 'float', 'NULL' => false, 'default' => '0'];
	$data['keys'][]        = ['name' => 'cache_id', 'columns' => 'cache_id'];
	$data['unique_keys'][] = ['name' => 'unique_cache_key', 'columns' => 'cache_id`, `id'];
	$data['type']          = 'InnoDB';
	$data['comment']       = 'holds variables as part of an archived report';

	api_plugin_db_table_create('reportit', 'plugin_reportit_cache_variables', $data);
}

/**
 * Creates all of this plugin's database tables (reports, templates,
 * data items/sources, measurands, presets, recipients, variables,
 * data-template groups, and archive/cache tables) with their full
 * column/key/engine definitions. Called from reportit_system_setup()
 * during plugin install.
 *
 * @return void
 */
function reportit_system_install(): void {
	/*
	 * Table `plugin_reportit_reports`
	 * - contains the general definition of reports
	 */

	// common report attributes
	$data              = [];
	$data['columns'][] = ['name' => 'id', 'type' => 'int(11)', 'NULL' => false, 'auto_increment' => true];
	$data['columns'][] = ['name' => 'user_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'name', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'enabled', 'type' => 'varchar(2)', 'NULL' => false, 'default' => ''];

	// status column
	$data['columns'][] = ['name' => 'state', 'type' => 'tinyint(1)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'last_state', 'type' => 'timestamp', 'NULL' => true];

	// scheduling attributes
	$data['columns'][] = ['name' => 'sched_type', 'unsigned' => true, 'type' => 'int(10)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'run_limit', 'unsigned' => true, 'type' => 'int(10)', 'NULL' => true, 'default' => '0'];
	$data['columns'][] = ['name' => 'start_at', 'type' => 'varchar(20)', 'NULL' => true, 'default' => ''];
	$data['columns'][] = ['name' => 'next_start', 'type' => 'timestamp', 'NULL' => false, 'default' => '0000-00-00 00:00:00'];
	$data['columns'][] = ['name' => 'recur_every', 'unsigned' => true, 'type' => 'int(10)', 'NULL' => true, 'default' => '1'];
	$data['columns'][] = ['name' => 'day_of_week', 'type' => 'varchar(45)', 'NULL' => true, 'default' => ''];
	$data['columns'][] = ['name' => 'month', 'type' => 'varchar(45)', 'NULL' => true, 'default' => ''];
	$data['columns'][] = ['name' => 'day_of_month', 'type' => 'varchar(45)', 'NULL' => true, 'default' => ''];
	$data['columns'][] = ['name' => 'monthly_week', 'type' => 'varchar(45)', 'NULL' => true, 'default' => ''];
	$data['columns'][] = ['name' => 'monthly_day', 'type' => 'varchar(45)', 'NULL' => true, 'default' => ''];
	$data['columns'][] = ['name' => 'last_runtime', 'type' => 'double', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'last_started', 'type' => 'timestamp', 'NULL' => false, 'default' => '0000-00-00 00:00:00'];
	$data['columns'][] = ['name' => 'last_status', 'type' => 'varchar(128)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'retry_count', 'unsigned' => true, 'type' => 'tinyint(3)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'retry_time', 'unsigned' => true, 'type' => 'bigint(20)', 'NULL' => false, 'default' => '0'];

	// reportit specific attributes
	$data['columns'][] = ['name' => 'template_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'site_id', 'type' => 'int(11)', 'unsigned' => true, 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'host_template_id', 'type' => 'mediumint(8)', 'unsigned' => true,	'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'data_source_filter', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'preset_timespan', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'public', 'type' => 'varchar(2)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'start_date', 'type' => 'date', 'NULL' => true];
	$data['columns'][] = ['name' => 'end_date', 'type' => 'date', 'NULL' => true];
	$data['columns'][] = ['name' => 'ds_description', 'type' => 'varchar(5000)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'rs_def', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'sp_def', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'sliding', 'type' => 'varchar(2)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'present', 'type' => 'varchar(2)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'autorrdlist', 'type' => 'varchar(2)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'auto_email', 'type' => 'varchar(2)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'email_subject', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'email_body', 'type' => 'varchar(1000)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'email_format', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'notify_list', 'type' => 'int(11)', 'unsigned' => true, 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'email', 'type' => 'text', 'NULL' => true];
	$data['columns'][] = ['name' => 'bcc', 'type' => 'text', 'NULL' => true];
	$data['columns'][] = ['name' => 'subhead', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'graph_permission', 'type' => 'varchar(2)', 'NULL' => false, 'default' => 'on'];
	$data['primary']   = 'id';
	$data['type']      = 'InnoDB';
	$data['comment']   = 'general report definition parameters';

	api_plugin_db_table_create('reportit', 'plugin_reportit_reports', $data);

	/*
	 * Table `plugin_reportit_templates`
	 * - list of all report templates
	 */
	$data              = [];
	$data['columns'][] = ['name' => 'id', 'type' => 'mediumint(8)', 'NULL' => false, 'auto_increment' => true];
	$data['columns'][] = ['name' => 'name', 'type' => 'varchar(128)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'user_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'modified_by', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'author', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'version', 'type' => 'varchar(10)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'description', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'pre_filter', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'data_template_id', 'type' => 'mediumint(8)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'locked', 'type' => 'varchar(2)', 'NULL' => false, 'default' => 'on'];
	$data['columns'][] = ['name' => 'enabled', 'type' => 'varchar(2)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'export_folder', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['primary']   = 'id';
	$data['type']      = 'InnoDB';
	$data['comment']   = 'general report template definitions';

	api_plugin_db_table_create('reportit', 'plugin_reportit_templates', $data);

	if (!db_column_exists('plugin_reportit_templates', 'last_modified')) {
		db_execute('ALTER TABLE `plugin_reportit_templates`
			ADD COLUMN `last_modified` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP');
	}

	/*
	 * Table `plugin_reportit_measurands`
	 * - defined measurands as part of a report template
	 */
	$data              = [];
	$data['columns'][] = ['name' => 'id', 'type' => 'int(11)', 'NULL' => false, 'auto_increment' => true];
	$data['columns'][] = ['name' => 'template_id', 'type' => 'mediumint(8)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'group_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'name', 'type' => 'varchar(128)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'abbreviation', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'calc_formula', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'unit', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'visible', 'type' => 'varchar(2)', 'NULL' => false, 'default' => 'on'];
	$data['columns'][] = ['name' => 'spanned', 'type' => 'varchar(2)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'rounding', 'type' => 'tinyint(1)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'cf', 'type' => 'tinyint(1)', 'NULL' => false, 'default' => '1'];
	$data['columns'][] = ['name' => 'data_type', 'type' => 'smallint', 'NULL' => false, 'default' => '1'];
	$data['columns'][] = ['name' => 'data_precision', 'type' => 'smallint', 'NULL' => false, 'default' => '2'];
	$data['primary']   = 'id';
	$data['type']      = 'InnoDB';
	$data['comment']   = 'keeps definitions of all measurands';

	api_plugin_db_table_create('reportit', 'plugin_reportit_measurands', $data);

	/*
	 * Table `plugin_reportit_variables`
	 * - definition of variables assigned to a report template
	 */
	$data              = [];
	$data['columns'][] = ['name' => 'id', 'type' => 'int(11)', 'NULL' => false, 'auto_increment' => true];
	$data['columns'][] = ['name' => 'template_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'abbreviation', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'name', 'type' => 'varchar(128)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'description', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'max_value', 'type' => 'float', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'min_value', 'type' => 'float', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'default_value', 'type' => 'float', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'input_type', 'type' => 'tinyint(1)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'stepping', 'type' => 'float', 'NULL' => false, 'default' => '0'];
	$data['primary']   = 'id';
	$data['type']      = 'InnoDB';
	$data['comment']   = 'keeps definitions of all variables';

	api_plugin_db_table_create('reportit', 'plugin_reportit_variables', $data);

	/*
	 * Table `plugin_reportit_rvars`
	 * - list of variables set for a report
	 */
	$data              = [];
	$data['columns'][] = ['name' => 'id', 'type' => 'int(11)', 'NULL' => false, 'auto_increment' => true];
	$data['columns'][] = ['name' => 'template_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'report_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'variable_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'value', 'type' => 'float', 'NULL' => false, 'default' => '0'];
	$data['primary']   = 'id';
	$data['type']      = 'InnoDB';
	$data['comment']   = 'tracks defined values of variables per report';

	api_plugin_db_table_create('reportit', 'plugin_reportit_rvars', $data);

	/*
	 * Table `plugin_reportit_presets`
	 * - pre defined list of configuration parameters for new data source items
	 */
	$data              = [];
	$data['columns'][] = ['name' => 'id', 'type' => 'int(11)', 'NULL' => false, 'default' => 0];
	$data['columns'][] = ['name' => 'description', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'start_day', 'type' => 'varchar(255)', 'NULL' => false, 'default' => 'Monday'];
	$data['columns'][] = ['name' => 'end_day', 'type' => 'varchar(255)', 'NULL' => false, 'default' => 'Sunday'];
	$data['columns'][] = ['name' => 'start_time', 'type' => 'time', 'NULL' => false, 'default' => '00:00:00'];
	$data['columns'][] = ['name' => 'end_time', 'type' => 'time', 'NULL' => false, 'default' => '24:00:00'];
	$data['columns'][] = ['name' => 'timezone', 'type' => 'varchar(255)', 'NULL' => false, 'default' => 'GMT'];
	$data['primary']   = 'id';
	$data['type']      = 'InnoDB';
	$data['comment']   = 'olds a defined list of configuration parameters automatically being assigned to new data source items of a report';

	api_plugin_db_table_create('reportit', 'plugin_reportit_presets', $data);

	/*
	 * Table `plugin_reportit_recipients`
	 * - list of contacts the report should automatically be forwarded to by email
	 */
	$data              = [];
	$data['columns'][] = ['name' => 'id', 'type' => 'int(11)', 'NULL' => false, 'auto_increment' => true];
	$data['columns'][] = ['name' => 'report_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'email', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'name', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['primary']   = 'id';
	$data['type']      = 'InnoDB';
	$data['comment']   = 'list of contacts the report should automatically be forwarded to by email';

	api_plugin_db_table_create('reportit', 'plugin_reportit_recipients', $data);

	/*
	 * Table `plugin_reportit_data_items`
	 * - pre defined list of configuration parameters for new data source items
	 */
	$data                  = [];
	$data['columns'][]     = ['name' => 'id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'report_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'description', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][]     = ['name' => 'start_day', 'type' => 'varchar(255)', 'NULL' => false, 'default' => 'Monday'];
	$data['columns'][]     = ['name' => 'end_day', 'type' => 'varchar(255)', 'NULL' => false, 'default' => 'Sunday'];
	$data['columns'][]     = ['name' => 'start_time', 'type' => 'time', 'NULL' => false, 'default' => '00:00:00'];
	$data['columns'][]     = ['name' => 'end_time', 'type' => 'time', 'NULL' => false, 'default' => '24:00:00'];
	$data['columns'][]     = ['name' => 'timezone', 'type' => 'varchar(255)', 'NULL' => false, 'default' => 'GMT'];
	$data['unique_keys'][] = ['name' => 'primary_key', 'columns' => 'id`, `report_id'];
	$data['keys'][]        = ['name' => 'report_id', 'columns' => 'report_id'];
	$data['type']          = 'InnoDB';
	$data['comment']       = 'holds a defined list of configuration parameters automatically being assigned to new data source items of a report';

	api_plugin_db_table_create('reportit', 'plugin_reportit_data_items', $data);

	/*
	 * Table `plugin_reportit_data_template_groups`
	 * - holds the definition of data template groups to aggregate different data templates
	 */
	$data              = [];
	$data['columns'][] = ['name' => 'id', 'type' => 'int(11)', 'NULL' => false, 'auto_increment' => true];
	$data['columns'][] = ['name' => 'template_id', 'type' => 'mediumint(8)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'name', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'description', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'generic_group_id', 'type' => 'varchar(32)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'elements', 'type' => 'varchar(510)', 'NULL' => false, 'default' => ''];
	$data['primary']   = 'id';
	$data['keys'][]    = ['name' => 'template_id', 'columns' => 'template_id'];
	$data['type']      = 'InnoDB';
	$data['comment']   = 'list of data template groups report template';

	api_plugin_db_table_create('reportit', 'plugin_reportit_data_template_groups', $data);

	/*
	 * Table `plugin_reportit_data_source_items`
	 * - keeps track of ds items per data source template that should be part of a report template
	 */
	$data                  = [];
	$data['columns'][]     = ['name' => 'id', 'type' => 'mediumint', 'unsigned' => true,	'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'template_id', 'type' => 'mediumint(8)', 'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'group_id', 'type' => 'mediumint(8)', 'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'data_template_id', 'type' => 'mediumint(8)', 'unsigned' => true,	'NULL' => false, 'default' => '0'];
	$data['columns'][]     = ['name' => 'data_source_name', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][]     = ['name' => 'data_source_alias', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][]     = ['name' => 'data_source_title', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][]     = ['name' => 'data_source_mp', 'type' => 'varchar(255)', 'NULL' => false, 'default' => '1'];
	$data['unique_keys'][] = ['name' => 'primary_key', 'columns' => 'id`, `template_id`, `data_template_id'];
	$data['keys'][]        = ['name' => 'data_template_id', 'columns' => 'data_template_id'];
	$data['type']          = 'InnoDB';
	$data['comment']       = 'list of selected ds items and settings per report template';

	api_plugin_db_table_create('reportit', 'plugin_reportit_data_source_items', $data);

	reportit_recreate_cache_tables();
}
