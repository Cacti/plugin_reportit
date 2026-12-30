# ChangeLog

--- develop ---

* issue#208: Add the data sources of a Site or a Device Template to a report with an automatic list; with either filter the list was never changed
* issue#208: Show each data source once in the data items of a report, also when other reports use it, and list those as not included
* issue#208: Read the speed of an interface as a number, so maxValue is right for interfaces of 10 Gbit/s and more, and never use the speed of the item before
* issue#208: Search the report viewer and the template list by name without an SQL error
* issue#208: Delete metrics from the metric list, which posted to a page that no longer exists, and return to the metrics or variables of the template afterwards
* issue#208: Name the reports deleted with a template and the metrics to delete on the confirmation pages
* issue#208: Show the template names when a report is created, the schedule and the subheads of a report on its page, and the report and metric names in the exports
* issue#208: Copy the variable values when a report is duplicated, and show the copy as a report that has not run
* issue#208: Export a CSV without stray `<Row>` lines and with every cell of every line quoted, so a separator or a quote in a name no longer splits it; texts that start like a formula are marked as text, and numbers stay numbers
* issue#208: Show only the metric chosen on the report page, and export only that metric to CSV and SML
* issue#208: Take the last full week for "Last Week (Mon - Sun)" when a report runs on a Sunday, where it took the current week
* issue#208: Style the data source link of the report list, and turn the metric rounding on again when a data type that uses it is chosen
* issue#208: List, add and use only data sources that the owner of a report may view: on the pages, in automatic lists and when a report runs; a data item the owner may not view stays in the report, is marked in the list and is left out of the results
* issue#208: Show, export and mail the stored results of a report only for devices its owner may view at that time, also when a mail is sent again; hiding results deletes nothing, a later run stores only the results it may use, and a run that may use no data item keeps the results and the time of the last run
* issue#208: Use a data source without a device when Cacti shows one of its graphs to the owner of the report, and list such data sources in the data items of a report
* issue#208: Name a report whose owner was deleted in the Cacti log instead of running it. Upgrade note: such a report is no longer run and its results are not shown until a report manager takes ownership of it or gives it another owner
* issue#208: Show the names of data sources on the data item pages of a report only when the current user may view them; whoever may open a report sees the names in its results
* issue#208: Let only a report manager turn off "Enable Use of Graph Permissions", which had no effect before, and only for a report that a report manager owns; the report then uses the data sources of every device, and everyone who may open or receive it sees them. Taking ownership of a report turns it on
* issue#208: Check the ReportIt permissions of a user as Cacti does, so only enabled groups count
* issue#208: Show only the user's own reports in the report viewer unless public reports are chosen
* issue#208: Escape the stored settings of a data item on the Copy Settings page, in the data item list and in the Top 10 graphs, and save the settings of a data item only when the report has it
* issue#208: Copy the settings of a data item from the database, so they are no longer lost when its name or subhead has a quote
* issue#206: On Cacti 1.2, send a report again, instead of dropping it, when its queue entry or notification list cannot be read and nothing was delivered
* issue#204: Do not send a scheduled report again to recipients who already received it when another recipient was refused
* security#200: Accept the report and template bulk actions and the template import only as a POST, which Cacti's CSRF token check covers
* issue#200: Remove and add report email recipients by POST with the CSRF token, so the remove link works where Cacti refuses it by GET and the add button, whose GET request was never read, adds the recipient
* issue#196: Show the names of all reports and data items of a ReportIt message in the Cacti log, and link data items to their edit page instead of a page that was removed

--- 4.1 ---

