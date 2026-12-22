<?php
/* Copyright (C) 2023 EVARISK <dev@evarisk.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    class/actions_dolisirh.class.php
 * \ingroup dolisirh
 * \brief   DoliSIRH hook overload.
 */

/**
 * Class ActionsDoliSIRH
 */
class ActionsDoliSIRH
{
	/**
	 * @var DoliDB Database handler.
	 */
	public $db;

	/**
	 * @var string Error code (or message)
	 */
	public $error = '';

	/**
	 * @var array Errors
	 */
	public $errors = array();

	/**
	 * @var array Hook results. Propagated to $hookmanager->resArray for later reuse
	 */
	public $results = array();

    /**
     * @var string|null String displayed by executeHook() immediately after return
     */
    public ?string $resprints;

	/**
	 * Constructor
	 *
	 *  @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;
	}

    /**
     * Overloading the doActions function : replacing the parent's function with the one below
     *
     * @param  array       $parameters Hook metadata (context, etc...)
     * @param  object      $object     The object to process
     * @param  string|null $action     Current action (if set). Generally create or edit or null
     * @return int                     0 < on error, 0 on success, 1 to replace standard code
     */
    public function doActions(array $parameters, $object, ?string $action): int
    {
        global $conf, $langs, $user;

        // The tabs of a timesheet made by Saturne only look at the right timesheet/read, not at whose timesheet it is
        if ($this->getActiveContext($parameters, ['timesheetsignature', 'timesheetdocument', 'timesheetnote', 'timesheetagenda', 'timesheetmasssignature'])) {
            $this->checkTimeSheetAccess($object, $this->getActiveContext($parameters, 'timesheetmasssignature') !== '');
        }

        if ($this->getActiveContext($parameters, 'invoicecard')) {
            if ($action == 'setdolisirhcategories' && isModEnabled('categorie') && $user->hasRight('facture', 'creer')) {
                $result = $object->setCategoriesCommon(GETPOST('dolisirh_categories', 'array:int'), 'facture');
                if ($result < 0) {
                    setEventMessages($object->error, $object->errors, 'errors');
                }
                header('Location: ' . DOL_URL_ROOT . '/compta/facture/card.php?facid=' . $object->id);
                exit;
            }

            if ($action == 'task_create') {
                require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';
                require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

                dol_include_once('/saturne/lib/object.lib.php');

                $product   = new Product($this->db);
                $task      = new Task($this->db);
                $project   = new Project($this->db);
                $categorie = new Categorie($this->db);

                $numRefConf = strtoupper($task->element) . '_ADDON';

                $numberingModuleName = [
                    'project/task' => $conf->global->$numRefConf,
                ];
                list($modTask) = saturne_require_objects_mod($numberingModuleName);

                $dateStart       = 0;
                $dateEnd         = 0;
                $plannedWorkload = 0;
                if (is_array($object->lines) && !empty($object->lines)) {
                    foreach ($object->lines as $factureLine) {
                        if ($factureLine->fk_product > 0) {
                            $product->fetch($factureLine->fk_product);

                            $dateStart       = $factureLine->date_start;
                            $dateEnd         = $factureLine->date_end;
                            $quantity        = $factureLine->qty;
                            $durationValue   = $product->duration_value;
                            $durationUnit    = $product->duration_unit;
                            $plannedWorkload = $quantity * dol_time_plus_duree(0, $durationValue, $durationUnit);
                        }
                    }

                    $project->fetch($object->fk_project);

                    $cats      = $categorie->containing($project->id, $project->element);
                    $tagsLabel = '';
                    if (is_array($cats)) {
                        foreach ($cats as $cat) {
                            $tagsLabel .= $cat->label . '-';
                        }
                        $tagsLabel = rtrim($tagsLabel, '-');
                    }

                    $task->ref                              = $modTask->getNextValue(0, $task);
                    $task->label                            = dol_print_date($object->date, 'dayxcard') . '-' . $project->title . '-' . $tagsLabel;
                    $task->fk_project                       = $object->fk_project;
                    $task->date_start                       = $dateStart;
                    $task->date_end                         = $dateEnd;
                    $task->planned_workload                 = $plannedWorkload;
                    $task->status                           = Task::STATUS_VALIDATED;
                    $task->array_options['fk_facture_name'] = $object->id;

                    $taskID = $task->create($user);

                    $object->array_options['fk_task'] = $taskID;
                    $object->update($user, false);

                    setEventMessages($langs->trans('TaskCreate') . ' : <a href="' . DOL_URL_ROOT . '/projet/tasks/task.php?id=' . $taskID . '">' . $task->ref . '</a>', []);
                    header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $object->id );
                    exit;
                }
            }
        }

        if ($this->getActiveContext($parameters, 'projecttasktime')) {
            // Assign the edited time spent line to an invoice service line, the native update of the line stores it.
            if ($action == 'updateline' && !GETPOST('cancel', 'alpha') && GETPOSTISSET('dolisirh_invoice_line_id') && $this->canAssignTimeSpentToInvoice()) {
                require_once __DIR__ . '/../lib/dolisirh_invoice.lib.php';

                $langs->loadLangs(['bills', 'dolisirh@dolisirh']);

                $timeSpentID   = GETPOSTINT('lineid');
                $invoiceLineID = GETPOSTINT('dolisirh_invoice_line_id');
                $timeSpentLine = dolisirh_get_timespent_lines($this->db, [$timeSpentID])[$timeSpentID] ?? [];

                if ($invoiceLineID > 0 && !empty($timeSpentLine) && !empty($timeSpentLine['usage_bill_time'])) {
                    $durationToAssign = GETPOSTINT('new_durationhour') * 3600 + GETPOSTINT('new_durationmin') * 60;
                    $invoiceLine      = $timeSpentLine['billable'] == 1 ? dolisirh_get_invoice_line_time_data($this->db, $invoiceLineID, [$timeSpentID]) : [];

                    if ($timeSpentLine['billable'] != 1) {
                        setEventMessages($langs->trans('TimeSpentNotBillableHelp'), [], 'errors');
                    } elseif (empty($invoiceLine)) {
                        setEventMessages($langs->trans('ErrorInvoiceLineWithoutAvailableTime'), [], 'errors');
                    } elseif ($invoiceLine['available_duration'] < $durationToAssign) {
                        setEventMessages($langs->trans('ErrorNotEnoughAvailableTimeOnInvoiceLine', convertSecondToTime($durationToAssign, 'allhourmin'), convertSecondToTime($invoiceLine['available_duration'], 'allhourmin')), [], 'errors');
                    } else {
                        // The native update of the time spent line reads those two parameters to store the invoice link.
                        $_POST['invoiceid']     = $invoiceLine['invoice_id'];
                        $_POST['invoicelineid'] = $invoiceLineID;
                    }
                }
            }

            // Assign the selected time spent lines to an invoice service line still holding available time.
            if (GETPOST('assign_timespent_invoice', 'alpha') && !GETPOST('cancel', 'alpha')) {
                if (!$this->canAssignTimeSpentToInvoice()) {
                    accessforbidden();
                }

                require_once __DIR__ . '/../lib/dolisirh_invoice.lib.php';

                $langs->loadLangs(['bills', 'dolisirh@dolisirh']);

                $timeSpentIDs   = GETPOST('toselect', 'array:int');
                $invoiceLineID  = GETPOSTINT('dolisirh_invoice_line_id');
                $timeSpentLines = dolisirh_get_timespent_lines($this->db, $timeSpentIDs);

                // A time spent line recorded on a task flagged as not billable is never assigned to an invoice.
                $billableTimeSpentIDs   = dolisirh_get_billable_timespent_ids($timeSpentLines);
                $nbTimeSpentNotBillable = count($timeSpentLines) - count($billableTimeSpentIDs);
                $billableTimeSpentLines = array_intersect_key($timeSpentLines, array_flip($billableTimeSpentIDs));

                if (empty($timeSpentIDs)) {
                    setEventMessages($langs->trans('NoRecordSelected'), [], 'errors');
                } elseif (!dolisirh_timespent_lines_bill_time($timeSpentLines)) {
                    accessforbidden();
                } elseif (empty($billableTimeSpentIDs)) {
                    setEventMessages($langs->trans('NoBillableTimeSpentSelected'), [], 'errors');
                } elseif ($invoiceLineID <= 0) {
                    setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentities('InvoiceLineToConsume')), [], 'errors');
                } else {
                    if ($nbTimeSpentNotBillable > 0) {
                        setEventMessages($langs->trans('NbTimeSpentNotBillableIgnored', $nbTimeSpentNotBillable), [], 'warnings');
                    }

                    $timeSpentIDs     = $billableTimeSpentIDs;
                    $durationToAssign = dolisirh_get_timespent_duration($billableTimeSpentLines);
                    $invoiceLine      = dolisirh_get_invoice_line_time_data($this->db, $invoiceLineID, $timeSpentIDs);

                    if (empty($invoiceLine)) {
                        setEventMessages($langs->trans('ErrorInvoiceLineWithoutAvailableTime'), [], 'errors');
                    } elseif ($invoiceLine['available_duration'] < $durationToAssign) {
                        setEventMessages($langs->trans('ErrorNotEnoughAvailableTimeOnInvoiceLine', convertSecondToTime($durationToAssign, 'allhourmin'), convertSecondToTime($invoiceLine['available_duration'], 'allhourmin')), [], 'errors');
                    } else {
                        $nbAssignedTimeSpent = dolisirh_assign_timespent_to_invoice_line($this->db, $timeSpentIDs, $invoiceLineID, $invoiceLine['invoice_id']);
                        if ($nbAssignedTimeSpent < 0) {
                            setEventMessages($langs->trans('ErrorAssignTimeSpentToInvoice'), [], 'errors');
                        } else {
                            setEventMessages($langs->trans('TimeSpentAssignedToInvoice', $nbAssignedTimeSpent, $invoiceLine['invoice_ref']), []);
                        }
                    }
                }

