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
 * Runs the ReportIt schema/data upgrade steps for an existing install,
 * migrating tables and columns from older layouts up to the current
 * version. Called from reportit_check_upgrade() when the recorded DB
 * version differs from the INFO file version.
 *
 * @param string $old_version The plugin's currently-recorded database
 *                            version to upgrade from.
 *
 * @return void
 */
function reportit_system_upgrade(string $old_version): void {
	$default_engine = db_fetch_row("SHOW GLOBAL VARIABLES LIKE 'default_storage_engine'");

	if (!cacti_sizeof($default_engine)) {
		$default_engine = db_fetch_row("SHOW GLOBAL VARIABLES LIKE 'storage_engine'");
	}

	if (!is_array($default_engine)) {
		$default_engine = [];
	}

	if (cacti_sizeof($default_engine)) {
		$engine = $default_engine['Value'];
	} else {
		$engine = 'InnoDB';
	}

	if (cacti_version_compare($old_version, '1.0.0', '<')) {
		/* we do not support older version any longer - users having something below 0.7.4
		 * should upgrade ReportIt to 0.7.4, 0.7.5 or 0.7.5a first.
		 */
		db_execute('RENAME TABLE `reportit_cache_reports` TO `plugin_reportit_cache_reports`');
		db_execute("ALTER TABLE `plugin_reportit_cache_reports`
			CHANGE COLUMN `cache_id` `cache_id` VARCHAR(30) CHARACTER SET latin1 COLLATE latin1_swedish_ci NOT NULL default '',
			CHANGE COLUMN `last_run` `last_run` DATETIME NOT NULL default '1970-01-01 00:00:01',
			CHANGE COLUMN `runtime` `runtime` INT NOT NULL default '0',
			CHANGE COLUMN `public` `public` VARCHAR(2) NOT NULL default '',
			CHANGE COLUMN `start_date` `start_date` DATE NOT NULL default '1970-01-01',
			CHANGE COLUMN `end_date` `end_date` DATE NOT NULL default '1970-01-01',
			CHANGE COLUMN `sliding` `sliding` VARCHAR(2) NOT NULL default '',
			CHANGE COLUMN `present` `present` VARCHAR(2) NOT NULL default '',
			CHANGE COLUMN `scheduled` `scheduled` VARCHAR(2) NOT NULL default '',
			CHANGE COLUMN `autorrdlist` `autorrdlist` VARCHAR(2) NOT NULL default '',
			CHANGE COLUMN `auto_email` `auto_email` VARCHAR(2) NOT NULL default '',
			CHANGE COLUMN `subhead` `subhead` VARCHAR(255) NOT NULL default '',
			CHANGE COLUMN `in_process` `state` tinyint(1) NOT NULL default '0',
			MODIFY COLUMN `graph_permission` varchar(2) NOT NULL default 'on'");

		db_execute("UPDATE plugin_reportit_cache_reports SET `public` = 'on' where `public` = '1'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `public` = '' where `public` = '0'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `sliding` = 'on' where `sliding` = '1'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `sliding` = '' where `sliding` = '0'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `present` = 'on' where `present` = '1'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `present` = '' where `present` = '0'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `scheduled` = 'on' where `scheduled` = '1'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `scheduled` = '' where `scheduled` = '0'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `autorrdlist` = 'on' where `autorrdlist` = '1'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `autorrdlist` = '' where `autorrdlist` = '0'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `auto_email` = 'on' where `auto_email` = '1'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `auto_email` = '' where `auto_email` = '0'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `graph_permission` = 'on' where `graph_permission` = '1'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `graph_permission` = '' where `graph_permission` = '0'");

		db_execute('RENAME TABLE `reportit_cache_measurands` TO `plugin_reportit_cache_measurands`');

		db_execute("ALTER TABLE `plugin_reportit_cache_measurands`
			CHANGE COLUMN `cache_id` `cache_id` VARCHAR(30) NOT NULL default '',
			CHANGE COLUMN `visible` `visible` VARCHAR(2) NOT NULL default 'on',
			CHANGE COLUMN `spanned` `spanned` VARCHAR(2) NOT NULL default '',
			CHANGE COLUMN `cf` `cf` TINYINT(1) NOT NULL default '1'");

		db_execute("UPDATE plugin_reportit_cache_measurands SET `visible` = 'on' where `visible` = '1'");
		db_execute("UPDATE plugin_reportit_cache_measurands SET `visible` = '' where `visible` = '0'");
		db_execute("UPDATE plugin_reportit_cache_measurands SET `spanned` = 'on' where `spanned` = '1'");
		db_execute("UPDATE plugin_reportit_cache_measurands SET `spanned` = '' where `spanned` = '0'");

		db_execute('RENAME TABLE `reportit_cache_variables` TO `plugin_reportit_cache_variables`');
		db_execute("ALTER TABLE `plugin_reportit_cache_variables`
			CHANGE COLUMN `cache_id` `cache_id` VARCHAR(30) NOT NULL default '',
			CHANGE COLUMN `value` `value` float NOT NULL default '0' AFTER `min_value`");

		db_execute('RENAME TABLE `reportit_data_items` TO `plugin_reportit_data_items`');

		db_execute('RENAME TABLE `reportit_data_source_items` TO `plugin_reportit_data_source_items`');
		db_execute("ALTER TABLE `plugin_reportit_data_source_items`
			ADD COLUMN `group_id` mediumint(8) NOT NULL default '0' AFTER `template_id`,
			ADD COLUMN `data_template_id` mediumint(8) UNSIGNED NOT NULL default '0' AFTER `group_id`,
			ADD COLUMN `data_source_title` varchar(255) NOT NULL default '' AFTER `data_source_alias`,
			ADD COLUMN `data_source_mp` varchar(255) NOT NULL default '1' AFTER `data_source_title`");

		db_execute('RENAME TABLE `reportit_measurands` TO `plugin_reportit_measurands`');
		db_execute("ALTER TABLE `plugin_reportit_measurands`
			ADD COLUMN `group_id` int(11) NOT NULL default '0' AFTER `template_id`,
			MODIFY COLUMN `visible` varchar(2) NOT NULL default 'on',
			MODIFY COLUMN `spanned` varchar(2) NOT NULL default '',
			MODIFY COLUMN `cf` tinyint(1) NOT NULL default '1'");

		db_execute("UPDATE plugin_reportit_measurands SET `visible` = 'on' where `visible` = '1'");
		db_execute("UPDATE plugin_reportit_measurands SET `visible` = '' where `visible` = '0'");
		db_execute("UPDATE plugin_reportit_measurands SET `spanned` = 'on' where `spanned` = '1'");
		db_execute("UPDATE plugin_reportit_measurands SET `spanned` = '' where `spanned` = '0'");

		db_execute('RENAME TABLE `reportit_presets` TO `plugin_reportit_presets`');
		db_execute('RENAME TABLE `reportit_recipients` TO `plugin_reportit_recipients`');

		db_execute('RENAME TABLE `reportit_reports` TO `plugin_reportit_reports`');
		db_execute("ALTER TABLE `plugin_reportit_reports`
			MODIFY COLUMN `last_run` datetime NOT NULL default '1970-01-01 00:00:01',
			MODIFY COLUMN `start_date` date NOT NULL default '1970-01-01',
			MODIFY COLUMN `end_date` date NOT NULL default '1970-01-01',
			MODIFY COLUMN `public` varchar(2) NOT NULL default '',
			MODIFY COLUMN `sliding` varchar(2) NOT NULL default '',
			MODIFY COLUMN `present` varchar(2) NOT NULL default '',
			MODIFY COLUMN `scheduled` varchar(2) NOT NULL default '',
			MODIFY COLUMN `autorrdlist` varchar(2) NOT NULL default '',
			MODIFY COLUMN `auto_email` varchar(2) NOT NULL default '',
			CHANGE COLUMN `in_process` `state` tinyint(1) NOT NULL default '0',
			MODIFY COLUMN `graph_permission` varchar(2) NOT NULL default 'on',
			CHANGE COLUMN `subhead` `subhead` varchar(255) NOT NULL default '',
			MODIFY COLUMN `autoexport_no_formatting` varchar(2) NOT NULL default 'on'");

		db_execute("UPDATE plugin_reportit_reports SET `public` = 'on' where `public` = '1'");
		db_execute("UPDATE plugin_reportit_reports SET `public` = '' where `public` = '0'");
		db_execute("UPDATE plugin_reportit_reports SET `sliding` = 'on' where `sliding` = '1'");
		db_execute("UPDATE plugin_reportit_reports SET `sliding` = '' where `sliding` = '0'");
		db_execute("UPDATE plugin_reportit_reports SET `present` = 'on' where `present` = '1'");
		db_execute("UPDATE plugin_reportit_reports SET `present` = '' where `present` = '0'");
		db_execute("UPDATE plugin_reportit_reports SET `scheduled` = 'on' where `scheduled` = '1'");
		db_execute("UPDATE plugin_reportit_reports SET `scheduled` = '' where `scheduled` = '0'");
		db_execute("UPDATE plugin_reportit_reports SET `autorrdlist` = 'on' where `autorrdlist` = '1'");
		db_execute("UPDATE plugin_reportit_reports SET `autorrdlist` = '' where `autorrdlist` = '0'");
		db_execute("UPDATE plugin_reportit_reports SET `auto_email` = 'on' where `auto_email` = '1'");
		db_execute("UPDATE plugin_reportit_reports SET `auto_email` = '' where `auto_email` = '0'");
		db_execute("UPDATE plugin_reportit_reports SET `graph_permission` = 'on' where `graph_permission` = '1'");
		db_execute("UPDATE plugin_reportit_reports SET `graph_permission` = '' where `graph_permission` = '0'");
		db_execute("UPDATE plugin_reportit_reports SET `autoexport_no_formatting` = 'on' where `autoexport_no_formatting` = '1'");
		db_execute("UPDATE plugin_reportit_reports SET `autoexport_no_formatting` = '' where `autoexport_no_formatting` = '0'");

		db_execute('RENAME TABLE `reportit_rvars` TO `plugin_reportit_rvars`');
		db_execute('RENAME TABLE `reportit_templates` TO `plugin_reportit_templates`');
		db_execute("ALTER TABLE `plugin_reportit_templates`
			CHANGE COLUMN `description` `name` varchar(255) NOT NULL default '',
			ADD COLUMN `user_id` int(11) NOT NULL default '0' AFTER `name`,
			ADD COLUMN `modified_by` int(11) NOT NULL default '0' AFTER `user_id`,
			ADD COLUMN `last_modified` timestamp NOT NULL default CURRENT_TIMESTAMP AFTER `modified_by`,
			ADD COLUMN `description` varchar(255) NOT NULL default '' AFTER `last_modified`,
			MODIFY COLUMN `locked` varchar(2) NOT NULL default 'on',
			ADD COLUMN `enabled` varchar(2) NOT NULL default '' AFTER `locked`
		");
		db_execute("UPDATE plugin_reportit_templates SET `locked` = 'on' WHERE `locked` = '1'");
		db_execute("UPDATE plugin_reportit_templates SET `locked` = '' WHERE `locked` = '0'");
		db_execute("UPDATE plugin_reportit_templates SET `enabled` = 'on' WHERE `locked` != 'on'");

		db_execute("CREATE TABLE IF NOT EXISTS `plugin_reportit_data_template_groups` (
			`id` int(11) NOT NULL auto_increment,
			`template_id` mediumint(8) NOT NULL default '0',
			`name` varchar(255) NOT NULL default '',
			`description` varchar(255) NOT NULL default '',
			`generic_group_id` varchar(32) NOT NULL default '',
			`elements` varchar(510) NOT NULL default '',
			PRIMARY KEY (`id`),
			KEY `template_id` (`template_id`))
			ENGINE=$engine
			COMMENT='Table that Contains Data Template Group Definitions'");

		db_execute('RENAME TABLE `reportit_variables` TO `plugin_reportit_variables`');
	}

	if (cacti_version_compare($old_version, '1.0.2', '<')) {
		// migrate existing result tables
		// $result_tables = db_fetch_assoc("SHOW TABLES FROM `$database_default` LIKE 'reportit_result%'");
		// (result-table migration no longer applicable; the source fetch above is
		//  disabled, so the original rename loop over $result_tables was dead code)
	}

	if (cacti_version_compare($old_version, '1.1.0', '<')) {
		db_execute("UPDATE `plugin_reportit_templates` SET
			last_modified = IF(CAST(last_modified as CHAR) = '0000-00-00 00:00:00', '1970-01-01 00:00:00', last_modified)");

		db_execute("ALTER TABLE `plugin_reportit_templates`
			CHANGE COLUMN `last_modified` `last_modified` TIMESTAMP NOT NULL default CURRENT_TIMESTAMP,
			ADD COLUMN `author` varchar(100) NOT NULL default '' AFTER `last_modified`,
			ADD COLUMN `version` varchar(10) NOT NULL default '' AFTER `author`");

		db_execute("UPDATE `plugin_reportit_templates` SET
			last_modified = IF(CAST(last_modified as CHAR) = '1970-01-01 00:00:00', NULL, last_modified)");

		db_execute("UPDATE `plugin_reportit_reports` SET
			last_run = IF(CAST(last_run as CHAR) = '0000-00-00 00:00:00', '1970-01-01 00:00:00', last_run),
			start_date = IF(CAST(start_date AS CHAR) = '0000-00-00', '1970-01-01', start_date),
			end_date = IF(CAST(end_date AS CHAR)= '0000-00-00', '1970-01-01', end_date)");

		db_execute('ALTER TABLE `plugin_reportit_reports`
			CHANGE COLUMN `last_run` `last_run` DATETIME NULL default NULL,
			CHANGE COLUMN `start_date` `start_date` DATE NULL default NULL,
			CHANGE COLUMN `end_date` `end_date` DATE NULL default NULL');

		db_execute("UPDATE `plugin_reportit_reports` SET
			last_run = IF(CAST(last_run as CHAR) = '1970-01-01 00:00:00', NULL, last_run),
			start_date = IF(CAST(start_date AS CHAR) = '1970-01-01', NULL, start_date),
			end_date = IF(CAST(end_date AS CHAR)= '1970-01-01', NULL, end_date)");

		db_execute('ALTER TABLE `plugin_reportit_reports`
			ADD COLUMN `last_state` TIMESTAMP NOT NULL default CURRENT_TIMESTAMP AFTER `last_run`');

		// Fix partial renaming that occurred in 1.0.x
		db_execute("UPDATE `plugin_reportit_templates`
			SET `name` = `description`
			WHERE `name` = ''");

		db_execute("UPDATE `plugin_reportit_templates`
			SET `description` = `name`
			WHERE `description` = ''");

		// Fix ON/OFF statuses that were corrupted in 1.0.x
		db_execute("UPDATE plugin_reportit_reports SET `public` = 'on' where `public` = '1'");
		db_execute("UPDATE plugin_reportit_reports SET `public` = '' where `public` = '0'");
		db_execute("UPDATE plugin_reportit_reports SET `sliding` = 'on' where `sliding` = '1'");
		db_execute("UPDATE plugin_reportit_reports SET `sliding` = '' where `sliding` = '0'");
		db_execute("UPDATE plugin_reportit_reports SET `present` = 'on' where `present` = '1'");
		db_execute("UPDATE plugin_reportit_reports SET `present` = '' where `present` = '0'");
		db_execute("UPDATE plugin_reportit_reports SET `scheduled` = 'on' where `scheduled` = '1'");
		db_execute("UPDATE plugin_reportit_reports SET `scheduled` = '' where `scheduled` = '0'");
		db_execute("UPDATE plugin_reportit_reports SET `autorrdlist` = 'on' where `autorrdlist` = '1'");
		db_execute("UPDATE plugin_reportit_reports SET `autorrdlist` = '' where `autorrdlist` = '0'");
		db_execute("UPDATE plugin_reportit_reports SET `auto_email` = 'on' where `auto_email` = '1'");
		db_execute("UPDATE plugin_reportit_reports SET `auto_email` = '' where `auto_email` = '0'");
		db_execute("UPDATE plugin_reportit_reports SET `graph_permission` = 'on' where `graph_permission` = '1'");
		db_execute("UPDATE plugin_reportit_reports SET `graph_permission` = '' where `graph_permission` = '0'");

		db_execute("UPDATE plugin_reportit_cache_reports SET `public` = 'on' where `public` = '1'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `public` = '' where `public` = '0'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `sliding` = 'on' where `sliding` = '1'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `sliding` = '' where `sliding` = '0'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `present` = 'on' where `present` = '1'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `present` = '' where `present` = '0'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `scheduled` = 'on' where `scheduled` = '1'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `scheduled` = '' where `scheduled` = '0'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `autorrdlist` = 'on' where `autorrdlist` = '1'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `autorrdlist` = '' where `autorrdlist` = '0'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `auto_email` = 'on' where `auto_email` = '1'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `auto_email` = '' where `auto_email` = '0'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `graph_permission` = 'on' where `graph_permission` = '1'");
		db_execute("UPDATE plugin_reportit_cache_reports SET `graph_permission` = '' where `graph_permission` = '0'");

		db_execute("UPDATE plugin_reportit_measurands SET `visible` = 'on' where `visible` = '1'");
		db_execute("UPDATE plugin_reportit_measurands SET `visible` = '' where `visible` = '0'");
		db_execute("UPDATE plugin_reportit_measurands SET `spanned` = 'on' where `spanned` = '1'");
		db_execute("UPDATE plugin_reportit_measurands SET `spanned` = '' where `spanned` = '0'");

		db_execute("UPDATE plugin_reportit_cache_measurands SET `visible` = 'on' where `visible` = '1'");
		db_execute("UPDATE plugin_reportit_cache_measurands SET `visible` = '' where `visible` = '0'");
		db_execute("UPDATE plugin_reportit_cache_measurands SET `spanned` = 'on' where `spanned` = '1'");
		db_execute("UPDATE plugin_reportit_cache_measurands SET `spanned` = '' where `spanned` = '0'");

		db_execute("UPDATE plugin_reportit_templates SET `locked` = 'on' WHERE `locked` = '1'");
		db_execute("UPDATE plugin_reportit_templates SET `locked` = '' WHERE `locked` = '0'");
		db_execute("UPDATE plugin_reportit_templates SET `enabled` = 'on' WHERE `locked` != 'on'");
	}

	if (cacti_version_compare($old_version, '1.1.1', '<')) {
		db_execute("ALTER TABLE `plugin_reportit_cache_reports`
			ADD COLUMN `autoexport_max_records` smallint(6) NOT NULL default '0' AFTER `autoexport`,
			ADD COLUMN `autoexport_no_formatting` varchar(2) NOT NULL default 'on' AFTER `autoexport_max_records`,
			CHANGE COLUMN `last_run` `last_run` datetime NULL default NULL,
			CHANGE COLUMN `start_date` `start_date` date NULL default NULL,
			CHANGE COLUMN `end_date` `end_date` date NULL default NULL,
			DROP COLUMN `template_name`,
			DROP COLUMN `data_template_alias`,
			DROP COLUMN `owner`");

		db_execute("ALTER TABLE `plugin_reportit_templates`
			MODIFY COLUMN `author` varchar(255) NOT NULL default '',
			DROP COLUMN `data_template_alias`");
	}

	if (cacti_version_compare($old_version, '2.0', '<')) {
		if (!db_column_exists('plugin_reportit_reports', 'site_id')) {
			db_execute('ALTER TABLE `plugin_reportit_reports`
				ADD COLUMN notify_list INT UNSIGNED NOT NULL default 0 AFTER email_format,
				ADD COLUMN site_id INT UNSIGNED NOT NULL default 0 AFTER template_id');
		}

		if (!db_column_exists('plugin_reportit_cache_reports', 'site_id')) {
			db_execute('ALTER TABLE `plugin_reportit_cache_reports`
				ADD COLUMN notify_list INT UNSIGNED NOT NULL default 0 AFTER email_format,
				ADD COLUMN site_id INT UNSIGNED NOT NULL default 0 AFTER template_id');
		}

		if (!db_column_exists('plugin_reportit_cache_reports', 'last_state')) {
			db_execute('ALTER TABLE `plugin_reportit_cache_reports`
				ADD COLUMN last_state timestamp NOT NULL default CURRENT_TIMESTAMP AFTER last_run,
				ADD COLUMN template_name varchar(64) NOT NULL default "",
				ADD COLUMN data_template_alias varchar(255) NOT NULL default "",
				ADD COLUMN owner varchar(30) NOT NULL default ""');
		}

		if (!db_column_exists('plugin_reportit_cache_measurands', 'group_id')) {
			db_execute('ALTER TABLE `plugin_reportit_cache_measurands`
				ADD COLUMN group_id int(11) NOT NULL default 0 AFTER template_id');
		}

		db_execute('UPDATE plugin_realms SET file="reports.php,view.php" WHERE plugin="reportit" AND file LIKE "%reports.php%"');
		db_execute('UPDATE plugin_realms SET file="templates.php" WHERE plugin="reportit" AND file LIKE "%templates.php%"');
		db_execute('UPDATE plugin_realms SET file="view.php" WHERE plugin="reportit" AND file LIKE "view.php%"');
	}

	// cacti 1.3.0 compatibility
	if (cacti_version_compare($old_version, '3.0', '<')) {
		if (!db_column_exists('plugin_reportit_reports', 'enabled')) {
			db_execute('ALTER TABLE `plugin_reportit_reports`
				CHANGE COLUMN description name varchar(128) NOT NULL default "",
				CHANGE COLUMN scheduled enabled char(2) NOT NULL default "",
				MODIFY COLUMN last_run TIMESTAMP default NULL');
		}

		if (!db_column_exists('plugin_reportit_cache_reports', 'enabled')) {
			db_execute('ALTER TABLE `plugin_reportit_cache_reports`
				MODIFY COLUMN name varchar(128) NOT NULL default "",
				CHANGE COLUMN scheduled enabled char(2) NOT NULL default "",
				MODIFY COLUMN last_run timestamp default NULL');
		}

		db_execute('ALTER TABLE `plugin_reportit_templates`
			MODIFY COLUMN name varchar(128) NOT NULL default ""');

		if (db_column_exists('plugin_reportit_measurands', 'description')) {
			db_execute('ALTER TABLE `plugin_reportit_measurands`
				CHANGE COLUMN description name varchar(128) NOT NULL default ""');
		}

		db_execute('ALTER TABLE `plugin_reportit_variables`
			MODIFY COLUMN name varchar(128) NOT NULL default ""');

		db_execute_prepared('UPDATE plugin_realms
			SET file = "reportit.php,rrdlist.php,items.php,run.php"
			WHERE file = "reports.php,rrdlist.php,items.php,run.php"');

		// migrate to the cacti scheduler syntax
		$alters = '';

		$columns = [
			'sched_type'   => "ADD COLUMN `sched_type` int(10) unsigned NOT NULL default '0' AFTER name",
			'run_limit'    => "ADD COLUMN `run_limit` int(10) unsigned default '0' AFTER sched_type",
			'start_at'     => 'ADD COLUMN `start_at` varchar(20) default NULL AFTER run_limit',
			'next_start'   => "ADD COLUMN `next_start` timestamp NOT NULL default '0000-00-00 00:00:00' AFTER start_at",
			'recur_every'  => "ADD COLUMN `recur_every` int(10) unsigned default '1' AFTER next_start",
			'day_of_week'  => 'ADD COLUMN `day_of_week` varchar(45) default NULL AFTER recur_every',
			'month'        => 'ADD COLUMN `month` varchar(45) default NULL AFTER day_of_week',
			'day_of_month' => 'ADD COLUMN `day_of_month` varchar(45) default NULL AFTER month',
			'monthly_week' => 'ADD COLUMN `monthly_week` varchar(45) default NULL AFTER day_of_month',
			'monthly_day'  => 'ADD COLUMN `monthly_day` varchar(45) default NULL AFTER monthly_week',
			'last_runtime' => "ADD COLUMN `last_runtime` double NOT NULL default '0' AFTER monthly_day",
			'last_started' => "ADD COLUMN `last_started` timestamp NOT NULL default '0000-00-00 00:00:00' AFTER last_runtime",
			'last_status'  => "ADD COLUMN `last_status` varchar(128) NOT NULL default '' AFTER last_started",
			'email'        => 'ADD COLUMN `email` text default NULL AFTER email_format',
			'bcc'          => 'ADD COLUMN `bcc` text default NULL AFTER email',
		];

		foreach ($columns as $column => $alter) {
			if (!db_column_exists('plugin_reportit_reports', $column)) {
				$alters .= ($alters != '' ? ', ' : '') . $alter;
			}
		}

		$indexes = [
			'last_started' => 'ADD INDEX `last_started` (`last_started`)',
			'next_start'   => 'ADD INDEX `next_start` (`next_start`)'
		];

		foreach ($indexes as $index => $alter) {
			if (!db_index_exists('plugin_reportit_reports', $index)) {
				$alters .= ($alters != '' ? ', ' : '') . $alter;
			}
		}

		if ($alters != '') {
			db_execute("ALTER TABLE plugin_reportit_reports $alters");
		}

		if (db_column_exists('plugin_reportit_reports', 'last_run')) {
			$reports = db_fetch_assoc('SELECT * FROM plugin_reportit_reports');

			// Legacy Scheduling columns and the migration plan
			// frequency - The send frequency
			// -  daily     => Daily     - Preserve
			// -  weekly    => Weekly    - Preserve
			// -  monthly   => Monthly   - Preserve
			// -  quarterly => Quarterly - Preserve
			// -  yearly    => Yearly    - Remove

			// Preious design is that on the first day of each of the aformentioned
			// frequencies at midnight, the report would run.

			// frequency   | varchar(255) => The send frequency always the first day of as midnight
			// last_run    | timestamp   => Equivalent to last_start in scheduling interface
			// last_state  | timestamp   => Not used column.  Seems confusing
			// runtime     | int(11)     => The last runtime for the report

			if (cacti_sizeof($reports)) {
				// Get the enabled status and store
				foreach ($reports as $r) {
					$enabled[$r['id']] = $r['enabled'];
				}

				db_execute('ALTER TABLE plugin_reportit_reports DROP COLUMN enabled');
				db_execute('ALTER TABLE plugin_reportit_reports ADD COLUMN enabled char(2) NOT NULL default "" AFTER name');

				db_execute('ALTER TABLE plugin_reportit_reports DROP COLUMN state, DROP COLUMN last_state');
				db_execute('ALTER TABLE plugin_reportit_reports
					ADD COLUMN state tinyint(1) unsigned NOT NULL default "0" AFTER enabled,
					ADD COLUMN last_state timestamp default NULL AFTER state');

				foreach ($reports as $r) {
					switch($r['frequency']) {
						case 'daily':
							db_execute_prepared('UPDATE plugin_reportit_reports
								SET sched_type = ?,
								enabled = ?,
								recur_every = ?,
								next_start = ?,
								last_started = ?
								WHERE id = ?',
								[
									2,
									$enabled[$r['id']],
									1,
									date('Y-m-d 00:00:00', time() + 86400),
									$r['last_run'],
									$r['id']
								]
							);

							break;
						case 'weekly':
							db_execute_prepared('UPDATE plugin_reportit_reports
								SET sched_type = ?,
								enabled = ?,
								recur_every = ?,
								day_of_week = ?,
								next_start = ?,
								last_started = ?
								WHERE id = ?',
								[
									3,
									$enabled[$r['id']],
									1,
									1,
									date('Y-m-d 00:00:00', time() + 86400),
									$r['last_run'],
									$r['id']
								]
							);

							break;
						case 'monthly':
							db_execute_prepared('UPDATE plugin_reportit_reports
								SET sched_type = ?,
								enabled = ?,
								month = ?,
								day_of_month = ?,
								next_start = ?,
								last_started = ?
								WHERE id = ?',
								[
									4,
									$enabled[$r['id']],
									'1,2,3,4,5,6,7,8,9,10,11,12',
									1,
									date('Y-m-d 00:00:00', time() + 86400),
									$r['last_run'],
									$r['id']
								]
							);

							break;
						case 'quarterly':
							db_execute_prepared('UPDATE plugin_reportit_reports
								SET sched_type = ?,
								enabled = ?,
								month = ?,
								day_of_month = ?,
								next_start = ?,
								last_started = ?
								WHERE id = ?',
								[
									4,
									$enabled[$r['id']],
									'1,4,7,10',
									1,
									date('Y-m-d 00:00:00', time() + 86400),
									$r['last_run'],
									$r['id']
								]
							);

							break;
						case 'yearly':  // Yearly
							cacti_log(sprintf('WARNING: Yearly Reports are no longer supported.  Disabling Report \'%s\'', $r['name']), false, 'INSTALL');

							db_execute_prepared('UPDATE plugin_reportit_reports
								SET sched_type = 1,
								enabled = "",
								next_start = ?,
								last_started = ?
								WHERE id = ?',
								[
									$r['mailtime'],
									$r['lastsent'],
									$r['id']
									]
							);

							break;
					}
				}
			} else {
				db_execute('ALTER TABLE plugin_reportit_reports DROP COLUMN enabled');
				db_execute('ALTER TABLE plugin_reportit_reports ADD COLUMN enabled char(2) NOT NULL default "" AFTER name');

				db_execute('ALTER TABLE plugin_reportit_reports DROP COLUMN state, DROP COLUMN last_state');
				db_execute('ALTER TABLE plugin_reportit_reports
					ADD COLUMN state tinyint(1) unsigned NOT NULL default "0" AFTER enabled,
					ADD COLUMN last_state timestamp default NULL AFTER state');
			}

			$drop_columns = [
				'frequency',
				'last_run',
				'runtime',
				'autoexport',
				'autoexport_max_records',
				'autoexport_no_formatting',
				'autoarchive'
			];

			$alters = '';

			foreach ($drop_columns as $c) {
				if (db_column_exists('plugin_reportit_reports', $c)) {
					$alters .= ($alters != '' ? ', ' : '') . "DROP COLUMN `$c`";
				}
			}

			if ($alters != '') {
				db_execute("ALTER TABLE plugin_reportit_reports $alters");
			}
		}

		reportit_recreate_cache_tables();
	}

	if (cacti_version_compare($old_version, '4.0', '<')) {
		/*
		 * The 2.x schedule migration set no start, which the scheduler needs,
		 * and seeded next_start with tomorrow whatever the days or months
		 * were.  The seed becomes the start, and the next run is the first
		 * one of the schedule from then on.
		 */
		$migrated = db_fetch_assoc("SELECT *
			FROM plugin_reportit_reports
			WHERE sched_type > 1
			AND (start_at IS NULL OR start_at = '')");

		foreach ((array) $migrated as $report) {
			$seed = strtotime((string) $report['next_start']);

			$report['start_at'] = date('Y-m-d H:i:s', $seed !== false && $seed > 0 ? $seed : strtotime('tomorrow'));

			$next = reportit_compat_scheduler_next_run($report, time());

			if ($next === false) {
				cacti_log(sprintf("WARNING: The schedule of ReportIt Report '%s' RIReport[%d] never runs, so the report was left unscheduled", $report['name'] ?? '', $report['id']), false, 'REPORTIT');
			}

			db_execute_prepared('UPDATE plugin_reportit_reports
				SET start_at = ?, next_start = ?
				WHERE id = ?',
				[$report['start_at'], $next === false ? '0000-00-00 00:00:00' : date('Y-m-d H:i:s', $next), $report['id']]);
		}

		// a 3.0 install, unlike a 3.0 upgrade, left out the report's own recipients
		if (!db_column_exists('plugin_reportit_reports', 'email')) {
			db_execute('ALTER TABLE plugin_reportit_reports
				ADD COLUMN `email` text default NULL AFTER email_format,
				ADD COLUMN `bcc` text default NULL AFTER email');
		}

		reportit_upgrade_realms();
	}

	if (cacti_version_compare($old_version, '4.0.2', '<')) {
		// the attempts to send a scheduled report again after its mail failed, and the time of the next one
		if (!db_column_exists('plugin_reportit_reports', 'retry_count')) {
			db_execute("ALTER TABLE plugin_reportit_reports
				ADD COLUMN `retry_count` tinyint(3) unsigned NOT NULL default '0' AFTER last_status");
		}

		if (!db_column_exists('plugin_reportit_reports', 'retry_time')) {
			db_execute("ALTER TABLE plugin_reportit_reports
				ADD COLUMN `retry_time` bigint(20) unsigned NOT NULL default '0' AFTER retry_count");
		}
	}
}

/**
 * Separates the Report Viewing realm from the Create Reports realm.
 *
 * Before 4.0 both realms listed view.php, which Cacti cannot tell apart: the
 * Report Viewing realm was merged into Create Reports on install, so view.php
 * was only reachable through Create Reports.  Create Reports keeps reportit.php
 * alone, and the Report Viewing realm, created when it is missing, is given to
 * every user and group holding Create Reports, so nobody loses access to the
 * reports.
 *
 * @return void
 */
function reportit_upgrade_realms(): void {
	$create = (int) db_fetch_cell_prepared("SELECT id
		FROM plugin_realms
		WHERE plugin = ?
		AND (file LIKE '%reportit.php%' OR file LIKE '%reports.php%')
		ORDER BY id
		LIMIT 1",
		['reportit']);

	if ($create <= 0) {
		return;
	}

	db_execute_prepared('UPDATE plugin_realms
		SET file = ?, display = ?
		WHERE id = ?',
		['reportit.php', 'ReportIt - Create Reports', $create]);

	$view = (int) db_fetch_cell_prepared('SELECT id
		FROM plugin_realms
		WHERE plugin = ?
		AND file = ?',
		['reportit', 'view.php']);

	if ($view <= 0) {
		$view = (int) sql_save([
			'id'      => 0,
			'plugin'  => 'reportit',
			'file'    => 'view.php',
			'display' => 'ReportIt - Report Viewing',
		], 'plugin_realms');
	}

	// Create Reports no longer reaches view.php, so its holders get Report Viewing, new or not
	if ($view <= 0) {
		cacti_log('WARNING: Unable to create the ReportIt - Report Viewing realm', false, 'REPORTIT');

		return;
	}

	db_execute_prepared('INSERT IGNORE INTO user_auth_realm
		(realm_id, user_id)
		SELECT ?, user_id
		FROM user_auth_realm
		WHERE realm_id = ?',
		[$view + 100, $create + 100]);

	db_execute_prepared('INSERT IGNORE INTO user_auth_group_realm
		(realm_id, group_id)
		SELECT ?, group_id
		FROM user_auth_group_realm
		WHERE realm_id = ?',
		[$view + 100, $create + 100]);
}