* security#192: Remove the code that read and wrote report archives and the bundled PclZip library it used: its folder setting no longer exists, so the report graph link could look for an archive in the root folder of the file system. Archives written by earlier versions are left where they are
* security#193: Check the text of a metric formula again right before it is calculated, so only numbers, operators, brackets, commas and the formula functions are ever calculated; a formula that is refused or cannot be calculated, such as a division by zero, has no result instead of ending the report run, and the run logs one message per metric that names the report and the reason
* security#193: Read a metric formula name by name when it is checked, so it can only hold whole allowed names, and a name without parameters cannot be followed by a parenthesis
* issue#189: Show a validation error when a dropdown variable has a blank or nonnumeric bound instead of failing during the step calculation
* issue#193: Replace every use of a name in a metric formula once and as a whole, so `AVG*AVG` is calculated, the variable `nan` no longer changes other names that hold it, and one data source name can be the start of another
* issue#193: Put negative values in a metric formula in brackets, so `f_max-f_min` is calculated when `f_min` is negative
* issue#193: Calculate `f_sd`, which always ended with an error, and `f_xth(100)`
* issue#193: Give no result to a metric that uses one that could not be calculated
* issue#193: Show a metric without a result as NA on the report page, where it ended with an error, in its summary rows and in every export, and show a result of 0 as 0 instead of NA
* issue#193: Show the report page without a summary row when the summary asked for does not exist, where it ended with an error
* issue#193: Refuse `NAN`, `INF`, `NULL` and the names of the plugin's variables as the abbreviation of a new or imported metric, as they already have a meaning in a formula
* issue#193: Remove `f_nan` and `f_mode` from the formula help, as they were never calculated
* issue#194: Send a scheduled report again when the mail server refuses its mail, as Cacti 1.2.32 does for its own reports (Cacti/cacti#9902): it is tried three more times, after 5, 15 and 45 minutes, with the results of the run whose mail failed, so a sliding report still delivers the period it was run for, and then waits for its next scheduled run, which also comes first when it is due before a retry; saving a report or its email settings, adding recipients, enabling, duplicating or running a report starts over. Cacti 1.3 does not say whether a mail was sent, so there a refused mail still waits for the next run

--- 4.0.1 ---

* security#181: Check report ownership on every report action for users without ReportIt administration: the bulk action confirmation pages list only the user's own reports, the data item pages open only the items of the report being edited, the report graph link follows the report view permission, and only a report manager can change a report's owner
* issue#185: Fix saving a report template through its edit form: the form posted its fields as `template_name`, `template_description` and so on while the save read `name`, `description` and the other column names, so every save was refused; the form fields now carry the column names, and the save keys the template's data sources by `data_source_name` and stores them with the template's data template, replacing the rows older saves left without one instead of adding a second row. Saving a report variable now checks its default value, maximum and drop-down stepping under the names the variable form posts, and saving a report's presets no longer reads a time zone the form leaves out
* issue#184: Declare the PHP version the plugin needs: `INFO` now says `php = 8.1` (the plugin uses first-class callable syntax, added in PHP 8.1, and nothing newer; `composer.json` still says 8.3), and `setup.php` refuses to install, upgrade or enable the plugin on an older PHP, with a translated error in the web UI, CLI output and Cacti log instead of a parse error, as Thold does; `compat` is unchanged

--- 4.0 ---