                header('Location: ' . $this->getTimeSpentListURL());
                exit;
            }
        }

        if ($this->getActiveContext($parameters, 'userihm')) {
            if ($action == 'update') {
                if (GETPOST('set_timespent_dataset_order') == 'on') {
                    $tabParam['DOLISIRH_TIMESPENT_DATASET_ORDER'] = 1;
                } else {
                    $tabParam['DOLISIRH_TIMESPENT_DATASET_ORDER'] = 0;
                }
                dol_set_user_param($this->db, $conf, $object, $tabParam);
            }
        }

        if ($this->getActiveContext($parameters, 'projectcard')) {
            if ($action == 'builddoc' && strstr(GETPOST('model'), 'projectdocument_odt')) {
                require_once __DIR__ . '/dolisirhdocuments/projectdocument.class.php';

                $document = new ProjectDocument($this->db);

                $moduleNameLowerCase = 'dolisirh';
                $permissiontoadd     = $user->hasRight('projet', 'creer');

                require_once dol_buildpath('/saturne/core/tpl/documents/documents_action.tpl.php');
            }

            if ($action == 'pdfGeneration') {
                $moduleName          = 'DoliSIRH';
                $moduleNameLowerCase = strtolower($moduleName);
                $upload_dir          = $conf->dolisirh->multidir_output[$conf->entity ?? 1];
                $permissiontoadd     = $user->hasRight('projet', 'creer');

                // Action to generate pdf from odt file
                require_once dol_buildpath('/saturne/core/tpl/documents/saturne_manual_pdf_generation_action.tpl.php');

                $urlToRedirect = $_SERVER['REQUEST_URI'];
                $urlToRedirect = preg_replace('/#pdfGeneration$/', '', $urlToRedirect);
                $urlToRedirect = preg_replace('/action=pdfGeneration&?/', '', $urlToRedirect); // To avoid infinite loop

                header('Location: ' . $urlToRedirect);
                exit;
            }
        }

        if (preg_match('/categorycard/', $parameters['context'])) {
            require_once __DIR__ . '/../class/timesheet.class.php';
            require_once __DIR__ . '/../class/certificate.class.php';
            require_once DOL_DOCUMENT_ROOT . '/compta/facture/class/facture.class.php';
            require_once DOL_DOCUMENT_ROOT . '/compta/facture/class/facture-rec.class.php';
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the addMoreActionsButtons function : replacing the parent's function with the one below
     *
     * @param  array  $parameters Hook metadata (context, etc...)
     * @param  object $object     The object to process
     * @return int                0 < on error, 0 on success, 1 to replace standard code
     */
    public function addMoreActionsButtons(array $parameters, $object): int
    {
        global $langs, $user;

        if ($this->getActiveContext($parameters, 'invoicecard')) {
            $product = new Product($this->db);
            if (is_array($object->lines) && !empty($object->lines)) {
                foreach ($object->lines as $factureLine) {
                    if ($factureLine->fk_product > 0) {
                        $product->fetch($factureLine->fk_product);

                        $dateStart       = $factureLine->date_start;
                        $dateEnd         = $factureLine->date_end;
                        $quantity        = $factureLine->qty;
                        $durationValue   = $product->duration_value;
                        $durationUnit    = $product->duration_unit;
                        $plannedWorkload = $quantity * dol_time_plus_duree(0, $durationValue, $durationUnit);
                    }
                }
            }

            if (empty($object->array_options['options_fk_task'])) {
                if (isset($object->fk_project) && !empty($dateStart) && !empty($dateEnd) && (isset($plannedWorkload) && $plannedWorkload != 0)) {
                    print '<div class="inline-block divButAction"><a class="butAction" href="' . $_SERVER['REQUEST_URI'] . '&action=task_create&token=' . newToken() . '">' . $langs->trans('AddTask') . '</a></div>';
                } else {
                    $mesgs  = !isset($object->fk_project) ? $langs->trans('ErrorNoProject') . '<br>' : '';
                    $mesgs .= empty($dateStart) ? $langs->trans('ErrorDateStart') . '<br>' : '';
                    $mesgs .= empty($dateEnd) ? $langs->trans('ErrorDateEnd') . '<br>' : '';
                    $mesgs .= (!isset($plannedWorkload) || $plannedWorkload == 0) ? $langs->trans('ErrorServiceTime') . '<br>' : '';
                    print '<div class="inline-block divButAction"><span class="butActionRefused classfortooltip" title="' . $mesgs . '">' . $langs->trans('AddTask') . '</span></div>';
                }
            }
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the addMoreMassActions function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function addMoreMassActions(array $parameters): int
    {
        global $langs;

        if ($this->getActiveContext($parameters, 'projecttasktime')) {
            // The mass action is already running, the confirmation form is displayed instead of the selector.
            if (GETPOST('massaction', 'alpha') == 'dolisirh_assign_invoice') {
                return 0;
            }

            if ($this->canAssignTimeSpentToInvoice() && $this->projectBillsTime()) {
                $langs->load('dolisirh@dolisirh');
                $this->resprints = '<option value="dolisirh_assign_invoice">' . $langs->trans('AssignTimeSpentToInvoice') . '</option>';
            }
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the doPreMassActions function : replacing the parent's function with the one below
     *
     * @param  array  $parameters Hook metadata (context, etc...)
     * @param  object $object     The object to process
     * @return int                0 < on error, 0 on success, 1 to replace standard code
     */
    public function doPreMassActions(array $parameters, $object): int
    {
        global $langs, $projectstatic;

        if (!$this->getActiveContext($parameters, 'projecttasktime') || GETPOST('cancel', 'alpha')) {
            return 0;
        }
        if (!$this->canAssignTimeSpentToInvoice() || !$this->projectBillsTime()) {
            return 0;
        }

        require_once __DIR__ . '/../lib/dolisirh_invoice.lib.php';

        $langs->loadLangs(['bills', 'dolisirh@dolisirh']);

        $form = new Form($this->db);

        // The invoices of the project third party are shown first, they are the most likely to hold the sold time.
        $priorityThirdPartyID = (int) $projectstatic->socid;

        $out = '';

        if (GETPOST('massaction', 'alpha') == 'dolisirh_assign_invoice') {
            // Confirmation form of the mass action. The lines of a task flagged as not billable are left aside.
            $timeSpentIDs          = isset($parameters['toselect']) && is_array($parameters['toselect']) ? $parameters['toselect'] : [];
            $timeSpentLines        = dolisirh_get_timespent_lines($this->db, $timeSpentIDs);
            $billableTimeSpentIDs  = dolisirh_get_billable_timespent_ids($timeSpentLines);
            $nbTimeSpentNotBillable = count($timeSpentLines) - count($billableTimeSpentIDs);

            $totalDurationToAssign  = dolisirh_get_timespent_duration(array_intersect_key($timeSpentLines, array_flip($billableTimeSpentIDs)));
            $assignableInvoiceLines = dolisirh_get_invoice_lines_with_available_time($this->db, $totalDurationToAssign, $billableTimeSpentIDs, $priorityThirdPartyID);

            ob_start();
            require __DIR__ . '/../core/tpl/timespent_assign_invoice.tpl.php';
            $out .= ob_get_clean();
        }

        // Content of the native "Billed" cells, where Dolibarr offers no hook : it is printed hidden inside the
        // form of the list, then put in place by the JS of the module. It always carries the "not billable"
        // warning shown on every concerned line of the list, and the selector of the line being edited.
        $isTimeSpentBillable    = false;
        $assignableInvoiceLines = [];

        if (GETPOST('action', 'aZ09') == 'editline') {
            $timeSpentID   = GETPOSTINT('lineid');
            $timeSpentLine = dolisirh_get_timespent_lines($this->db, [$timeSpentID])[$timeSpentID] ?? [];

            if (!empty($timeSpentLine) && empty($timeSpentLine['invoice_line_id']) && $timeSpentLine['billable'] == 1) {
                $isTimeSpentBillable    = true;
                $assignableInvoiceLines = dolisirh_get_invoice_lines_with_available_time($this->db, $timeSpentLine['element_duration'], [$timeSpentID], $priorityThirdPartyID);
            }
        }

        ob_start();
        require __DIR__ . '/../core/tpl/timespent_assign_invoice_cell.tpl.php';
        $out .= ob_get_clean();

        $this->resprints = $out;

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the addHtmlHeader function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function addHtmlHeader(array $parameters): int
    {
        if (strpos($parameters['context'], 'projecttasktime') !== false && $this->canAssignTimeSpentToInvoice() && $this->projectBillsTime()) {
            // Standalone script : the time spent list is a native Dolibarr page, the module bundle is not loaded there.
            $scriptPath  = '/dolisirh/js/timespent-invoice.js';
            $scriptFile  = dol_buildpath($scriptPath, 0);
            $scriptMtime = file_exists($scriptFile) ? filemtime($scriptFile) : 1;

            $this->resprints  = '<!-- Includes JS added by module dolisirh -->';
            $this->resprints .= '<script src="' . dol_buildpath($scriptPath, 1) . '?v=' . $scriptMtime . '"></script>';
        }

        return 0; // or return 1 to replace standard code
    }

	/**
	 * Overloading the printCommonFooter function : replacing the parent's function with the one below
	 *
	 * @param  array     $parameters Hook metadata (context, etc...)
	 * @return void
	 * @throws Exception
	 */
	public function printCommonFooter(array $parameters)
	{
        global $conf, $form, $langs, $object, $user;

		$langs->loadLangs(['projects', 'dolisirh@dolisirh']);
		if (in_array('ticketcard', explode(':', $parameters['context']))) {
			if (GETPOST('action') == 'presend_addmessage') {
				$ticket = new Ticket($this->db);
				$result = $ticket->fetch('', GETPOST('ref', 'alpha'), GETPOST('track_id', 'alpha'));
				dol_syslog(var_export($ticket, true), LOG_DEBUG);
				if ($result > 0 && ($ticket->id) > 0) {
					if ( is_array($ticket->array_options) && array_key_exists('options_fk_task', $ticket->array_options) && $ticket->array_options['options_fk_task']>0) { ?>
						<script>
							let InputTime = document.createElement("input");
							InputTime.id = "timespent";
							InputTime.name = "timespent";
							InputTime.type = "number";
							InputTime.value = <?php echo (!empty($conf->global->DOLISIRH_DEFAUT_TICKET_TIME)?$conf->global->DOLISIRH_DEFAUT_TICKET_TIME:0); ?>;
							let $tr = $('<tr>');
							$tr.append($('<td>').append('<?php echo $langs->trans('DoliSIRHNewTimeSpent');?>'));
							$tr.append($('<td>').append(InputTime));

							let currElement = $("form[name='ticket'] > table tbody");
							currElement.append($tr);
						</script>
					<?php } else {
						setEventMessage($langs->trans('MessageNoTaskLink'), 'warnings');
					}
				} else {
					setEventMessages($ticket->error, $ticket->errors, 'errors');
				}
				dol_htmloutput_events();
			}
            if (((GETPOST('action') != 'edit_extras') || (GETPOST('action') == 'edit_extras') && GETPOST('attribute') != 'fk_task') && GETPOST('action') != 'create') {
                if (!empty($object->id)) {
                    require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';

                    $task   = new Task($this->db);
                    $ticket = new Ticket($this->db);

                    $ticket->fetch(!empty(GETPOST('id')) ? (GETPOST('id')) : 0, !empty(GETPOST('ref')) ? GETPOST('ref') : '', !empty(GETPOST('track_id')) ? GETPOST('track_id') : '');
                    $ticket->fetch_optionals();

                    $task_id = $ticket->array_options['options_fk_task'];

                    $task->fetch($task_id);

                    $out = $task->getNomUrl(1, 'blank', 'task', 1);

                    if (!empty($task_id) && $task_id > 0) { ?>
                        <script>
                              jQuery('#ticket_extras_fk_task_<?php echo $ticket->id ?>').html(<?php echo json_encode($out) ?>);
                        </script>
                    <?php }
                }
			}
		}
		if ($this->getActiveContext($parameters, ['projecttaskcard', 'projecttasktime'])) {
			require_once __DIR__ . '/../lib/dolisirh_function.lib.php';

			if (GETPOST('action') == 'toggleTaskFavorite') {
				toggle_task_favorite(GETPOSTINT('id'), $user->id);
			}

			if (is_task_favorite(GETPOSTINT('id'), $user->id)) {
				$favoriteStar = '<span class="fas fa-star toggleTaskFavorite" onclick="toggleTaskFavorite()"></span>';
			} else {
				$favoriteStar = '<span class="far fa-star toggleTaskFavorite" onclick="toggleTaskFavorite()"></span>';
			}
			?>
			<script>
				function toggleTaskFavorite () {
					let token = $('.fiche').find('input[name="token"]').val();
					$.ajax({
						url: document.URL + '&action=toggleTaskFavorite&token='+token,
						type: "POST",
						processData: false,
						contentType: false,
						success: function() {
							let element = $('.toggleTaskFavorite');
							if (element.hasClass('fas')) {
								element.removeClass('fas')
								element.addClass('far')
							} else if (element.hasClass('far')) {
								element.removeClass('far')
								element.addClass('fas')
							}
						},
						error: function ( resp ) {

						}
					});
				}
				let element = jQuery('.fas.fa-tasks');
				element.closest('.tabBar').find('.marginbottomonly.refid').html(<?php echo json_encode($favoriteStar) ?> + element.closest('.tabBar').find('.marginbottomonly.refid').html());
			</script>
			<?php
		}
		if ($this->getActiveContext($parameters, 'projecttaskscard')) {
			global $db;

			require_once __DIR__ . '/../lib/dolisirh_function.lib.php';

			$task = new Task($db);

			$tasksarray = $task->getTasksArray(0, 0, GETPOST('id'));
			if (is_array($tasksarray) && !empty($tasksarray)) {
				foreach ($tasksarray as $linked_task) {
					if (is_task_favorite($linked_task->id, $user->id)) {
						$favoriteStar = '<span class="fas fa-star toggleTaskFavorite" id="'. $linked_task->id .'" onclick="toggleTaskFavoriteWithId(this.id)"></span>';
					} else {
						$favoriteStar = '<span class="far fa-star toggleTaskFavorite" id="'. $linked_task->id .'" onclick="toggleTaskFavoriteWithId(this.id)"></span>';
					}
					?>
					<script>
						jQuery('#row-'+<?php echo json_encode($linked_task->id) ?>).find('.nowraponall').first().html(jQuery('#row-'+<?php echo json_encode($linked_task->id) ?>).find('.nowraponall').first().html()  + ' ' + <?php echo json_encode($favoriteStar) ?>  )
					</script>
					<?php
				}
			}
		}
		if ($this->getActiveContext($parameters, 'tasklist')) {
			global $db;

			require_once __DIR__ . '/../lib/dolisirh_function.lib.php';

			$task = new Task($db);

			$tasksarray = $task->getTasksArray(0, 0, GETPOST('id'));

			if (is_array($tasksarray) && !empty($tasksarray)) {
				foreach ($tasksarray as $linked_task) {
					if (is_task_favorite($linked_task->id, $user->id)) {
						$favoriteStar = '<span class="fas fa-star toggleTaskFavorite" id="'. $linked_task->id .'" onclick="toggleTaskFavoriteWithId(this.id)"></span>';
					} else {
						$favoriteStar = '<span class="far fa-star toggleTaskFavorite" id="'. $linked_task->id .'" onclick="toggleTaskFavoriteWithId(this.id)"></span>';
					}
					?>
					<script>
						if (typeof taskId == null) {
							taskId = <?php echo json_encode($linked_task->id); ?>
						} else {
							taskId = <?php echo json_encode($linked_task->id); ?>
						}
						jQuery("tr[data-rowid="+taskId+"] .nowraponall:not(.tdoverflowmax150)").html(jQuery("tr[data-rowid="+taskId+"] .nowraponall:not(.tdoverflowmax150)").html()  + ' ' + <?php echo json_encode($favoriteStar) ?>  )
					</script>
					<?php
				}
			}
		}

		if ($this->getActiveContext($parameters, 'invoicereccard')) {
			if (GETPOST('action') == 'create') {
				require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

				$form      = new Form($this->db);
				$categorie = new Categorie($this->db);

				// Categories
                if (!empty($conf->categorie->enabled) && isset($categorie->MAP_ID['facturerec'])) {
					$html = '<td class="valignmiddle">'.$langs->trans('Categories').'</td><td>';
                    $cate_arbo = $form->select_all_categories('facturerec', '', 'parent', 64, 0, 1);
					$html .= img_picto('', 'category') . $form::multiselectarray('categories', $cate_arbo, GETPOST('categories', 'array'), '', 0, 'quatrevingtpercent widthcentpercentminusx');
					$html .= '</td>'; ?>
					<script>
						jQuery('.fiche').find('.tabBar').find('.border tr:last').first().html(<?php echo json_encode($html) ?>);
					</script>
				<?php }
			}
		}

        if ($this->getActiveContext($parameters, 'actioncard')) { ?>
            <script>
                function getDiffTimestampEvent() {
                    let dayap   = $('#apday').val();
                    let monthap = $('#apmonth').val();
                    let yearap  = $('#apyear').val();
                    let hourap  = $('#aphour').val() > 0 ? $('#aphour').val() : 0;
                    let minap   = $('#apmin').val() > 0 ? $('#apmin').val() : 0;

                    let dayp2   = $('#p2day').val();
                    let monthp2 = $('#p2month').val();
                    let yearp2  = $('#p2year').val();
                    let hourp2  = $('#p2hour').val() > 0 ? $('#p2hour').val() : 0;
                    let minp2   = $('#p2min').val() > 0 ? $('#p2min').val() : 0;

                    if (yearap != '' && monthap != '' && dayap != '' && yearp2 != '' && monthp2 != '' && dayp2 != '') {
                        let dateap = new Date(yearap, monthap - 1, dayap, hourap, minap);
                        let datep2 = new Date(yearp2, monthp2 - 1, dayp2, hourp2, minp2);

                        let difftimestamp = (datep2.getTime() - dateap.getTime()) / 3600000;
                        let difftimestampInMin = ((datep2.getTime() - dateap.getTime()) / 60000)
                        let displaydifftimestamp = '';
                        if ((difftimestampInMin % 60) == 0) {
                            displaydifftimestamp = difftimestamp + ' H';
                        } else {
                            displaydifftimestamp = (difftimestampInMin - (difftimestampInMin % 60)) / 60 + ' H ' + Math.abs((difftimestampInMin % 60)) + ' min';
                        }
                        let color = difftimestamp > 0 ? 'rgb(0,128,0)' : 'rgb(255,0,0)';
                        let element = '<span class="difftimestamp" style="color:' + color + '; font-weight: bold" >' + displaydifftimestamp + '</span>';
                        if ($('.difftimestamp').length > 0) {
                            $('.difftimestamp').remove();
                        }
                        return $('.fulldayendhour').parent().after(element);
                    }
                }
                $('#ap, #aphour, #apmin, #p2, #p2hour, #p2min').change(function () {
                    setTimeout(function () {
                        getDiffTimestampEvent();
                    }, 100);
                });

                // Time spent needs a task and an end date: refused by the trigger, the creation form would come back empty (issue #573)
                $('form[name="formaction"]').has('input[name="action"][value="add"]').on('submit', function (event) {
                    if (!$('input[name="options_timespent"]').is(':checked')) {
                        return true;
                    }
                    let taskId  = parseInt($('#taskid').val(), 10);
                    let message = '';
                    if (!(taskId > 0)) {
                        message = <?php echo json_encode($langs->transnoentities('MissingTaskWithTimeSpentOption')); ?>;
                    } else if ($('#p2').val() === '') {
                        message = <?php echo json_encode($langs->transnoentities('MissingEndDateWithTimeSpentOption')); ?>;
                    }
                    if (message === '') {
                        return true;
                    }
                    event.preventDefault();
                    if (typeof $.jnotify === 'function') {
                        $.jnotify(message, 'error', true);
                    } else {
                        alert(message);
                    }
                    return false;
                });
            </script>
		<?php }

        if ($this->getActiveContext($parameters, 'userihm')) {
            $pictopath = dol_buildpath('/dolisirh/img/dolisirh_color.png', 1);
			$picto = img_picto('', $pictopath, '', 1, 0, 0, '', 'pictoModule');

            $out = '<tr class="oddeven"><td>' . $picto . $langs->trans('TimeSpentDatasetOrder') . '</td>';
            $out .= '<td>' . $langs->trans('ByProject/Task') .'</td>';
            $out .= '<td class="nowrap"><input class="oddeven" name="set_timespent_dataset_order" type="checkbox"' . (GETPOST('action') == 'edit' ? '' : ' disabled ') . (!empty($user->conf->DOLISIRH_TIMESPENT_DATASET_ORDER) ? ' checked' : '') . '>' . $langs->trans('UsePersonalValue') . '</td>';
            $out .= '<td>' . $langs->trans('ByTask/Project') . '</td></tr>';

            if (GETPOST('action') == 'edit') : ?>
                <script>
                    let currentElement = $('table:nth-child(7) .oddeven:last-child');
                    currentElement.after(<?php echo json_encode($out); ?>);
                </script>
            <?php else : ?>
                <script>
                    let currentElement = $('table:nth-child(1) tr.oddeven:last-child').first();
                    currentElement.after(<?php echo json_encode($out); ?>);
                </script>
            <?php endif;
        }

        if ($this->getActiveContext($parameters, 'projectcard')) {
            if (GETPOST('action') != 'create') {
                global $user;

                // saturne_asset_full_url() for the assets printed below: without a version, the browser keeps serving the previous release
                dol_include_once('/saturne/lib/asset.lib.php');

                print '<link rel="stylesheet" type="text/css" href="' . saturne_asset_full_url('/saturne/css/saturne.min.css') . '">';

                $moduleNameLowerCase = 'dolisirh';

                dol_include_once('/saturne/lib/documents.lib.php');

                $object = new Project($this->db);
                $object->fetch(GETPOSTINT('id'), GETPOST('ref','alpha'));

                // The project can belong to another entity shared with the current one, where DoliSIRH
                // is not enabled : multidir_output has no key for it, so fall back on the current entity.
                $objectEntity = (empty($object->entity) ? $conf->entity : $object->entity);
                $upload_dir   = $conf->dolisirh->multidir_output[$objectEntity] ?? $conf->dolisirh->multidir_output[$conf->entity];
                $objRef       = dol_sanitizeFileName($object->ref);
                $dirFiles     = $object->element . 'document/' . $objRef;
                $fileDir      = $upload_dir . '/' . $dirFiles;
                $urlSource    = $_SERVER['PHP_SELF'] . '?id=' . $object->id;

                $permissionToAdd    = $user->hasRight('projet', 'creer');
                $permissionToDelete = $user->hasRight('projet', 'supprimer');

                $html = saturne_show_documents('dolisirh:ProjectDocument', $dirFiles, $fileDir, $urlSource, $permissionToAdd, $permissionToDelete, '', 1, 0, 0, 0, '', '', '', '', '', $object);
                ?>

                <script src="<?php echo saturne_asset_full_url('/saturne/js/saturne.min.js'); ?>"></script>
                <script>
                    jQuery('.fichehalfleft .div-table-responsive-no-min').append(<?php echo json_encode($html) ; ?>)
                </script>
                <?php
            }
        }

		if ($this->getActiveContext($parameters, ['timesheetcard']) && GETPOST('action') == 'create') {
			?>
			<script>
				// The core leaves out the button to create a third party when the form has a backtopage
				$('.field_fk_soc .butActionNew').attr('href', function (index, href) { return href.replace('fk_societe', 'fk_soc'); });
			</script>
			<?php
		}

		if (preg_match('/categoryindex/', $parameters['context'])) {
			dol_include_once('/saturne/lib/asset.lib.php');
			print '<script src="' . saturne_asset_full_url('/dolisirh/js/dolisirh.js') . '"></script>';
		}
		if (GETPOST('action') == 'toggleTaskFavorite') {
            toggle_task_favorite(GETPOSTINT('taskId'), $user->id);
		}
		?>
		<script>
			function toggleTaskFavoriteWithId (taskId) {
				let token = $('#searchFormList').find('input[name="token"]').val();
				let querySeparator = '?';

				document.URL.match(/\?/) ? querySeparator = '&' : 1

				$.ajax({
					url: document.URL + querySeparator + 'action=toggleTaskFavorite&taskId='+ parseInt(taskId) +'&token='+token,
					type: "POST",
					processData: false,
					contentType: false,
					success: function() {
						let taskContainer = $('#'+taskId)

						if (taskContainer.hasClass('fas')) {
							taskContainer.removeClass('fas')
							taskContainer.addClass('far')
						} else if (taskContainer.hasClass('far')) {
							taskContainer.removeClass('far')
							taskContainer.addClass('fas')
						}
					},
					error: function(resp) {

					}
				});
			}
		</script>
		<?php
	}

    /**
     * Overloading the constructCategory function : replacing the parent's function with the one below.
     *
     * @param  array $parameters Hook metadata (context, etc...).
     * @return int               0 so that results are merged with other modules ones (1 would replace them)
     */
    public function constructCategory(array $parameters): int
    {
        // Test the whole context: currentcontext is the first DoliSIRH context initialized in the request, not necessarily 'category'
        if (strpos($parameters['context'], 'category') !== false) {
            $tags = [
                'facture' => [
                    'id'        => 436370001,
                    'code'      => 'facture',
                    'obj_class' => 'Facture',
                    'obj_table' => 'facture',
                ],
                'facturerec' => [
                    'id'        => 436370002,
                    'code'      => 'facturerec',
                    'obj_class' => 'FactureRec',
                    'obj_table' => 'facture_rec',
                ],
                'timesheet' => [
                    'id'        => 436370003,
                    'code'      => 'timesheet',
                    'obj_class' => 'TimeSheet',
                    'obj_table' => 'dolisirh_timesheet',
                ],
                'certificate' => [
                    'id'        => 436370004,
                    'code'      => 'certificate',
                    'obj_class' => 'Certificate',
                    'obj_table' => 'saturne_object_certificate',
                ]
            ];

            $this->results = $tags;
        }

        return 0;
    }

	/**
	 * Overloading the formObjectOptions function : replacing the parent's function with the one below
	 *
	 * @param array       $parameters Hook metadata (context, etc...)
	 * @param object      $object     Object
	 * @param string|null $action     Current action (if set). Generally create or edit or null
	 * @return void
	 */
	public function formObjectOptions(array $parameters, $object, ?string $action)
	{
		global $conf, $langs, $user;

		if ($this->getActiveContext($parameters, 'invoicecard')) {
			require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

			$form      = new Form($this->db);
			$categorie = new Categorie($this->db);

			// Another module's constructCategory hook may have dropped our tag types (e.g. by returning 1)
			if (!isset($categorie->MAP_ID['facture'])) {
				return;
			}

			if ($action == 'create') {
				if (!empty($conf->categorie->enabled)) {
					// Categories, under a name of their own : the core field of the invoice tags is also named categories
					print '<tr><td>' . $langs->trans('Categories') . '</td><td>';
					$cate_arbo = $form->select_all_categories('facture', '', 'parent', 64, 0, 1);
					print img_picto('', 'category') . $form->multiselectarray('dolisirh_categories', $cate_arbo, GETPOST('dolisirh_categories', 'array'), 0, 0, 'quatrevingtpercent widthcentpercentminusx', 0, 0);
					print '</td></tr>';
				}
			} elseif (isModEnabled('categorie')) {
				// Categories, editable after creation as the core invoice tags
				print '<tr><td>';
				print '<table class="nobordernopadding centpercent"><tr><td>' . $langs->trans('Categories') . '</td>';
				print '<td class="right">';
				if ($action != 'editdolisirhcategories' && $user->hasRight('facture', 'creer')) {
					print '<a class="editfielda" href="' . DOL_URL_ROOT . '/compta/facture/card.php?facid=' . $object->id . '&action=editdolisirhcategories&token=' . newToken() . '">' . img_edit() . '</a>';
				}
				print '</td></tr></table>';
				print '</td><td>';
				if ($action == 'editdolisirhcategories' && $user->hasRight('facture', 'creer')) {
					$selectedCategories = $categorie->containing($object->id, 'facture', 'id');
					print '<form method="POST" action="' . DOL_URL_ROOT . '/compta/facture/card.php?facid=' . $object->id . '">';
					print '<input type="hidden" name="token" value="' . newToken() . '">';
					print '<input type="hidden" name="action" value="setdolisirhcategories">';
					print img_picto('', 'category') . $form->multiselectarray('dolisirh_categories', $form->select_all_categories('facture', '', 'parent', 64, 0, 1), is_array($selectedCategories) ? $selectedCategories : [], 0, 0, 'quatrevingtpercent widthcentpercentminusx', 0, 0);
					print '<input type="submit" class="button valignmiddle smallpaddingimp" value="' . $langs->trans('Modify') . '">';
					print '</form>';
				} else {
					print $form->showCategories($object->id, 'facture', 1);
				}
				print '</td></tr>';
			}
		}
		if ($this->getActiveContext($parameters, 'invoicereccard')) {
			require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

			$form      = new Form($this->db);
			$categorie = new Categorie($this->db);

			if (!isset($categorie->MAP_ID['facturerec'])) {
				return;
			}

			if ($action == '') {
				// Categories
				if ($conf->categorie->enabled) {
					print '<tr><td class="valignmiddle">'.$langs->trans('Categories').'</td><td>';
					print $form->showCategories($object->id, 'facturerec', 1);
					print '</td></tr>';
				}
			}
		}
	}

	/**
	 * Overloading the afterCreationOfRecurringInvoice function : replacing the parent's function with the one below
	 *
	 * @param array  $parameters Hook metadata (context, etc...)
	 * @param object $object     Object
	 * @return void
	 */
	public function afterCreationOfRecurringInvoice(array $parameters, $object)
	{
		if ($this->getActiveContext($parameters, ['cron', 'cronjoblist'])) {
			require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
			require_once __DIR__ . '/../lib/dolisirh_function.lib.php';

			$cat = new Categorie($this->db);

			$categories = $cat->containing($parameters['facturerec']->id, 'facturerec');
			if (is_array($categories) && !empty($categories)) {
				foreach ($categories as $category) {
					$categoryArray[] =  $category->id;
				}
				if (!empty($categoryArray)) {
                    $object->setCategoriesCommon($categoryArray, 'facture', false);
				}
			}
		}
	}

	/**
	 * Overloading the printObjectLine function : replacing the parent's function with the one below
	 *
	 * @param array $parameters Hook metadata (context, etc...)
	 * @return void
	 */
	public function printObjectLine(array $parameters)
	{
		if ($this->getActiveContext($parameters, 'timesheetcard')) {
			if ($parameters['line']->fk_product > 0) {
				require_once DOL_DOCUMENT_ROOT . '/product/class/product.class.php';

				$product = new Product($this->db);

				$product->fetch($parameters['line']->fk_product);
				$parameters['line']->ref           = $product->ref;
				$parameters['line']->label         = $product->label;
				$parameters['line']->product_label = $product->label;
				$parameters['line']->description   = $product->description;
			}
		}
	}

	/**
	 * Overloading the deleteFile function : replacing the parent's function with the one below
	 *
	 * @param  array     $parameters Hook metadata (context, etc...)
	 * @param  object    $object     Object
	 * @return void
	 * @throws Exception
	 */
	public function deleteFile(array $parameters, $object)
	{

		if ($this->getActiveContext($parameters, 'timesheetcard') && !preg_match('/signature|odtaspdf/', $parameters['file'])) {
			global $user;

			require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';

			$signatory = new SaturneSignature($this->db, 'dolisirh');
			$usertmp   = new User($this->db);
			$task      = new Task($this->db);

			$object->status = $object::STATUS_DRAFT;
			$object->update($user, false);
			$signatories = $signatory->fetchSignatories($object->id, 'timesheet');
			if ( ! empty($signatories) && $signatories > 0) {
				foreach ($signatories as $signatory) {
					$signatory->status = $signatory::STATUS_REGISTERED;
					$signatory->signature = '';
					$signatory->update($user, false);
				}
			}

			$usertmp->fetch($object->fk_user_assign);
            $versionEighteenOrMore = 0;
            if ((float) DOL_VERSION >= 18.0) {
                $versionEighteenOrMore = 1;
            }
            if ($versionEighteenOrMore) {
                $filter = ' AND ptt.element_date BETWEEN ' . "'" .dol_print_date($object->date_start, 'dayrfc') . "'" . ' AND ' . "'" . dol_print_date($object->date_end, 'dayrfc'). "'";
            } else {
                $filter = ' AND ptt.task_date BETWEEN ' . "'" .dol_print_date($object->date_start, 'dayrfc') . "'" . ' AND ' . "'" . dol_print_date($object->date_end, 'dayrfc'). "'";
            }
			$alltimespent = $task->fetchAllTimeSpent($usertmp, $filter);
			foreach ($alltimespent as $timespent) {
				$task->fetchObjectLinked(null, '', $timespent->timespent_id, 'project_task_time');
				if (isset($task->linkedObjects['dolisirh_timesheet'])) {
					$object->element = 'dolisirh_timesheet';
					$object->deleteObjectLinked(null, '', $timespent->timespent_id, 'project_task_time');
				}
			}
		}
	}

	/**
	 * Overloading the printFieldListOption function : replacing the parent's function with the one below
	 *
	 * @param array $parameters Hook metadata (context, etc...)
	 * @return void
	 */
	public function printFieldListOption(array $parameters)
	{
		if ($this->getActiveContext($parameters, 'projecttasktime')) {
			global $langs;

			$parameters['arrayfields']['fk_timesheet'] = array(
				'label' => $langs->trans('TimeSheet'),
				'checked' => 1,
				'enabled' => 1
			);

			if (!empty($parameters['arrayfields']['fk_timesheet']['checked'])) {
				print '<td class="liste_titre"></td>';
			}
		}
	}

    /**
     * Overloading the printFieldListTitle function : replacing the parent's function with the one below
     *
     * @param array $parameters Hook metadata (context, etc...)
     * @return void
     */
    public function printFieldListTitle(array $parameters)
    {
        // The form to add time spent calls this hook too, without the sort parameters of the list
        if ($this->isTimeSpentList($parameters)) {
            global $langs;

            $parameters['arrayfields']['fk_timesheet'] = array(
                'label' => $langs->trans('TimeSheet'),
                'checked' => 1,
                'enabled' => 1
            );

            if (!empty($parameters['arrayfields']['fk_timesheet']['checked'])) {
                print_liste_field_titre($parameters['arrayfields']['fk_timesheet']['label'], $_SERVER['PHP_SELF'], 'fk_timesheet', '', $parameters['param'], '', $parameters['sortfield'], $parameters['sortorder'], 'center ');
            }
        }
    }

    /**
     * Overloading the printFieldListValue function : replacing the parent's function with the one below
     *
     * @param array $parameters Hook metadata (context, etc...)
     * @return void
     */
    public function printFieldListValue(array $parameters)
    {
        // The form to add time spent calls this hook too, without any time spent line to look the time sheet for
        if ($this->isTimeSpentList($parameters)) {
            global $langs;

            require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';

            $task = new Task($this->db);

            $parameters['arrayfields']['fk_timesheet'] = array(
                'label' => $langs->trans('TimeSheet'),
                'checked' => 1,
                'enabled' => 1
            );

            if (!empty($parameters['arrayfields']['fk_timesheet']['checked'])) {
                print '<td class="center">';
                $task->fetchObjectLinked(null, '', $parameters['obj']->rowid, 'project_task_time');
                if (isset($task->linkedObjects['dolisirh_timesheet'])) {
                    $timesheet = (reset($task->linkedObjects['dolisirh_timesheet']));
                    print $timesheet->getNomUrl(1);
                }
                print '</td>';
            }
        }
    }

    /**
     * Tell if the current user is allowed to assign time spent lines to an invoice service line. The assignment
     * takes place in the native "Billed" column of the time spent list, so it is only offered where Dolibarr
     * displays that column : PROJECT_BILL_TIME_SPENT set and tasks not hidden.
     *
     * @return bool True if the user can assign time spent to an invoice.
     */
    protected function canAssignTimeSpentToInvoice(): bool
    {
        global $user;

        if (getDolGlobalInt('PROJECT_HIDE_TASKS') || !getDolGlobalInt('PROJECT_BILL_TIME_SPENT')) {
            return false;
        }
        if (!isModEnabled('facture') || !$user->hasRight('facture', 'lire')) {
            return false;
        }

        return $user->hasRight('projet', 'time') || $user->hasRight('projet', 'all', 'creer');
    }

    /**
     * Tell if the project of the displayed list bills its time. The native "Billed" column, hence the invoice
     * assignment, is only displayed for such a project.
     *
     * @return bool True if the project bills its time.
     */
    protected function projectBillsTime(): bool
    {
        global $projectstatic;

        return is_object($projectstatic) && !empty($projectstatic->usage_bill_time);
    }

    /**
     * Get the URL of the time spent list, without any mass action parameter.
     *
     * @return string URL of the time spent list.
     */
    protected function getTimeSpentListURL(): string
    {
        // The mass action form posts on PHP_SELF without any query string, the context is rebuilt from its hidden fields.
        $urlParameters = [];
        foreach (['id', 'ref', 'projectid', 'withproject', 'tab', 'contextpage', 'sortfield', 'sortorder', 'limit', 'page'] as $parameterName) {
            $parameterValue = GETPOST($parameterName, 'alphanohtml');
            if ($parameterValue !== '' && $parameterValue !== '0') {
                $urlParameters[$parameterName] = $parameterValue;
            }
        }

        return $_SERVER['PHP_SELF'] . (!empty($urlParameters) ? '?' . http_build_query($urlParameters) : '');
    }

    /**
     *  Overloading the printFieldListSelect function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...).
     * @return int               0 < on error, 0 on success, 1 to replace standard code.
     */
    public function printFieldListSelect(array $parameters): int
    {
        global $conf;

        $type = $this->getInvoiceListCategoryType($parameters);
        if ($type && isModEnabled('categorie') && !empty($this->getInvoiceListSearchCategories($type))) {
            $conf->global->MAIN_DISABLE_FULL_SCANLIST = 1;
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     *  Overloading the printFieldListWhere function : replacing the parent's function with the one below
     *
     *  The tag filter is a WHERE EXISTS, as the core one : a join on the tag table returned an invoice once per tag
     *
     * @param  array $parameters Hook metadata (context, etc...).
     * @return int               0 < on error, 0 on success, 1 to replace standard code.
     */
    public function printFieldListWhere(array $parameters): int
    {
        // HookManager does not empty resprints between two methods : a value left by a previous hook would be added
        $this->resprints = '';

        $type = $this->getInvoiceListCategoryType($parameters);
        if ($type && isModEnabled('categorie')) {
            $searchCategorySqlList = [];
            foreach ($this->getInvoiceListSearchCategories($type) as $searchCategory) {
                $tagSql = 'SELECT cdsirh.fk_' . $type . ' FROM ' . $this->db->prefix() . 'categorie_' . $type . ' as cdsirh WHERE cdsirh.fk_' . $type . ' = f.rowid';
                if ($searchCategory == -2) {
                    $searchCategorySqlList[] = 'NOT EXISTS (' . $tagSql . ')';
                } elseif ($searchCategory > 0) {
                    $searchCategorySqlList[] = 'EXISTS (' . $tagSql . ' AND cdsirh.fk_categorie = ' . ((int) $searchCategory) . ')';
                }
            }
            if (!empty($searchCategorySqlList)) {
                $this->resprints = ' AND (' . implode(' AND ', $searchCategorySqlList) . ')';
            }
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     *  Overloading the printFieldPreListTitle function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...).
     * @return int               0 < on error, 0 on success, 1 to replace standard code.
     */
    public function printFieldPreListTitle(array $parameters): int
    {
        global $db, $user;

        // HookManager does not empty resprints between two methods : a value left by a previous hook would be printed
        $this->resprints = '';

        // Filter on categories.
        $type = $this->getInvoiceListCategoryType($parameters);
        if ($type && isModEnabled('categorie') && $user->hasRight('categorie', 'lire')) {
            require_once DOL_DOCUMENT_ROOT . '/core/class/html.formcategory.class.php';
            $formCategory = new FormCategory($db);
            $this->resprints = $formCategory->getFilterBox($type, $this->getInvoiceListSearchCategories($type));
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     *  Overloading the printFieldListSearchParam function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...).
     * @return int               0 < on error, 0 on success, 1 to replace standard code.
     */
    public function printFieldListSearchParam(array $parameters): int
    {
        // HookManager does not empty resprints between two methods : the tags are added to an empty string
        $this->resprints = '';

        $type = $this->getInvoiceListCategoryType($parameters);
        if ($type && isModEnabled('categorie')) {
            foreach ($this->getInvoiceListSearchCategories($type) as $searchCategory) {
                $this->resprints .= '&search_category_' . $type . '_list[]=' . urlencode((string) $searchCategory);
            }
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Return the DoliSIRH tag type of the invoice list shown : invoices or invoice templates
     *
     * @param  array  $parameters Hook metadata (context, etc...)
     * @return string             Category type : facture, facturerec, empty string out of these lists
     */
    private function getInvoiceListCategoryType(array $parameters): string
    {
        switch ($this->getActiveContext($parameters, ['invoicelist', 'invoicereclist'])) {
            case 'invoicelist':
                return 'facture';
            case 'invoicereclist':
                return 'facturerec';
            default:
                return '';
        }
    }

    /**
     * Return the tags selected in the DoliSIRH tag filter of an invoice list
     *
     * The button that removes the filters posts the whole form : the core only empties its own filters, this one is
     * emptied here
     *
     * @param  string $type Category type : facture or facturerec
     * @return int[]        Selected tag ids, -2 for the invoices without tag
     */
    private function getInvoiceListSearchCategories(string $type): array
    {
        // All tests are required to be compatible with all browsers, as in the core lists
        if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter', 'alpha') || GETPOST('button_removefilter.x', 'alpha')) {
            return [];
        }

        return array_map('intval', GETPOST('search_category_' . $type . '_list', 'array'));
    }

    /**
     * Overloading the saturneAdminObjectConst function : replacing the parent's function with the one below.
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code.
     */
    public function saturneAdminObjectConst(array $parameters): int
    {
        if ($this->getActiveContext($parameters, 'timesheetadmin')) {
            $constArray['dolisirh'] = [
                'PrefillDate' => [
                    'name'        => 'PrefillDate',
                    'description' => 'PrefillDateDescription',
                    'code'        => 'DOLISIRH_TIMESHEET_PREFILL_DATE',
                ],
                'AddAttendantsConf' => [
                    'name'        => 'AddAttendantsConf',
                    'description' => 'AddAttendantsDescription',
                    'code'        => 'DOLISIRH_TIMESHEET_ADD_ATTENDANTS',
                ],
                'CheckDateEnd' => [
                    'name'        => 'CheckDateEnd',
                    'description' => 'CheckDateEndDescription',
                    'code'        => 'DOLISIRH_TIMESHEET_CHECK_DATE_END',
                ],
                'ShowTasksWithTimespentOnTimeSheet' => [
                    'name'        => 'ShowTasksWithTimespentOnTimeSheet',
                    'description' => 'ShowTasksWithTimespentOnTimeSheetDescription',
                    'code'        => 'DOLISIRH_SHOW_TASKS_WITH_TIMESPENT_ON_TIMESHEET',
                ],
                'AllowDifferenceBetweenPassedAndWorkingHours' => [
                    'name'        => 'AllowDifferenceBetweenPassedAndWorkingHours',
                    'description' => 'AllowDifferenceBetweenPassedAndWorkingHoursDescription',
                    'code'        => 'DOLISIRH_ALLOW_DIFFERENCE_BETWEEN_PASSED_AND_WORKING_HOURS',
                ]
            ];
            $this->results = $constArray;
            return 1;
        }

        return 0; // or return 1 to replace standard code.
    }

    /**
     * Overloading the saturneAdminDocumentData function : replacing the parent's function with the one below.
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code.
     */
    public function saturneAdminDocumentData(array $parameters): int
    {
        if ($this->getActiveContext($parameters, 'dolisirhadmindocuments')) {
            $types = [
                'TimeSheetDocument' => [
                    'documentType' => 'timesheetdocument',
                    'picto'        => 'fontawesome_fa-calendar-check_fas_#d35968'
                ],
                'CertificateDocument' => [
                    'documentType' => 'certificatedocument',
                    'picto'        => 'fontawesome_fa-user-graduate_fas_#d35968'
                ]
            ];
            $this->results = $types;
        }

        return 0; // or return 1 to replace standard code.
    }

    /**
     * Overloading the saturneIndex function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function saturneIndex(array $parameters): int
    {
        global $conf, $langs, $moduleName;

        if (strpos($parameters['context'], 'dolisirhindex') !== false) {
            if (getDolGlobalInt('DOLISIRH_HR_PROJECT_SET') < 2) {
                $out  = '<div class="wpeo-notice notice-info">';
                $out .= '<div class="notice-content">';
                $out .= '<div class="notice-title"><strong>' . $langs->trans('SetupDefaultDataNotCreated', $moduleName) . '</strong></div>';
                $out .= '<div class="notice-subtitle"><strong>' . $langs->trans('HowToSetupDefaultData', $moduleName) . ' <a href="admin/setup.php">' . $langs->trans('ConfigDefaultData', $moduleName) . '</a></strong></div>';
                $out .= '</div>';
                $out .= '</div>';

                $this->resprints = $out;
            }
        }

        return 0; // or return 1 to replace standard code
    }

	/**
	 * Overloading the hookSetManifest function : replacing the parent's function with the one below
	 *
	 * @param  array $parameters Hook metadata (context, etc...)
	 * @return int               0 < on error, 0 on success, 1 to replace standard code
	 */
	public function hookSetManifest(array $parameters): int
	{
		global $conf;

		if (strpos($_SERVER['PHP_SELF'], 'dolisirh') !== false) {
			// Entity: the manifest is read without session, it would give the name of the first company.
			// Version: the manifest is cached 3 hours, a change of the file would not reach the install dialog
			$this->resprints = dol_buildpath('/dolisirh/manifest.json.php', 1) . '?entity=' . ((int) $conf->entity) . '&v=' . filemtime(dirname(__DIR__) . '/manifest.json.php');
			return 1;
		}

		return 0;
	}

    /**
     * Overloading the checkSecureAccess function : replacing the parent's function with the one below
     *
     * The core gives any file of the module to whoever may read the module or the timesheets. The hook can only add an
     * access, so the download of a timesheet the user may not read is stopped here
     *
     * @param  array $parameters Hook metadata (modulepart, original_file, entity, fuser, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function checkSecureAccess(array $parameters): int
    {
        global $conf;

        // A file shared by link is public
        if (($parameters['modulepart'] ?? '') !== 'dolisirh' || GETPOST('hashp', 'aZ09')) {
            return 0;
        }

        require_once __DIR__ . '/../lib/dolisirh_timesheet_rights.lib.php';

        $entity    = (int) ($parameters['entity'] ?: $conf->entity);
        $outputDir = $conf->dolisirh->multidir_output[$entity] ?? $conf->dolisirh->dir_output;
        $filePath  = substr((string) $parameters['original_file'], strlen($outputDir));
        if (!timesheet_is_file_readable($this->db, $parameters['fuser'], $filePath, $entity)) {
            httponly_accessforbidden('Access denied to this timesheet');
        }

        return 0;
    }

    /**
     * Stop the page when the user may not read the timesheet it shows, or one of the timesheets to sign together
     *
     * @param  object $object          Timesheet of the page
     * @param  bool   $isMassSignature The timesheets are given by the ids of the request
     * @return void
     */
    private function checkTimeSheetAccess($object, bool $isMassSignature): void
    {
        global $user;

        require_once __DIR__ . '/timesheet.class.php';
        require_once __DIR__ . '/../lib/dolisirh_timesheet_rights.lib.php';

        $timeSheets = [];
        if ($isMassSignature) {
            foreach (array_filter(array_map('intval', explode(',', GETPOST('ids', 'intcomma')))) as $timeSheetID) {
                $timeSheet = new TimeSheet($this->db);
                if ($timeSheet->fetch($timeSheetID) > 0) {
                    $timeSheets[] = $timeSheet;
                }
            }
        } elseif ($object instanceof TimeSheet && $object->id > 0) {
            $timeSheets[] = $object;
        }

        foreach ($timeSheets as $timeSheet) {
            if (!timesheet_is_user_readable($user, (int) $timeSheet->fk_user_assign)) {
                accessforbidden();
            }
        }
    }

    /**
     * Return the first of the given hook contexts initialized in the current request
     *
     * HookManager runs a method of a module once per hook, with currentcontext set to the first context of the module
     * initialized in the request. DoliSIRH listens to 'main', initialized by main.inc.php before the contexts of the
     * page : currentcontext is then always 'main', so the page contexts are looked for in the whole context string
     *
     * @param  array           $parameters Hook metadata (context, etc...)
     * @param  string|string[] $contexts   Hook context(s) to look for
     * @return string                      First context found, empty string if none
     */
    private function getActiveContext(array $parameters, $contexts): string
    {
        $initializedContexts = explode(':', (string) ($parameters['context'] ?? ''));
        foreach ((array) $contexts as $context) {
            if (in_array($context, $initializedContexts, true)) {
                return $context;
            }
        }

        return '';
    }

    /**
     * Tell if a list hook of the time spent page is called for the list itself, where the time sheet column is shown
     *
     * The page also calls printFieldListTitle and printFieldListValue for its form to add time spent, with only
     * mode = 'create' in the parameters : a line being created is linked to no time sheet, so the column is left out
     * there, title and cell together to keep the form aligned
     *
     * @param  array $parameters Hook metadata (context, mode, etc...)
     * @return bool              True on the time spent list, false elsewhere and on the form to add time spent
     */
    private function isTimeSpentList(array $parameters): bool
    {
        return $this->getActiveContext($parameters, 'projecttasktime') !== '' && ($parameters['mode'] ?? '') !== 'create';
    }
}
