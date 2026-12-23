<?php
/* Copyright (C) 2021-2023 EVARISK <technique@evarisk.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \defgroup dolisirh Module DoliSIRH.
 * \brief    DoliSIRH module descriptor.
 *
 * \file     core/modules/modDoliSIRH.class.php
 * \ingroup  dolisirh
 * \brief    Description and activation file for module DoliSIRH.
 */

// Load Dolibarr libraries.
require_once DOL_DOCUMENT_ROOT . '/core/modules/DolibarrModules.class.php';

/**
 * Description and activation class for module DoliSIRH.
 */
class modDoliSIRH extends DolibarrModules
{
    /**
     * @var int[] Minimum version of Saturne required by module, same format as need_dolibarr_version: checked by init() and by the Saturne index page
     */
    public $need_saturne_version = [23, 18, 0];

    /**
     * Constructor. Define names, constants, directories, boxes, permissions.
     *
     * @param DoliDB $db Database handler.
     */
    public function __construct($db)
    {
        global $langs, $conf;
        $this->db = $db;

        if (file_exists(dol_buildpath('/saturne/lib/saturne_functions.lib.php'))) {
            require_once dol_buildpath('/saturne/lib/saturne_functions.lib.php');
            saturne_load_langs(['dolisirh@dolisirh']);
        } else {
            $this->error++;
            $this->errors[] = $langs->trans('activateModuleDependNotSatisfied', 'DoliSIRH', 'Saturne');
        }

        // Id for module (must be unique).
        $this->numero = 436310;

        // Key text used to identify module (for permissions, menus, etc...).
        $this->rights_class = 'dolisirh';

        // Family can be 'base' (core modules),'crm','financial','hr','projects','products','ecm','technic' (transverse modules),'interface' (link with external tools),'other','...'
        // It is used to group modules by family in module setup page.
        $this->family = '';

        // Module position in the family on 2 digits ('01', '10', '20', ...).
        $this->module_position = '';

        // Gives the possibility for the module, to provide his own family info and position of this family (Overwrite $this->family and $this->module_position. Avoid this)
        $this->familyinfo = ['Evarisk' => ['position' => '01', 'label' => $langs->trans('Evarisk')]];
        // Module label (no space allowed), used if translation string 'ModuleDoliSIRHName' not found (DoliSIRH is name of module).
        $this->name = preg_replace('/^mod/i', '', get_class($this));

        // Module description, used if translation string 'ModuleDoliSIRHDesc' not found (DoliSIRH is name of module).
        $this->description = $langs->trans('DoliSIRHDescription');
        // Used only if file README.md and README-LL.md not found.
        $this->descriptionlong = $langs->trans('DoliSIRHDescriptionLong');

        // Author.
        $this->editor_name = 'Evarisk';
        $this->editor_url  = 'https://evarisk.com';

        // Possible values for version are: 'development', 'experimental', 'dolibarr', 'dolibarr_deprecated' or a version string like 'x.y.z'.
        $this->version = '23.4.0';

        // Url to the file with your last numberversion of this module.
        //$this->url_last_version = 'http://www.example.com/versionmodule.txt';

        // Key used in llx_const table to save module status enabled/disabled (where DoliSIRH is value of property name of module in uppercase).
        $this->const_name  = 'MAIN_MODULE_' . strtoupper($this->name);

        // Name of image file used for this module.
        // If file is in theme/yourtheme/img directory under name object_pictovalue.png, use this->picto='pictovalue'
        // If file is in module/img directory under name object_pictovalue.png, use this->picto='pictovalue@module'
        // To use a supported fa-xxx css style of font awesome, use this->picto='xxx'.
        $this->picto = 'dolisirh_color@dolisirh';

        // Define some features supported by module (triggers, login, substitutions, menus, css, etc...).
        $this->module_parts = [
            // Set this to 1 if module has its own trigger directory (core/triggers).
            'triggers' => 1,
            // Set this to 1 if module has its own login method file (core/login).
            'login' => 0,
            // Set this to 1 if module has its own substitution function file (core/substitutions).
            'substitutions' => 0,
            // Set this to 1 if module has its own menus handler directory (core/menus).
            'menus' => 0,
            // Set this to 1 if module overwrite template dir (core/tpl).
            'tpl' => 0,
            // Set this to 1 if module has its own barcode directory (core/modules/barcode).
            'barcode' => 0,
            // Set this to 1 if module has its own models' directory (core/modules/xxx).
            'models' => 1,
            // Set this to 1 if module has its own printing directory (core/modules/printing).
            'printing' => 0,
            // Set this to 1 if module has its own theme directory (theme).
            'theme' => 0,
            // Set this to relative path of css file if module has its own css file.
            'css' => [],
            // Set this to relative path of js file if module must load a js on all pages.
            'js' => [],
            // Set here all hooks context managed by module. To find available hook context, make a "grep -r '>initHooks(' *" on source code. You can also set hook context to 'all'.
            'hooks' => [
                'data' => [
                    'invoicecard',
                    'ticketcard',
                    'projecttaskcard',
                    'projecttaskscard',
                    'tasklist',
                    'category',
                    'categoryindex',
                    'invoicereccard',
                    'cron',
                    'cronjoblist',
                    'projecttasktime',
                    'timesheetcard',
                    'actioncard',
                    'userihm',
                    'timesheetadmin',
                    'dolisirhadmindocuments',
                    'dolisirhindex',
                    'projectcard',
                    'invoicelist',
                    'invoicereclist',
                    'certificatecard',
                    'main'
                ]
            ],
            // Set this to 1 if features of module are opened to external users.
            'moduleforexternal' => 0,
        ];

        // Data directories to create when module is enabled.
        // Example: this->dirs = array("/dolisirh/temp","/dolisirh/subdir");
        $this->dirs = [
            '/dolisirh/temp',
            '/ecm/dolisirh/certificatedocument'
        ];

        // Config pages. Put here list of php page, stored into dolisirh/admin directory, to use to set up module.
        $this->config_page_url = ['setup.php@dolisirh'];

        // Dependencies.
        // A condition to hide module.
        $this->hidden = false;

        // List of module class names as string that must be enabled if this module is enabled. Example: array('always1'=>'modModuleToEnable1','always2'=>'modModuleToEnable2', 'FR1'=>'modModuleToEnableFR'...).
        $this->depends      = ['modAgenda', 'modProjet', 'modBookmark', 'modHoliday', 'modFckeditor', 'modSalaries', 'modProduct', 'modService', 'modSociete', 'modECM', 'modCategorie', 'modSaturne', 'modCron'];
        $this->requiredby   = []; // List of module class names as string to disable if this one is disabled. Example: array('modModuleToDisable1', ...).
        $this->conflictwith = []; // List of module class names as string this module is in conflict with. Example: array('modModuleToDisable1', ...).

        // The language file dedicated to your module.
        $this->langfiles = ['dolisirh@dolisirh'];

        // Prerequisites.
        $this->phpmin                = [7, 4];  // Minimum version of PHP required by module.
        $this->need_dolibarr_version = [23, 0]; // Minimum version of Dolibarr required by module.
        $this->max_dolibarr_version = [24, 0]; // Maximum version of Dolibarr supported by module.

        // Messages at activation.
        $this->warnings_activation     = []; // Warning to show when we activate module. array('always'='text') or array('FR'='textfr','ES'='textes'...).
        $this->warnings_activation_ext = []; // Warning to show when we activate an external module. array('always'='text') or array('FR'='textfr','ES'='textes'...).

        // Constants.
        // List of particular constants to add when module is enabled (key, 'chaine', value, desc, visible, 'current' or 'allentities', deleteonunactive).
        // Example: $this->const=array(1 => array('DoliSIRH_MYNEWCONST1', 'chaine', 'myvalue', 'This is a constant to add', 1),
        //                             2 => array('DoliSIRH_MYNEWCONST2', 'chaine', 'myvalue', 'This is another constant to add', 0, 'current', 1)
        // );
        $i = 0;
        $this->const = [
            // CONST CONFIGURATION.
            $i++ => ['DOLISIRH_DEFAUT_TICKET_TIME', 'chaine', '15', 'Default Time', 0, 'current'],
            $i++ => ['DOLISIRH_HR_PROJECT', 'integer', 0, '', 0, 'current'],
            $i++ => ['DOLISIRH_TIMESPENT_BOOKMARK_SET', 'integer', 0, '', 0, 'current'],
            $i++ => ['DOLISIRH_EXCEEDED_TIME_SPENT_COLOR', 'chaine', '#FF0000', '', 0, 'current'],
            $i++ => ['DOLISIRH_NOT_EXCEEDED_TIME_SPENT_COLOR', 'chaine', '#FFA500', '', 0, 'current'],
            $i++ => ['DOLISIRH_PERFECT_TIME_SPENT_COLOR', 'chaine', '#008000', '', 0, 'current'],
            $i++ => ['DOLISIRH_PRODUCT_SERVICE_SET', 'integer', 0, '', 0, 'current'],
            $i++ => ['DOLISIRH_HR_PROJECT_SET', 'integer', 0, '', 0, 'current'],
            $i++ => ['DOLISIRH_BACKWARD_COMPATIBILITY_PRODUCT_SERVICE', 'integer', 0, '', 0, 'current'],
            $i++ => ['DOLISIRH_ADVANCED_TRIGGER', 'integer', 1, '', 0, 'current'],
            $i++ => ['DOLISIRH_SHOW_PATCH_NOTE', 'integer', 1, '', 0, 'current'],
            $i++ => ['DOLISIRH_DB_VERSION', 'chaine', $this->version, '', 0, 'current'],
            $i++ => ['DOLISIRH_VERSION','chaine', $this->version, '', 0, 'current'],

            // CONST DOLISIRH DOCUMENTS.
            $i++ => ['DOLISIRH_AUTOMATIC_PDF_GENERATION', 'integer', 0, '', 0, 'current'],
            $i++ => ['DOLISIRH_MANUAL_PDF_GENERATION', 'integer', 0, '', 0, 'current'],
            $i++ => ['DOLISIRH_SHOW_SIGNATURE_SPECIMEN', 'integer', 0, '', 0, 'current'],

            // CONST TIME SPENT.
            $i++ => ['DOLISIRH_SHOW_TASKS_WITH_TIMESPENT_ON_TIMESHEET', 'integer', 1, '', 0, 'current'],

            // CONST TIME SHEET.
            $i++ => ['DOLISIRH_TIMESHEET_ADDON', 'chaine', 'mod_timesheet_standard', '', 0, 'current'],
            $i++ => ['DOLISIRH_TIMESHEET_PREFILL_DATE', 'integer', 1, '', 0, 'current'],
            $i++ => ['DOLISIRH_TIMESHEET_ADD_ATTENDANTS', 'integer', 0, '', 0, 'current'],
            $i++ => ['DOLISIRH_TIMESHEET_CHECK_DATE_END', 'integer', 1, '', 0, 'current'],

            // CONST TIMESHEET DOCUMENT.
            $i++ => ['DOLISIRH_TIMESHEETDOCUMENT_ADDON', 'chaine', 'mod_timesheetdocument_standard', '', 0, 'current'],
            $i++ => ['DOLISIRH_TIMESHEETDOCUMENT_DEFAULT_MODEL', 'chaine', 'timesheetdocument', '', 0, 'current'],

            // CONST CERTIFICATE.
            $i++ => ['DOLISIRH_CERTIFICATE_ADDON', 'chaine', 'mod_certificate_standard', '', 0, 'current'],
            $i++ => ['DOLISIRH_CERTIFICATE_USER_RESPONSIBLE', 'integer', 0, '', 0, 'current'],

            // CONST CERTIFICATE DOCUMENT.
            $i++ => ['DOLISIRH_CERTIFICATEDOCUMENT_ADDON', 'chaine', 'mod_certificatedocument_standard', '', 0, 'current'],
            $i++ => ['DOLISIRH_CERTIFICATEDOCUMENT_ADDON_ODT_PATH', 'chaine', 'DOL_DOCUMENT_ROOT/custom/dolisirh/documents/doctemplates/certificatedocument/', '', 0, 'current'],
            $i++ => ['DOLISIRH_CERTIFICATEDOCUMENT_CUSTOM_ADDON_ODT_PATH', 'chaine', 'DOL_DATA_ROOT' . (($conf->entity == 1 ) ? '/' : '/' . $conf->entity . '/') . 'ecm/dolisirh/certificatedocument/', '', 0, 'current'],
            $i++ => ['DOLISIRH_CERTIFICATEDOCUMENT_DEFAULT_MODEL', 'chaine', 'certificatedocument_odt', '', 0, 'current'],

            // CONST PROJECT DOCUMENT.
            $i++ => ['DOLISIRH_PROJECTDOCUMENT_ADDON', 'chaine', 'mod_projectdocument_standard', '', 0, 'current'],
            $i++ => ['DOLISIRH_PROJECTDOCUMENT_ADDON_ODT_PATH', 'chaine', 'DOL_DOCUMENT_ROOT/custom/dolisirh/documents/doctemplates/projectdocument/', '', 0, 'current'],
            $i++ => ['DOLISIRH_PROJECTDOCUMENT_DEFAULT_MODEL', 'chaine', 'projectdocument_odt', '', 0, 'current'],

            // CONST DOLIBARR.
            $i => ['MAIN_ODT_AS_PDF', 'chaine', 'libreoffice', '', 0, 'current']
        ];

        if (!isset($conf->dolisirh) || !isset($conf->dolisirh->enabled)) {
            $conf->dolisirh = new stdClass();
            $conf->dolisirh->enabled = 0;
        }

        // Array to add new pages in new tabs.
        // Example:
        // $this->tabs[] = array('data'=>'objecttype:+tabname2:SUBSTITUTION_Title2:mylangfile@dolisirh:$user->rights->othermodule->read:/dolisirh/mynewtab2.php?id=__ID__',  	// To add another new tab identified by code tabname2. Label will be result of calling all substitution functions on 'Title2' key.
        // $this->tabs[] = array('data'=>'objecttype:-tabname:NU:conditiontoremove');
        $this->tabs   = [];
        $pictoPath    = dol_buildpath('/dolisirh/img/dolisirh_color.png', 1);
        $pictoModule  = img_picto('', $pictoPath, '', 1, 0, 0, '', 'pictoModule');
        $this->tabs[] = ['data' => 'user:+workinghours:' . $pictoModule . $langs->trans('WorkingHours') . ':dolisirh@dolisirh:$user->rights->user->self->creer:/dolisirh/view/workinghours_card.php?id=__ID__']; // To add a new tab identified by code tabname1.

        // Dictionaries.
        $this->dictionaries = [
            'langs' => 'dolisirh@dolisirh',
            // List of tables we want to see into dictionary editor.
            'tabname' => [
                MAIN_DB_PREFIX . 'c_timesheet_attendants_role',
                MAIN_DB_PREFIX . 'c_certificate_attendants_role'
            ],
            // Label of tables.
            'tablib' => [
                'Timesheet',
                'Certificate'
            ],
            // Request to select fields.
            'tabsql' => [
                'SELECT f.rowid as rowid, f.ref, f.label, f.description, f.position, f.active FROM ' . MAIN_DB_PREFIX . 'c_timesheet_attendants_role as f',
                'SELECT f.rowid as rowid, f.ref, f.label, f.description, f.position, f.active FROM ' . MAIN_DB_PREFIX . 'c_certificate_attendants_role as f'
            ],
            // Sort order.
            'tabsqlsort' => [
                'position ASC',
                'position ASC'
            ],
            // List of fields (result of select to show dictionary).
            'tabfield' => [
                'ref,label,description,position',
                'ref,label,description,position'
            ],
            // List of fields (list of fields to edit a record).
            'tabfieldvalue' => [
                'ref,label,description,position',
                'ref,label,description,position'
            ],
            // List of fields (list of fields for insert).
            'tabfieldinsert' => [
                'ref,label,description,position',
                'ref,label,description,position'
            ],
            // Name of columns with primary key (try to always name it 'rowid').
            'tabrowid' => [
                'rowid',
                'rowid'
            ],
            // Condition to show each dictionary.
            'tabcond' => [
                $conf->dolisirh->enabled,
                $conf->dolisirh->enabled
            ]
        ];

        // Boxes/Widgets
        // Add here list of php file(s) stored in dolisirh/core/boxes that contains a class to show a widget.
        $this->boxes = [];

        // Cronjobs (List of cron jobs entries to add when module is enabled).
        // unit_frequency must be 60 for minute, 3600 for hour, 86400 for day, 604800 for week.
        // Labels are translation keys ("Key:langfile", translated on display): the core finds a job by its label, a
        // translated one added a copy of the job at each activation in another language (Saturne#2006)
        $this->cronjobs = [
            0 => [
                'label'         => 'checkDateEndJob:saturne@saturne',
                'jobtype'       => 'method',
                'class'         => '/saturne/class/saturnecertificate.class.php',
                'objectname'    => 'SaturneCertificate',
                'method'        => 'checkDateEnd',
                'parameters'    => 'certificate',
                'comment'       => $langs->transnoentities('checkDateEndJobComment'),
                'frequency'     => 1,
                'unitfrequency' => 86400,
                'status'        => 1,
                'test'          => '$conf->saturne->enabled && $conf->dolisirh->enabled',
                'priority'      => 50
            ]
        ];

        // Permissions provided by this module.
        // The ids follow $r and are kept by the users and the groups: a new right goes last, and the ids 02 (lire) and
        // 05 (timesheet/creer), former duplicates of 01 and 04, stay unused
        $this->rights = [];
        $r = 0;

        /* DOLISIRH PERMISSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1); // Permission id (must not be already used).
        $this->rights[$r][1] = $langs->trans('LireModule', 'DoliSIRH');   // Permission label.
        $this->rights[$r][4] = 'read';                                                // In php code, permission will be checked by test if ($user->rights->dolisirh->level1->level2).
        $r += 2;

        /* TIMESHEET PERMISSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadMyTimeSheets');
        $this->rights[$r][4] = 'timesheet';
        $this->rights[$r][5] = 'read';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('CreateReadableTimeSheets');
        $this->rights[$r][4] = 'timesheet';
        $this->rights[$r][5] = 'write';
        $r += 2;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('DeleteReadableTimeSheets');
        $this->rights[$r][4] = 'timesheet';
        $this->rights[$r][5] = 'delete';
        $r++;

        /* CERTIFICATE PERMISSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadObjects', $langs->transnoentities('Certificates'));
        $this->rights[$r][4] = 'certificate';
        $this->rights[$r][5] = 'read';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('CreateObjects', $langs->transnoentities('Certificates'));
        $this->rights[$r][4] = 'certificate';
        $this->rights[$r][5] = 'write';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('DeleteObjects', $langs->transnoentities('Certificates'));
        $this->rights[$r][4] = 'certificate';
        $this->rights[$r][5] = 'delete';
        $r++;

        /* WORKING HOURS PERMISSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('CreateAllWorkingHours');
        $this->rights[$r][4] = 'workinghours';
        $this->rights[$r][5] = 'allworkinghours';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('CreateMyWorkingHours');
        $this->rights[$r][4] = 'workinghours';
        $this->rights[$r][5] = 'myworkinghours';
        $r++;

        /* ADMINPAGE PANEL ACCESS PERMISSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadAdminPage', 'DoliSIRH');
        $this->rights[$r][4] = 'adminpage';
        $this->rights[$r][5] = 'read';
        $r++;

        // Appended last: inserting it with the other working hours rights would shift the ids already granted
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('CreateEveryoneWorkingHours');
        $this->rights[$r][4] = 'workinghours';
        $this->rights[$r][5] = 'everyone';
        $r++;

        // They widen timesheet/read, that the core grants along with them
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadSubordinatesTimeSheets');
        $this->rights[$r][4] = 'timesheet';
        $this->rights[$r][5] = 'read_subordinates';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadAllTimeSheets');
        $this->rights[$r][4] = 'timesheet';
        $this->rights[$r][5] = 'read_all';
        $r++;

        /* TIME SPENT PERMISSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ClockEveryoneTimeSpent');
        $this->rights[$r][4] = 'timespent';
        $this->rights[$r][5] = 'everyone';

        // Main menu entries to add.
        $this->menu = [];
        $r          = 0;

        // Add here entries to declare new menus.
        // DOLISIRH MENU.
        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=dolisirh',
            'type'     => 'top',
            'titre'    => $langs->trans('DoliSIRH'),
            'prefix'   => '<i class="fas fa-home pictofixedwidth"></i>',
            'mainmenu' => 'dolisirh',
            'leftmenu' => '',
            'url'      => '/dolisirh/dolisirhindex.php',
            'langs'    => 'dolisirh@dolisirh',
            'position' => 1000 + $r,
            'enabled'  => '$conf->dolisirh->enabled && $user->rights->dolisirh->read',
            'perms'    => '$user->rights->dolisirh->read',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=dolisirh',
            'type'     => 'left',
            'titre'    => $langs->trans('MobileApp'),
            'prefix'   => '<i class="fas fa-mobile-alt pictofixedwidth"></i>',
            'mainmenu' => 'dolisirh',
            'leftmenu' => 'dolisirh_pwa',
            'url'      => '/dolisirh/view/frontend/pwa_timespent.php?source=pwa',
            'langs'    => 'dolisirh@dolisirh',
            'position' => 1000 + $r,
            'enabled'  => '$conf->dolisirh->enabled && $conf->projet->enabled',
            'perms'    => '$user->rights->dolisirh->read && $user->rights->projet->lire',
            'target'   => '_blank',
            'user'     => 0,
        ];

        // The same app from the expense reports menu, for the employees who do not see the DoliSIRH one: it opens on the receipts page
        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=hrm,fk_leftmenu=expensereport',
            'type'     => 'left',
            'titre'    => $langs->trans('MobileApp'),
            'prefix'   => '<i class="fas fa-mobile-alt pictofixedwidth"></i>',
            'mainmenu' => 'hrm',
            'leftmenu' => 'dolisirh_pwa_expensereport',
            'url'      => '/dolisirh/view/frontend/pwa_expensereport.php',
            'langs'    => 'dolisirh@dolisirh',
            'position' => 1000 + $r,
            'enabled'  => '$conf->dolisirh->enabled && $conf->expensereport->enabled',
            'perms'    => '$user->hasRight(\'expensereport\', \'lire\') && $user->hasRight(\'expensereport\', \'creer\')',
            'target'   => '_blank',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=dolisirh',
            'type'     => 'left',
            'titre'    => $langs->trans('TimeSheet'),
            'prefix'   => '<i class="fas fa-calendar-check pictofixedwidth"></i>',
            'mainmenu' => 'dolisirh',
            'leftmenu' => 'timesheet',
            'url'      => '/dolisirh/view/timesheet/timesheet_page.php',
            'langs'    => 'dolisirh@dolisirh',
            'position' => 1000 + $r,
            'enabled'  => '$conf->dolisirh->enabled',
            'perms'    => '$user->rights->dolisirh->timesheet->read',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=dolisirh,fk_leftmenu=timesheet',
            'type'     => 'left',
            'titre'    => $langs->trans('TimeSheetList'),
            'prefix'   => '<i class="fas fa-list pictofixedwidth" style="padding-right: 4px;"></i>',
            'mainmenu' => 'dolisirh',
            'leftmenu' => 'timesheetlist',
            'url'      => '/dolisirh/view/timesheet/timesheet_list.php',
            'langs'    => 'dolisirh@dolisirh',
            'position' => 1000 + $r,
            'enabled'  => '$conf->dolisirh->enabled',
            'perms'    => '$user->rights->dolisirh->timesheet->read',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=dolisirh,fk_leftmenu=timesheet',
            'type'     => 'left',
            'titre'    => '<i class="fas fa-tags pictofixedwidth" style="padding-right: 4px;"></i>' . $langs->transnoentities('Categories'),
            'mainmenu' => 'dolisirh',
            'leftmenu' => 'timesheettags',
            'url'      => '/categories/index.php?type=timesheet',
            'langs'    => 'dolisirh@dolisirh',
            'position' => 1000 + $r,
            'enabled'  => '$conf->dolisirh->enabled && $conf->categorie->enabled',
            'perms'    => '$user->rights->dolisirh->read && $user->rights->dolisirh->timesheet->read && $user->rights->categorie->lire',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=dolisirh',
            'type'     => 'left',
            'titre'    => $langs->trans('Certificate'),
            'prefix'   => '<i class="fas fa-user-graduate pictofixedwidth"></i>',
            'mainmenu' => 'dolisirh',
            'leftmenu' => 'certificate',
            'url'      => '/dolisirh/view/certificate/certificate_list.php',
            'langs'    => 'dolisirh@dolisirh',
            'position' => 1000 + $r,
            'enabled'  => '$conf->dolisirh->enabled',
            'perms'    => '$user->rights->dolisirh->certificate->read',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=dolisirh,fk_leftmenu=certificate',
            'type'     => 'left',
            'titre'    => '<i class="fas fa-tags pictofixedwidth" style="padding-right: 4px;"></i>' . $langs->transnoentities('Categories'),
            'mainmenu' => 'dolisirh',
            'leftmenu' => 'certificatetags',
            'url'      => '/categories/index.php?type=certificate',
            'langs'    => 'dolisirh@dolisirh',
            'position' => 1000 + $r,
            'enabled'  => '$conf->dolisirh->enabled && $conf->categorie->enabled',
            'perms'    => '$user->rights->dolisirh->read && $user->rights->dolisirh->certificate->read && $user->rights->categorie->lire',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=dolisirh',
            'type'     => 'left',
            'titre'    => $langs->trans('TimeSpending'),
            'prefix'   => '<i class="far fa-clock pictofixedwidth"></i>',
            'mainmenu' => 'dolisirh',
            'leftmenu' => 'timespent',
            'url'      => '/dolisirh/view/timespent_range.php?view_mode=month',
            'langs'    => 'dolisirh@dolisirh',
            'position' => 1000 + $r,
            'enabled'  => '$conf->dolisirh->enabled && $conf->projet->enabled',
            'perms'    => '$user->rights->dolisirh->read && $user->rights->projet->lire',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=dolisirh',
            'type'     => 'left',
            'titre'    => $langs->trans('Tools'),
            'prefix'   => '<i class="fas fa-wrench pictofixedwidth"></i>',
            'mainmenu' => 'dolisirh',
            'leftmenu' => 'dolisirhtools',
            'url'      => '/dolisirh/view/dolisirhtools.php',
            'langs'    => 'dolisirh@dolisirh',
            'position' => 1000 + $r,
            'enabled'  => '$conf->dolisirh->enabled',
            'perms'    => '$user->rights->dolisirh->adminpage->read',
            'target'   => '',
            'user'     => 0,
        ];

        // PROJECT MENU.
//        $this->menu[$r++] = [
//            'fk_menu'  => 'fk_mainmenu=project,fk_leftmenu=timespent',
//            'type'     => 'left',
//            'titre'    => '<i class="fas fa-id-card pictofixedwidth" style="padding-right: 4px; color: #d35968;"></i>' . $langs->transnoentities('DoliSIRHTimeSpent'),
//            'mainmenu' => 'project',
//            'leftmenu' => 'dolisirh_timespent_list',
//            'url'      => '/dolisirh/view/timespent_list.php',
//            'langs'    => 'dolisirh@dolisirh',
//            'position' => 1000 + $r,
//            'enabled'  => '$conf->dolisirh->enabled && $conf->projet->enabled',
//            'perms'    => '$user->rights->dolisirh->read && $user->rights->projet->lire',
//            'target'   => '',
//            'user'     => 0,
//        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=project,fk_leftmenu=timespent',
            'type'     => 'left',
            'titre'    => '<i class="fas fa-id-card pictofixedwidth" style="padding-right: 4px; color: #d35968;"></i>' . $langs->transnoentities('TimeSpending'),
            'mainmenu' => 'project',
            'leftmenu' => 'timespent',
            'url'      => '/dolisirh/view/timespent_range.php?view_mode=month',
            'langs'    => 'dolisirh@dolisirh',
            'position' => 1000 + $r,
            'enabled'  => '$conf->dolisirh->enabled && $conf->projet->enabled',
            'perms'    => '$user->rights->dolisirh->read && $user->rights->projet->lire',
            'target'   => '',
            'user'     => 0,
        ];

        // HRM MENU.
//        $this->menu[$r++] = [
//            'fk_menu'  => 'fk_mainmenu=hrm,fk_leftmenu=timespent',
//            'type'     => 'left',
//            'titre'    => '<i class="fas fa-id-card pictofixedwidth" style="padding-right: 4px; color: #d35968;"></i>' . $langs->transnoentities('DoliSIRHTimeSpent'),
//            'mainmenu' => 'hrm',
//            'leftmenu' => 'dolisirh_timespent_list',
//            'url'      => '/dolisirh/view/timespent_list.php',
//            'langs'    => 'dolisirh@dolisirh',
//            'position' => 1000 + $r,
//            'enabled'  => '$conf->dolisirh->enabled && $conf->salaries->enabled',
//            'perms'    => '$user->rights->dolisirh->read && $user->rights->projet->lire',
//            'target'   => '',
//            'user'     => 0,
//        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=hrm,fk_leftmenu=timespent',
            'type'     => 'left',
            'titre'    => '<i class="fas fa-id-card pictofixedwidth" style="padding-right: 4px; color: #d35968;"></i>' . $langs->transnoentities('TimeSpending'),
            'mainmenu' => 'hrm',
            'leftmenu' => 'timespent',
            'url'      => '/dolisirh/view/timespent_range.php?view_mode=month',
            'langs'    => 'dolisirh@dolisirh',
            'position' => 1000 + $r,
            'enabled'  => '$conf->dolisirh->enabled && $conf->salaries->enabled',
            'perms'    => '$user->rights->dolisirh->read && $user->rights->projet->lire',
            'target'   => '',
            'user'     => 0,
        ];

        // BILLING MENU.
        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=billing,fk_leftmenu=customers_bills',
            'type'     => 'left',
            'titre'    => '<i class="fas fa-id-card pictofixedwidth" style="padding-right: 4px; color: #d35968;"></i>' . $langs->transnoentities('RecurringInvoicesStatistics'),
            'mainmenu' => 'billing',
            'leftmenu' => 'customers_bills_recurring_stats',
            'url'      => '/dolisirh/view/recurringinvoicestatistics.php',
            'langs'    => 'dolisirh@dolisirh',
            'position' => 1000 + $r,
            'enabled'  => '$conf->dolisirh->enabled && $conf->facture->enabled',
            'perms'    => '$user->rights->dolisirh->read && $user->rights->facture->lire',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=billing,fk_leftmenu=customers_bills',
            'type'     => 'left',
            'titre'    => '<i class="fas fa-tags pictofixedwidth" style="padding-right: 4px;"></i>' . $langs->transnoentities('FactureCategories'),
            'mainmenu' => 'billing',
            'leftmenu' => 'customers_bills_tags',
            'url'      => '/categories/index.php?type=facture',
            'langs'    => 'dolisirh@dolisirh',
            'position' => 1000 + $r,
            'enabled'  => '$conf->dolisirh->enabled && $conf->categorie->enabled && $conf->facture->enabled',
            'perms'    => '$user->rights->dolisirh->read && $user->rights->categorie->lire && $user->rights->facture->lire',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=billing,fk_leftmenu=customers_bills',
            'type'     => 'left',
            'titre'    => '<i class="fas fa-tags pictofixedwidth" style="padding-right: 4px;"></i>' . $langs->transnoentities('FactureRecCategories'),
            'mainmenu' => 'billing',
            'leftmenu' => 'customers_bills_recurring_tags',
            'url'      => '/categories/index.php?type=facturerec',
            'langs'    => 'dolisirh@dolisirh',
            'position' => 1000 + $r,
            'enabled'  => '$conf->dolisirh->enabled && $conf->categorie->enabled && $conf->facture->enabled',
            'perms'    => '$user->rights->dolisirh->read && $user->rights->categorie->lire && $user->rights->facture->lire',
            'target'   => '',
            'user'     => 0,
        ];

        // Media library of the PWA photos. The page belongs to Saturne, which also reads this entry to
        // know the module has a library: no entry while the installed Saturne does not ship the page.
        // Declared last so the positions of the entries above do not move.
        if (file_exists(dol_buildpath('/saturne/view/saturne_medias.php'))) {
            $this->menu[$r++] = [
                'fk_menu'  => 'fk_mainmenu=dolisirh',
                'type'     => 'left',
                'titre'    => 'MediaLibrary',
                'prefix'   => '<i class="fas fa-images pictofixedwidth"></i>',
                'mainmenu' => 'dolisirh',
                'leftmenu' => 'dolisirh_medias',
                'url'      => '/saturne/view/saturne_medias.php?module_name=dolisirh',
                'langs'    => 'dolisirh@dolisirh',
                'position' => 1000 + $r,
                'enabled'  => 'isModEnabled("dolisirh")',
                'perms'    => '$user->rights->dolisirh->read',
                'target'   => '',
                'user'     => 0,
            ];
        }
    }

    /**
     * Function called when module is enabled.
     * The init function add constants, boxes, permissions and menus (defined in constructor) into Dolibarr database.
     * It also creates data directories.
     *
     * @param  string     $options Options when enabling module ('', 'noboxes').
     * @return int                 1 if OK, 0 if KO.
     * @throws Exception
     */
    public function init($options = ''): int
    {
        global $conf, $langs, $user;

        // Saturne ships separately: refuse one older than need_saturne_version, it lacks functions this release calls
        require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
        dol_include_once('/saturne/core/modules/modSaturne.class.php');
        $saturneVersion = class_exists('modSaturne') ? (new modSaturne($this->db))->version : '';
        if (versioncompare(explode('.', $saturneVersion), $this->need_saturne_version) < 0) {
            $langs->load('admin'); // activateModuleDependNotSatisfied, not loaded when the Saturne index page runs init()
            $this->error = $langs->trans('activateModuleDependNotSatisfied', $this->name, 'modSaturne >= ' . versiontostring($this->need_saturne_version) . ' (' . ($saturneVersion ?: '-') . ')', $this->name);
            return -1;
        }

        // Permissions.
        $this->remove($options);

        $sql = [];
        // Load sql sub folders.
        $sqlFolder = scandir(__DIR__ . '/../../sql');
        foreach ($sqlFolder as $subFolder) {
            if (!preg_match('/\./', $subFolder)) {
                $this->_load_tables('/dolisirh/sql/' . $subFolder . '/');
            }
        }

        $result = $this->_load_tables('/dolisirh/sql/');
        if ($result < 0) {
            return -1; // Do not activate module if error 'not allowed' returned when loading module SQL queries (the _load_table run sql with run_sql with the error allowed parameter set to 'default').
        }

        dolibarr_set_const($this->db, 'DOLISIRH_VERSION', $this->version, 'chaine', 0, '', $conf->entity);
        dolibarr_set_const($this->db, 'DOLISIRH_DB_VERSION', $this->version, 'chaine', 0, '', $conf->entity);

        // Document models.
        delDocumentModel('timesheetdocument_odt', 'timesheetdocument');
        delDocumentModel('timesheetdocument_custom_odt', 'timesheetdocument');
        delDocumentModel('timesheetdocument', 'timesheetdocument');
        delDocumentModel('certificatedocument_odt', 'certificatedocument');
        delDocumentModel('projectdocument_odt', 'projectdocument');

        // The timesheet document only exists as a native PDF: the default model of an older install pointed to the ODT one.
        addDocumentModel('timesheetdocument', 'timesheetdocument', $langs->transnoentities('TimeSheetDocumentPDF'));
        dolibarr_set_const($this->db, 'DOLISIRH_TIMESHEETDOCUMENT_DEFAULT_MODEL', 'timesheetdocument', 'chaine', 0, '', $conf->entity);
        dolibarr_del_const($this->db, 'DOLISIRH_TIMESHEETDOCUMENT_ADDON_ODT_PATH', $conf->entity);
        dolibarr_del_const($this->db, 'DOLISIRH_TIMESHEETDOCUMENT_CUSTOM_ADDON_ODT_PATH', $conf->entity);
        addDocumentModel('certificatedocument_odt', 'certificatedocument', 'ODT templates', 'DOLISIRH_CERTIFICATEDOCUMENT_ADDON_ODT_PATH');
        addDocumentModel('projectdocument_odt', 'projectdocument', 'ODT templates', 'DOLISIRH_PROJECTDOCUMENT_ADDON_ODT_PATH');

        // Create extrafields during init.
        require_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';
        $extraFields = new ExtraFields($this->db);

        $param['options']['Task:projet/class/task.class.php'] = null;
        $extraFields->addExtraField('fk_task', 'Tâche', 'link', 100, null, 'facture', 1, 0, null, $param, 1, 1, 1); //extrafields invoice.
        unset($param);
        $param['options']['Facture:compta/facture/class/facture.class.php'] = null;
        $extraFields->addExtraField('fk_facture_name', 'Facture', 'link', 100, null, 'projet_task', 1, 0, null, $param, 1, 1, 1); //extrafields task.
        unset($param);

        // The core only creates the ticket tables when the Ticket module is enabled : load them so the task extrafield exists whenever Ticket is enabled
        $this->_load_tables('/install/mysql/', 'ticket');

        $param['options']['projet_task:label:rowid::(entity:=:$ENTITY$)'] = null; // @todo rework 'projet_task:label:rowid::entity = $ENTITY$ AND fk_projet = ($SEL$ fk_project FROM '. MAIN_DB_PREFIX .'ticket WHERE rowid = $ID$)'
        $extraFields->update('fk_task', 'Tâche', 'sellist', '', 'ticket', 0, 0, 100, $param, 1, 1, '1', '','','',0);
        $extraFields->addExtraField('fk_task', 'Tâche', 'sellist', 100, null, 'ticket', 0, 0, null, $param, 1, 1, '1', '','',0); //extrafields ticket.
        unset($param);
        $extraFields->addExtraField('timespent', $langs->trans('MarkYourTime'), 'boolean', 100, null, 'actioncomm', 0, 0, null, 'a:1:{s:7:"options";a:1:{s:0:"";N;}}', 1, '$user->rights->projet->time', '3', '','',0, 'dolisirh@dolisirh', '$conf->dolisirh->enabled'); //extrafields ticket.

        if (getDolGlobalInt('DOLISIRH_BACKWARD_COMPATIBILITY_PRODUCT_SERVICE') == 0) {
            require_once DOL_DOCUMENT_ROOT . '/product/class/product.class.php';

            require_once __DIR__ . '/../../lib/dolisirh_function.lib.php';

            $product = new Product($this->db);

            $timesheetProductAndServices = get_timesheet_product_service();

            foreach ($timesheetProductAndServices as $timesheetProductAndService) {
                $product->fetch('', dol_sanitizeFileName(dol_string_nospecial(trim($langs->transnoentities($timesheetProductAndService['name'])))));
                dolibarr_set_const($this->db, $timesheetProductAndService['code'], $product->id, 'integer', 0, '', $conf->entity);
            }

            dolibarr_set_const($this->db, 'DOLISIRH_BACKWARD_COMPATIBILITY_PRODUCT_SERVICE', 1, 'integer', 0, '', $conf->entity);
        }

        if (getDolGlobalInt('DOLISIRH_HR_PROJECT') > 0 && getDolGlobalInt('DOLISIRH_HR_PROJECT_SET') < 2) {
            require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';
            require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
            require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';
            require_once __DIR__ . '/../../lib/dolisirh_function.lib.php';

            $now             = dol_now();
            $project         = new Project($this->db);
            $userTmp         = new User($this->db);
            $projectRefClass = getDolGlobalString('PROJECT_ADDON', 'mod_project_simple');
            $taskRefClass    = getDolGlobalString('PROJECT_TASK_ADDON', 'mod_task_simple');

            if (!empty($projectRefClass) && is_readable(DOL_DOCUMENT_ROOT . '/core/modules/project/' . $projectRefClass . '.php')
                && !empty($taskRefClass) && is_readable(DOL_DOCUMENT_ROOT . '/core/modules/project/task/' . $taskRefClass . '.php')) {
                require_once DOL_DOCUMENT_ROOT . '/core/modules/project/' . $projectRefClass . '.php';
                require_once DOL_DOCUMENT_ROOT . '/core/modules/project/task/' . $taskRefClass . '.php';

                $modProject = new $projectRefClass();
                $modTask    = new $taskRefClass();

                $project->ref         = $modProject->getNextValue('', null);
                $project->title       = $langs->transnoentities('HumanResources') . ' - 2.0.0 - ' . getDolGlobalString('MAIN_INFO_SOCIETE_NOM');
                $project->description = $langs->transnoentities('HRDescription');
                $project->date_c      = $now;
                $currentYear          = dol_print_date($now, '%Y');
                $fiscalMonthStart     = getDolGlobalInt('SOCIETE_FISCAL_MONTH_START', 1);
                $dateStart            = dol_mktime(0, 0, 0, $fiscalMonthStart, 1, (int) $currentYear);
                $project->date_start  = $dateStart;
                $project->usage_task  = 1;

                $dateStartAddYear      = dol_time_plus_duree($dateStart, 1, 'y');
                $dateStartAddYearMonth = dol_time_plus_duree($dateStartAddYear, -1, 'd');
                $project->date_end     = dol_print_date($dateStartAddYearMonth, 'dayrfc');
                $project->status       = Project::STATUS_VALIDATED;
                $project->statut       = Project::STATUS_VALIDATED;

                $projectID = $project->create($user);
                if ($projectID > 0) {
                    dolibarr_set_const($this->db, 'DOLISIRH_HR_PROJECT', $projectID, 'integer', 0, '', $conf->entity);
                    $userFilter = (int) versiondolibarrarray()[0] >= 24 ? '((u.employee:=:1) AND (u.fk_soc:is:NULL) AND (u.statut:=:1))' : '((u.employee = 1) AND (u.fk_soc IS NULL) AND (u.statut = 1))';
                    $users      = $userTmp->get_full_tree(0, $userFilter);
                    if (!empty($users) && is_array($users)) {
                        foreach ($users as $userSingle) {
                            $project->add_contact($userSingle['id'], 'PROJECTCONTRIBUTOR', 'internal');
                        }
                    }

                    foreach (get_hr_project_tasks() as $hrProjectTask) {
                        $newTask             = new Task($this->db);
                        $newTask->date_c     = $now;
                        $newTask->fk_project = $projectID;
                        $newTask->ref        = $modTask->getNextValue('', null);
                        $newTask->label      = $langs->transnoentities($hrProjectTask['name']);
                        $taskID              = $newTask->create($user);
                        if ($taskID > 0) {
                            dolibarr_set_const($this->db, $hrProjectTask['code'], $taskID, 'integer', 0, '', $conf->entity);
                            if (!empty($users) && is_array($users)) {
                                foreach ($users as $userSingle) {
                                    $newTask->add_contact($userSingle['id'], 'TASKCONTRIBUTOR', 'internal');
                                }
                            }
                        }
                    }

                    dolibarr_set_const($this->db, 'DOLISIRH_HR_PROJECT_SET', 2, 'integer', 0, '', $conf->entity);
                    if (!headers_sent()) {
                        setEventMessage($langs->trans('NewHRProjectCreated', $project->title, $project->ref));
                    }
                }
            }
        }

        // Jobs stored under a translated label take their key and lose their copies, before insert_cronjobs() looks for
        // them. A Saturne without the helper keeps the translated labels: the key would add a copy of each job
        if (function_exists('saturne_migrate_cronjob_labels')) {
            if (saturne_migrate_cronjob_labels($this) < 0) {
                return -1;
            }
        } else {
            foreach ($this->cronjobs as $key => $cronjob) {
                $this->cronjobs[$key]['label'] = $langs->transnoentities(preg_replace('/:.*$/', '', $cronjob['label']));
            }
        }

        $result = $this->_init([], $options);

        // Files of the timesheets validated while they stayed under (PROVn) : moved back once the module is enabled,
        // from Home > Modules as well, where nothing else does it (Saturne#1939). A Saturne without the function
        // leaves them
        if ($result > 0 && function_exists('saturne_recover_prov_directories')) {
            saturne_recover_prov_directories($this->name);
        }

        if ($result > 0) {
            $this->migrateRights();
        }

        // Group to put the employees in, once _init() stored the rights of the module: created if missing, then left to the
        // users of the instance. A failure does not refuse the activation, the group only saves some setup
        if ($result > 0 && function_exists('saturne_create_default_user_groups')) {
            if (saturne_create_default_user_groups($this, $this->getDefaultUserGroups()) < 0) {
                dol_syslog(__METHOD__ . ' default user groups not created: ' . $this->error, LOG_ERR);
            }
        }

        return $result;
    }

    /**
     * Default user groups of DoliSIRH and their rights, created on activation by saturne_create_default_user_groups()
     *
     * Employees: clock their time from the mobile app or the time spent pages, and read their own timesheets. The rights
     * of the core are given by id, those of DoliSIRH by name.
     *
     * @return array Groups as saturne_create_default_user_groups() expects them
     */
    public function getDefaultUserGroups(): array
    {
        return [
            [
                'const'  => 'DOLISIRH_USERGROUP_EMPLOYEES',
                'label'  => 'DoliSIRHUserGroupEmployees',
                'note'   => 'DoliSIRHUserGroupEmployeesNote',
                'rights' => [
                    // Projects the user is a contact of, and public ones: read, enter the time spent
                    41, 145,
                    ['dolisirh', 'read'],
                    ['dolisirh', 'timesheet', 'read']
                ]
            ]
        ];
    }

    /**
     * Carry the rights given before the timesheets were split by scope, once per entity
     *
     * Nobody loses an access: timesheet/read gave all the timesheets, its holders receive read_all. The holders of lire
     * receive read, that replaces it. Nothing replaces timesheet/creer: it allowed nothing, the pages look at write.
     *
     * @return int 1 if OK, 0 if already done, -1 if KO: timesheet/read then keeps giving all the timesheets
     */
    private function migrateRights(): int
    {
        global $conf;

        if (getDolGlobalInt('DOLISIRH_TIMESHEET_RIGHTS_BY_SCOPE')) {
            return 0;
        }

        $entity = (int) $conf->entity;
        $grants = [
            $this->numero . '02' => $this->numero . '01', // lire => read
            $this->numero . '03' => $this->numero . '15'  // timesheet/read => timesheet/read_all
        ];

        $sqlQueries = [];
        foreach (['user_rights' => 'fk_user', 'usergroup_rights' => 'fk_usergroup'] as $table => $owner) {
            foreach ($grants as $heldRight => $newRight) {
                $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . $table . ' (entity, ' . $owner . ', fk_id)';
                $sql .= ' SELECT r.entity, r.' . $owner . ', ' . (int) $newRight . ' FROM ' . MAIN_DB_PREFIX . $table . ' AS r';
                $sql .= ' WHERE r.entity = ' . $entity . ' AND r.fk_id = ' . (int) $heldRight;
                $sql .= ' AND NOT EXISTS (SELECT 1 FROM ' . MAIN_DB_PREFIX . $table . ' AS g';
                $sql .= ' WHERE g.entity = r.entity AND g.' . $owner . ' = r.' . $owner . ' AND g.fk_id = ' . (int) $newRight . ')';

                $sqlQueries[] = $sql;
            }

            $sql  = 'DELETE FROM ' . MAIN_DB_PREFIX . $table . ' WHERE entity = ' . $entity;
            $sql .= ' AND fk_id IN (' . (int) ($this->numero . '02') . ', ' . (int) ($this->numero . '05') . ')';

            $sqlQueries[] = $sql;
        }

        $this->db->begin();
        foreach ($sqlQueries as $sql) {
            if (!$this->db->query($sql)) {
                dol_syslog(__METHOD__ . ' ' . $this->db->lasterror(), LOG_ERR);
                $this->db->rollback();
                return -1;
            }
        }
        if (dolibarr_set_const($this->db, 'DOLISIRH_TIMESHEET_RIGHTS_BY_SCOPE', 1, 'integer', 0, '', $entity) < 0) {
            dol_syslog(__METHOD__ . ' ' . $this->db->lasterror(), LOG_ERR);
            $this->db->rollback();
            return -1;
        }
        $this->db->commit();

        return 1;
    }

    /**
     * Function called when module is disabled.
     * Remove from database constants, boxes and permissions from Dolibarr database.
     * Data directories are not deleted.
     *
     * @param  string $options Options when enabling module ('', 'noboxes').
     * @return int             1 if OK, 0 if KO.
     */
    public function remove($options = ''): int
    {
        $sql = [];
        return $this->_remove($sql, $options);
    }
}