* security: Check every metric formula and abbreviation of an imported template with the metric form's rules and remove the template again when one is refused, and check the formulas before a report runs, since formulas are calculated with eval(); a Manage Reports user could otherwise run commands on the Cacti server through an uploaded template
* security: Write only numbers into a metric formula when it is calculated, so maxValue, maxRRDValue and the data query variables, which come from what a device reports over SNMP, can no longer carry code into eval(); compare in f_cmp() without eval()
* security: Bind the data template id and data source names of an uploaded template instead of placing them in the SQL text, which let a Manage Reports user read the user table through the import summary
* security: Let a Create Reports user run, delete, duplicate, enable, disable and edit the data items of only their own reports through the bulk actions, and offer Take Ownership only to report managers
* security: Allow a report export only to the users who may view the report, and only in a listed format
* security: Escape report, recipient, data source, metric and variable names on the report, report edit, email, metric and variable pages and in the report graph
* security: Escape report, template and data source names in page titles and on the data source copy and template delete confirmation pages; escape stored template, metric, variable and data source values in the report, data source, variable and metric lists and the template import summary, variable descriptions on the report form, and as XML in the SpreadsheetML export and the XML export header
* security: Anchor the tab check of the report pages and escape the tab when it is printed, which allowed reflected script
* security: Sort the report list only by a listed column, which allowed SQL in the sort column
* security: Escape the metric formula in its edit textarea, and bind the metric abbreviation in the formula dependency lookups instead of placing it in the SQL text
* security: Validate the data source ids posted with a report template and bind them, and the data source names checked against the measurand formulas, instead of placing them in the SQL text; escape template, report and variable names on the bulk action confirmation pages and validate the posted `drp_action` on the template pages
* security: Move the plugin's remaining inline event handlers to CSP-safe bindings so the pages no longer trip Cacti's Content-Security-Policy script-src-attr directive: the confirmation-page Cancel buttons use the `cactiReturnTo` class, the filter rows selects are bound via change() in their ready blocks, and the template calc-syntax links use a delegated `reportitAddCalc` handler
* security: Add a version-safe CSP nonce (`plugin_reportit_csp_nonce()`) to every inline `<script>` tag so pages stay compatible with Cacti's Content-Security-Policy nonce enforcement, while falling back cleanly on older Cacti releases that lack the `CactiSecureHeaders` class
* issue: Point the report links on the template delete confirmation and in the report run messages at the report edit pages
* issue#173: Build each working-hours shift from its calendar day, so a daylight saving change inside the reporting period keeps the configured start and end times and no longer drops the last day in spring
* issue#122: Stop Cacti merging the Report Viewing realm into Create Reports on install by no longer listing view.php in both; the upgrade separates them and gives Report Viewing to every user and group holding Create Reports
* issue#121: Split the rrdtool fetch output on any line ending instead of PHP_EOL and read its timestamps as integers, so reports no longer fail where the two differ, such as on Windows
* issue#119: Show the reason a metric could not be saved on the metric page and keep what was entered, instead of an empty formula and a generic error
* issue#62: Match the data sources of an imported template to the data template chosen on import, which were matched to an empty request value and lost, and offer a local data template with the same data sources when the exporting system's data template id is not one
* issue: Let the owner of a private report open and change it, which a string to integer comparison of the owner refused
* issue: Rename xml_to_array() to reportit_xml_to_array(), which clashed with the function of the same name in Cacti's lib/import.php
* issue: Fix every report run stopping with a TypeError in get_template_status() and in the rrdtool fetch parsing, which also got the plugin disabled
* issue: Fix saving a report with Public or Sliding Time Frame unchecked, and let Up To The Day of Calculation be cleared again
* issue: Give the reports migrated from 2.x the start their schedule migration left out, so the scheduler runs them
* issue: Add the report email and bcc columns that a fresh 3.0 install left out, which the scheduler and the Email tab need
* issue: Stop the poller hook ending the Cacti poller on its first run
* issue: Fix the legacy weekly, monthly and quarterly schedule migration, which failed on missing commas and left those reports unscheduled
* issue: Keep the addresses typed into a report when it also has recipients, and count the dispatched reports in the poller stats
* issue#162: Fix misspelled `'reporit'` gettext text domain in `templates.php`, pass the `'reportit'` text domain to the email recipient labels in `lib/const_reports.php` and the `'Name'` column in `templates.php` that had no domain, add a test that every translation helper call passes the plugin text domain, fix English description typos in `lib/const_reports.php`, refresh `locales/po/cacti.pot`, and remove orphan `locales/LC_MESSAGES/ka.mo`
* issue: Fix the `reportsit.php` typo in the navigation entries and the General Administration role (so it now grants the Create Reports realm), and remove the realm and navigation entries for the nonexistent `charts.php`
* issue: ReportIt was not properly parsing maxRRDValues of |query_ifSpeed| and |query_ifHighSpeed|
* issue: Fix the bulk "Add Data Source" action, which never added the selected items because `api_reportit_add_data_source()` was missing its `$selected_items` argument
* issue: Fix a report-template data-source lookup that passed a prepared-statement placeholder to `db_fetch_assoc()` (now uses `db_fetch_assoc_prepared()`)
* issue: Fix measurand formula-rename dependency propagation broken by a `$dependences`/`$dependencies` variable typo
* issue: Guard the undefined `show_export_wizard()` call reachable via the export action
* feature: Run on Cacti 1.2.32 and later as well as Cacti 1.3, with ReportIt's own copy of the Cacti 1.3 scheduler and report queue on Cacti 1.2, kept separate from FlowView's
* feature: Test against Cacti 1.2.x as well as Cacti develop in CI
* feature: Remove the unused send_scheduled_email(), which needed Cacti 1.3
* feature: Refresh the README release and compatibility table, installation guidance and the realm descriptions
* feature: Add unit, database and end-to-end tests for the report template save and the bulk action confirmation pages, and serve Cacti in CI for the end-to-end tests
* feature: Correct template-wizard switch-label spacing to pass the PHP formatting check
* feature: Run the CI poller with the shared runner group so RRD files and structured directories pass permission verification
* feature: Measure CI coverage with xdebug instead of pcov so the plugin's own sources are instrumented (pcov auto-scopes to the Composer root and skipped cacti/plugins/, leaving the patch-coverage gate with nothing to measure)
* feature: Enforce patch coverage of changed lines in CI and remove the inert COMPOSER_ROOT_VERSION env from the Pest step
* feature: Pin the CI database image and shared test dependencies, disable persisted checkout credentials, and limit workflow permissions and runtime
* feature: Remove archive and export functionality.  Using Cacti's report log instead
* feature: Add Notification Lists to Email Settings
* feature: Add string based email and bcc to Email Settings
* feature: Bring the entire plugin to PHPStan level 8 (0 errors) and add native parameter/return type declarations across all files

--- 2.0.0 ---

* issue: Restore Report Archive viewing functionality
* feature: Remove files measurands.php and variables.php
* feature: Remove files items.php and rrdlist.php

--- 1.1.4 ---

* security: Fix potential security exposure with unserialize() function
* issue#55: Report Progress dialog needs fixing
* issue#84: syntax error, unexpected '|' in .../funct_calculate.php(531) : eval()'d code on line 1
* issue#87: Crashes after Cacti upgrade from 1.2.5 to 1.2.6
* issue#86: reports are not running
* issue#90: Error when saving ReportIt Template
* issue#92: Period not displayed when configured
* issue#94: fix automatic reports sending
* issue#98: Uncaught Error: Call to undefined function get_graph_permissions_sql
* issue#99: ReportIt issues with PHP 8.1
* issue#100: Email broken with BCC Email addresses
* issue#101: Cacti ReportIt not reporting TDI [Bytes] or TDO [Bytes] correctly in all cases
* issue#104: Uncaught ValueError: Unknown format specifier
* issue#105: Error with ReportIt Schedule Email
* issue#106: Plugin crash on cacti/develop when adding a new report
* issue#109: Session variable conflict with Cacti reports causes PHP warning
* issue#110: fix error when top 10 graphs is used
* issue#114: DB Errors on Save for Template
* issue: ReportIt constantly attempting to register realms
* issue: PHP8.x compatibility
* feature: Message more elegantly when there are no Report Templates.
* feature: Replace obsolete PHP5 graph library (phpgraphlib) with billboard.js

--- 1.1.3 ---

* issue#37: When adding a new template, changing the drop down box and clicking cancel results in 'Unsaved Changes' dialog
* issue#69: Report-based filters should be cleared when switching reports
* issue#71: Backported mailer() function uses function only defined in Cacti 1.2+
* issue#72: Non well formed numeric value issued by pclzip.lib.php
* issue#75: Error 'Constant REPORTIT_BASE_PATH already defined' appears in logs
* issue#77: Wrong mailer() function is used when CACTI_VERSION is below 1.2.0
* issue#79: Issue adding recipient whilst the optional field is empty

--- 1.1.2 ---

* issue: Errors reported by rrdlist.php when plugin disabled
* issue#24: Unable to add email recipients to report
* issue#51: Report viewing doesn't honor separated "measurand"
* issue#56: Template shows Data template not available, when it is
* issue#61: Improve visual layout when viewing report
* issue#64: Running a scheduled report via crontab doesn't work
* issue#66: Fix to issue causing reportit plugin to error / disable
* feature: Log reporting now utilises CLOG's regex parsing hooks to provide direct links to the report/data item from the CLOG tabs in a similar mode to the base Cacti methods
* feature: Email format can be set to None, so no attachment but still get notification of report generation.
* feature: Reintroduced Emailing Functionality
* feature: Reintroduced Graphs (basic functionality)
* feature: Reintroduced Subheaders
* feature: Reintroduced Summary display

--- 1.1.1 ---

* issue: Legacy database was incorrectly upgraded
* issue#58: REPORTIT_BASE_PATH is not defined when PLUGIN is disabled
* feature: Add shutdown handler to report last formula used

--- 1.1.0 ---

* issue#30: Unable to export templates
* issue#46: Reports marked as public not available to Everyone
* issue#50: Data Source links do not show graphs
* issue#53: Database ON/OFF fields were being corrupted
* issue#54: Crashed report can never be run again
* issue: Upgrading never runs upgrade code once enabled
* issue: Summary does not display correctly
* feature: Allow multiple report templates to be exportable
* feature: Allow multiple report templates to be imported at once

--- 1.0.3 ---

* issue#39: Data Source combo appears in wrong location when creating new Report Template
* issue#43: Error [] operator not supported for strings
* issue#44: Message should be clearer when unable to add a report due to no templates available

--- 1.0.2 ---

* issue#41: When creating a new Report Template, save fails and loses all data
* feature: PHP ZIP library pclzip.lib.php updated 2.8.2
* feature: Remove support of php_rrdtool extension
* feature: Remove support of RRDtool server
* feature: Remove support of Graidle

--- 1.0.1 ---

* issue#2: Suppress display of 'Constant MAX_DISPLAY_PAGES is already defined'

--- 1.0.0 ---

* feature: Support for Cacti 1.x

--- 0.7.5 ---

* feature: Data Query Variables: List all available data query variables for use with a formula

--- 0.7.4 ---

* issue: Fix issues within boost detection if plugin has not been removed completely. (legacy bug#00122)
* issue: Remove invalid test code. (legacy bug#00121)
* issue: Fix issues with 10G interfaces if ifHighSpeed counter is not available. (legacy bug#00120)
* feature: Number of exported reports can be limited in a Round Robin style
* feature: Allow to create raw data exports. (ignore result formatting)

--- 0.7.3 ---

* issue: Issues to export a report to CSV as well as Excel with IE (legacy bug#00119)
* issue: RRDtool output "NaN" (excatly that writing style) has been converted to zero instead of NAN (legacy bug#00118)
* issue: Unable to import report templates which are not based on Cacti's default data templates (legacy bug#00117)
* issue: Design fails in FF due to invalid color declarations. (Thanks to Mule) (legacy bug#00116)
* issue: Invalid formatting occured in automatical generated export files if SI-prefixes are in use (legacy bug#00115)
* issue: Transformation of RRDtool output becomes invalid if decimal separator is not a point (legacy bug#00114)
* issue: Debug file shows wrong memory usage information if memory limit is undefined. (legacy bug#00114)
* feature: New function f_high() returns the highest value out of bunch of given parameters like measurands, variables or static values.
* feature: New function f_low() returns the lowest value out of a list of numbers
* feature: Support boost's on demand RRD update

--- 0.7.2 ---

* issue: Export file contained raw data instead of formatted results like show in the report view (legacy bug#00113)
* issue: Search for data items failed by using an invalid SQL query (legacy bug#00112)
* issue: Templates and reports with duplicate descriptions have been shown as only single entry in different dialogues. (legacy bug#00111)
* issue: Fix internal issue if first data source item is excluded within the template configuration (legacy bug#00110)
* issue: Copyright updated (legacy bug#00109)
* feature: Extend data formatting by different data types (e.g. BIN, FLOAT, INT, HEX, OCT ) and the allow to setup the precision
* feature: New function f_int added (thanks to patricko)
* feature: New function f_rnd added
* feature: Use real buttons instead of images
* feature: Add new data items up to the maximum limitation instead of aborting the auto generating process
* feature: Add new variable maxRRDValue and improve handling of maximum values

--- 0.7.1 ---

* issue: New contact address added to VERSION and README (legacy bug#00108)
* issue: Javascript code missing for option new "Auto Generated Export" (legacy bug#00107)
* issue: Include paths modified with regard to Cacti 0.8.8 (legacy bug#00106)
* issue: Modification of f_xth() to match with Cacti's results. (legacy bug#00105)
* issue: External lib "pChart" removed (legacy bug#00104)
* issue: Limitation of the maximum calculation runtime increased up to 9999 seconds (legacy bug#00103)
* issue: Default decimal separator changed from ',' to '.' (legacy bug#00102)
* issue: Calculation process will cause issues if DST change occurs (legacy bug#00101)
* issue: Missing indexes avoid saving individual configuration of data items (legacy bug#00100)

--- 0.7.0 ---

* issue: Generation of charts fails if user did not setup the default type before (legacy bug#00099)
* issue: Invalid archives will be generated if data source name begins with a number (legacy bug#00098)
* issue: Alternative path for saving a report archive without a slash at its end won't fit on Unix (legacy bug#00097)
* issue: Dealing with database names containing a hyphen in failes (legacy bug#00096)
* issue: Input field "Unit" supports not enough characters (legacy bug#00095)
* issue: Some "chancel" buttons were missing for a better workflow (legacy bug#00094)
* issue: Rounding does not work with negative values (legacy bug#00093)
* issue: Time frame shown in RDDgraph is always equal to the latest reporting period (legacy bug#00092)
* issue: Renamimg of some charts (legacy bug#00091)
* issue: SQL issue could case invalid list of data items if graph permissions are enabled. (legacy bug#00090)
* feature: (SF Request 1933005) Auto export of scheduled reports to custom folder
* feature: Improvement of database structure avoids saving data items in separate tables
* feature: Auto Clean-up removes data items which do not exist any longer
* feature: Definition of a group title for all separate measurands will be supported
* feature: Export/Import function for report templates available
* feature: (SF Request 1997470) Data source items can be selected within a report template
* feature: Report templates are no longer bounded to a single consolidation function
* feature: Support of Plugin Architecture 2.x
* feature: Export format "SML" (Spreadsheet XML 2003) will be supported
* feature: Export to CSV, XML and SML can directly done from the report view
* feature: Calculation of 10 Gigabit Ethernet interfaces will be supported
* feature: User can define the max. number of rows for all tables shown in ReportIt
* feature: New arrows for sorting the tables
* feature: Report view: Sorted column gets a yellow background

--- 0.6.1 ---

* issue: Wrong include path in cc_graph.php (legacy bug#00089)
* issue: Archived data source alias can't be unserialized if it contains double quotes (legacy bug#00088)
* issue: Resolution of subhead variables is not free from errors in exported reports (legacy bug#00087)
* issue: Incorrect definition of table "reportit_cache_variables" (legacy bug#00086)
* issue: Report view does not support output buffering to increase packet size (for WANs) (legacy bug#00085)
* issue: A SQL error will occur if a measurand is edited. (legacy bug#00084)
* issue: Critical: Undefined measured values (NANs) will be interpreted as "-1" on sytems with Windows if the type of connection to RRDtool is set to "RRDTOOL CACTI(SLOW)" (legacy bug#00083)
* issue: User defined value won't be removed from database after template variable has been deleted (legacy bug#00082)
* issue: Separators for CSV exports (sent via email) does not match user defined settings (legacy bug#00081)
* issue: Input field for the subhead is too small (legacy bug#00080)
* issue: Special HTML tags (br, p, b, i, u) are not supported in the subhead like in v0.5.1 (legacy bug#00079)
* issue: Critical: Quotes in a subhead impede to cache an archived report correctly (legacy bug#00078)
* issue: Duplicating a report template fails (legacy bug#00077)
* issue: Critical: Removing a report template that contains definitions of variables could cause that user defined values of other variables, which are based on other templates, will be removed instead (legacy bug#00076)
* issue: Logging verbosity will be ignored (legacy bug#00075)
* issue: If the data source alias is empty chart title won't contain the internal name (legacy bug#00074)
* issue: Graph View: Uncomplete parameter used in a function call causes SQL errors (legacy bug#00073)
* issue: Old field identifier inhibits that email settings can be saved (legacy bug#00072)
* issue: Url rewriting allows to configure email settings without beeing activated (legacy bug#00071)
* issue: An error in generating the titles for X and Y-axis causes that Bar, HBar, Line charts can fail (legacy bug#00070)
* issue: Saved data source alias are invalid in Cacti 0.8.6, because sanitizing of SQL commands has changed with Cacti 0.8.7 (legacy bug#00069)
* issue: Guest user can not view reports although permissions are correct (legacy bug#00068)
* feature: (CLI) Debug option allows to view internal results / stati of the calculation process
* feature: (CLI) Report can be calculated singlarly
* feature: Graph type "Line (filled)" added
* feature: Email attachment can be disabled to send out a notification only

--- 0.6.0 ---

* issue: Guest user has no longer access to reporting functions without the correct realm ids (legacy bug#00067)
* issue: Changing a lot of cc_reports.php to get more compatible to Cacti's drawing functions (legacy bug#00066)
* issue: Report View: Default setting "Public" replaced by "My reports" (legacy bug#00065)
* issue: Caching error occurs if 2 or more measurands call the same function with a parameter (only f_xth(), f_dot(), f_sot() are affected) (legacy bug#00064)
* issue: Zack Bloom's "Advanced Graphing Class" has been replaced by "Graidle" (legacy bug#00063)
* issue: Graph Overiew will always end at 23:59:59 instead of 24:00:00, because the calculation changes nearly with every version of RRDtool (legacy bug#00062)
* issue: CSV Export file does not contain all variables (legacy bug#00061)
* issue: Time zone will be shown without beeing activated on a fresh installation of Cacti (legacy bug#00060)
* issue: Security check for export process is missing (legacy bug#00058)
* issue: Incorrect width displayed with Cacti 0.8.7 and above (legacy bug#00057)
* feature: Scheduled reports can be emailed to a defined list of recipients automatically
* feature: Template configuration supports the definition of an alias for every internal data source description which should be displayed instead.
* feature: Report configuration allows to define a template to configure new data items automatically
* feature: Administrators (Power Users) can change the report owner
* feature: Additional Filter "graph permission by device" supported
* feature: Report configuration divided into differend segments (General, Email, Presets, Administration)
* feature: New graphic module based on "Graidle" (cc_graph has been completely rewritten)
* feature: Export format "XML" available
* feature: Additional information per measurand can be displayed (sum, min, max, average)
* feature: Filter field "Limit" added
* feature: New search field allows to filter the report view
* feature: Scheduled reports will be archived automatically

--- 0.5.1 ---

* issue: Calculation results will be saved as "Double" instead of using "Float" (legacy bug#00056)
* issue: CLI scripts don't work with Cacti 0.8.7 (legacy bug#00055)
* issue: Validation errors allows to save an end date that lies ahead (legacy bug#00054)
* issue: Existing CSV file causes error messages during the export to CSV if it is write-protected (legacy bug#00053)
* issue: Invalid formula can be saved despite validation (legacy bug#00052)
* issue: Action "duplicate" for variables removed (legacy bug#00051)
* issue: The duplicate of a report configuration gets status "valid" without rerun (legacy bug#00050)
* issue: Non well formed numeric value by using connection type "RRDtool Cacti (SLOW)" (legacy bug#00049)
* issue: Bugfix #00027 removed after the improvement of all SQL statements (see #00038) (legacy bug#00048)
* issue: SQL error occurs during the saving of a new variable (legacy bug#00047)
* issue: "Select All" button does not work in combination with Cacti 0.8.7 (legacy bug#00046)
* issue: Missing rrd file causes division by zero messages in conjunction with php bindings (legacy bug#00045)
* issue: True type font arial.ttf removed (legacy bug#00044)
* issue: Missing license for DejaVu true type fonts added (legacy bug#00043)
* issue: 25% more processing performance for great reports (2000 data items) by code reduction / optimization (legacy bug#00042)
* issue: Definition of graph fonts moved from graph to global settings (legacy bug#00041)
* issue: Wrong replacement of interim results can cause syntax errors if simular abbreviations are choosen (legacy bug#00040)
* issue: Critical bug during the data splitting process (in conjunction with time vectors) causes wrong calculation results (legacy bug#00039)
* issue: Unexcact SQL statements cause saving errors on systems with sql-mode "strict"; all table definitions corrected; saving procedure for report configurations fixed; internal function fixed: reset_report(); all "JOIN"s replaced by "INNER JOIN" (legacy bug#00038)
* issue: The Calculation of the sliding timeframe "current year" returns a wrong start date.  This error occurs on every first day of January. (legacy bug#00037)
* issue: The Calculation of the sliding timeframe "current month" returns a wrong start date.  This error occurs on every first day of a new month. (legacy bug#00036)
* issue: Wrong sequence of measurands after duplicating a template (legacy bug#00035)
* issue: Variables are not actualized (wrong internal name) after duplicating a template (legacy bug#00034)
* issue: An error in the calculation module occurs if more than one function with parameters (f_xth, f_sot, f_dot) has been called (legacy bug#00033)
* issue: Several css errors fixed (v0.4.2) (legacy bug#00032)
* issue: Connection type "RRDtool Cacti" returns wrong data sources in use with RRDtool 1.0.x (v0.4.2) (legacy bug#00031)
* issue: Issues with sorting the result table (v0.4.2) (legacy bug#00030)
* issue: Unable to notice PHP bindings for Windows (v0.4.2) (legacy bug#00029)
* issue: Check for GD Freetype Support (legacy bug#00028)
* issue: Check for my.cnf sql_mode <> STRICT_TRANS_TABLES, STRICT_ALL_TABLES (legacy bug#00027)
* issue: Initialization issue in runtime.php l120 $report_id (legacy bug#00026)
* issue: Initialization issue in runtime.php l463 $buffer (legacy bug#00025)
* issue: Standard call format for includes (legacy bug#00024)
* issue: Verify required php-gd extension prior to using it (legacy bug#00023)
* issue: Documentation change: delete stale graphs every 60 seconds (legacy bug#00022)
* issue: Verify permissions before writing the png graph file (legacy bug#00021)
* issue: Strip graphing code down to a single procedure (legacy bug#00020)
* feature: changemode.php modifies an existing ReportIt v0.4.x installation to support SQL strict mode
* feature: Active sort criterion: Arrow becomes red instead of yellow
* feature: Subhead configuration supports serial variables to show interface settings
* feature: Use of an individual filter per report view can be activated (graph settings)
* feature: Report View supports now: filtering by data sources and measurands; enable/disable subheads (if activated in report configuration); enable/disable report summary; switch to Graph View (if activated under "settings"); limitation of rows
* feature: New table design with filter options and default limitation of rows
* feature: Active (red) tab is supported
* feature: User can define a default chart type
* feature: Graph support can be enabled/disabled
* feature: New system variable "nan" returns the sum of NAN's during the reporting period for all data sources
* feature: uninstall.php will remove all reportit tables and settings (completely rewritten)
* feature: New calculation function "f_last" returns the last valid measured value
* feature: New calculation function "f_1st" returns the first valid measured value
* feature: Explanation of functions and variables by using Java Script (measurand configuration)
* feature: New calculation function "f_grd" for statistical analysis (v0.4.2)
* feature: Formatting of dates relates to the user settings (v0.4.2)
* feature: Graph view relates to the reporting period (v0.4.2)
* feature: New reporting periods "Last Week (Mon-Sun)" and "Last Week" (Sun - Sat) added. (v0.4.2)

--- 0.5.0 ---

* feature: Create Bar Charts and Pie Charts from reports
* feature: Management->Reports->Host Template (optional) Use those Data Source Items only, that belong to Hosts of this Host Template
* feature: Management->Reports->Additional Data Source Filter used on the Data Source Item List
* feature: Management->Reports->Enable Auto-Generating RRD List.  List of Data Source will automatically be generated based on filters
* feature: Management->Reports->Data Item List.  Header will show all applied filters
* feature: Reports selected from the Reports Tab will show timeframe in headers

--- 0.4.1 ---

* issue: Template/Report Configuration: Issues with Javascript and Mozilla/Firefox (legacy bug#00019)
* issue: Wrong decimal separator (legacy bug#00018)

--- 0.4.0 ---

* issue: Running scheduled reporting from CLI (legacy bug#00017)
* issue: No Warning occurs if sliding time frame is set to "Down To The Present Day" and the end of a defined shift time is a part of the future. The calculation will end at the actual time. (legacy bug#00016)
* issue: Check of Read/write permission for export folders (legacy bug#00015)
* issue: Wrong timestamps with PHP's function "gmmktime()" when Server is not set to UTC/GMT (legacy bug#00014)
* feature: Show local timezone
* feature: Enable/disable timezones
* feature: Use of decimal SI-Prefixes instead of binary ones
* feature: Disable Rounding
* feature: Rounding with binary and decimal SI-Prefixes
* feature: Additional subhead for interface description
* feature: Configurator for templates with measurands and variables
* feature: XSS safeguard for protection against Cross-Side-Scripting
* feature: Headerboxes with hyperlinks

--- 0.3.2 ---

* issue: Call of the calculation functions changed from pass by reference to call by reference (legacy bug#00013)
* issue: Missing server variable "SCRIPT_FILENAME" in runtime.php (legacy bug#00012)

--- 0.3.1 ---

* issue: Definition of table 'reportit_reports' fixed (legacy bug#00011)
* issue: Export header moved from user settings to global settings (settings/reports) (legacy bug#00010)
* issue: Seperate sub folder for export files (legacy bug#00009)

--- 0.3.0 ---

* issue: Create table reportit_reports - Invalid values for type BOOL (legacy bug#00008)
* issue: Control of dates for static time frame (legacy bug#00007)
* issue: Restart of an finshed calculation by using browser's navigation buttons (legacy bug#00006)
* issue: Settings 'Current Month' and 'Current Year' define sliding time frame up to now (legacy bug#00005)
* issue: Wrong SI-prefixs for Yotta and Zetta (legacy bug#00004)
* issue: Now user's reports a viewable under 'Public Report Tab' too. (legacy bug#00003)
* issue: Wrong results by RRD-files with a lot of NAN's (legacy bug#00002)
* issue: "24:00:00" added to working time (legacy bug#00001)
* feature: Inputfield for maximum excution time of one calculation
* feature: Scheduled Reporting
* feature: New error messages and notices including a link to the correct configuration side
* feature: New fetch via 'rrdtool_execute' and 'RRDtool server', so "reportit" becomes win compatible.
* feature: New file design for the internal library

-----------------------------------------------
Copyright (c) 2004-2026 - The Cacti Group, Inc.
