<?php
/* Copyright (C) 2021-2023 EVARISK <technique@evarisk.com>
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
 * \file    core/triggers/interface_99_modDoliSIRH_DolisirhTriggers.class.php
 * \ingroup dolisirh
 * \brief   DoliSIRH trigger.
 */

// Load Dolibarr libraries.
require_once DOL_DOCUMENT_ROOT . '/core/triggers/dolibarrtriggers.class.php';

// Load DoliSIRH libraries.
require_once __DIR__ . '/../../lib/dolisirh_function.lib.php';

/**
 * Class of triggers for DoliSIRH module.
 */
class InterfaceDoliSIRHTriggers extends DolibarrTriggers
{
    /**
     * @var DoliDB Database handler.
     */
    protected $db;

    /**
     * Le coeur type cette propriete comme une enumeration, alors que tous les modules y
     * mettent leur numero de version. Sans cette redeclaration, PHPStan sort « does not
     * accept '23.1.0' » et la baseline gele le numero : le prochain bump fait echouer
     * l'analyse, au pire moment, pendant une release. Issue #695
     *
     * @var string Trigger version.
     */
    public $version;

    /**
     * Constructor.
     *
     * @param DoliDB $db Database handler.
     */
    public function __construct(DoliDB $db)
    {
        $this->db = $db;

        $this->name        = preg_replace('/^Interface/i', '', get_class($this));
        $this->family      = 'demo';
        $this->description = 'DoliSIRH triggers.';
        $this->version     = '23.3.0';
        $this->picto       = 'dolisirh_color@dolisirh';
    }

    /**
     * Trigger name.
     *
     * @return string Name of trigger file.
     */
    public function getName(): string
    {
        return parent::getName();
    }

    /**
     * Trigger description.
     *
     * @return string Description of trigger file.
     */
    public function getDesc(): string
    {
        return parent::getDesc();
    }

    /**
     * Function called when a Dolibarr business event is done.
     * All functions "runTrigger" are triggered if file
     * is inside directory core/triggers.
     *
     * @param  string       $action Event action code.
     * @param  CommonObject $object Object.
     * @param  User         $user   Object user.
     * @param  Translate    $langs  Object langs.
     * @param  Conf         $conf   Object conf.
     * @return int                  0 < if KO, 0 if no triggered ran, >0 if OK.
     * @throws Exception
     */
    public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf): int
    {
        if (!isModEnabled('dolisirh')) {
            return 0; // If module is not enabled, we do nothing.
        }

        // Every event of the instance comes through here, also those another module sends with an object that is not
        // a CommonObject (ExternalAccess passes its Context on externalAccessInitController): none of them concerns
        // DoliSIRH, and the event prepared below reads an id and element that such an object may lack
        if (!($object instanceof CommonObject)) {
            return 0;
        }

        // Data and type of action are stored into $object and $action.
        dol_syslog("Trigger '" . $this->name . "' for action '$action' launched by " . __FILE__ . '. id=' . $object->id);

        require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
        $now        = dol_now();
        $actioncomm = new ActionComm($this->db);

        $actioncomm->elementtype = $object->element . '@dolisirh';
        $actioncomm->type_code   = 'AC_OTH_AUTO';
        $actioncomm->datep       = $now;
        $actioncomm->elementid   = $object->id;
        $actioncomm->userownerid = $user->id;
        $actioncomm->percentage  = -1;

        if (getDolGlobalInt('DOLISIRH_ADVANCED_TRIGGER') === 1 &&
            method_exists($object, 'getTriggerDescription') &&
            !empty($object->fields)) {
            $actioncomm->note_private = $object->getTriggerDescription();
        }

        switch ($action) {
            // CREATE
            case 'ACTION_CREATE':
                if (((int) $object->fk_element) > 0 && $object->elementtype == 'ticket' && preg_match('/^TICKET_/', $object->code)) {
                    dol_syslog('Add time spent');
                    $result = 0;
                    $ticket = new Ticket($this->db);
                    $result = $ticket->fetch($object->fk_element);
                    dol_syslog(var_export($ticket, true), LOG_DEBUG);
                    if ($result > 0 && ($ticket->id) > 0) {
                        if (is_array($ticket->array_options) && array_key_exists('options_fk_task', $ticket->array_options) && $ticket->array_options['options_fk_task'] > 0 && !empty(GETPOST('timespent', 'int'))) {
                            require_once DOL_DOCUMENT_ROOT .'/projet/class/task.class.php';
                            $task   = new Task($this->db);
                            $result = $task->fetch($ticket->array_options['options_fk_task']);
                            dol_syslog(var_export($task, true), LOG_DEBUG);
                            if ($result > 0 && ($task->id) > 0) {
                                $task->timespent_note     = $object->note_private;
                                $task->timespent_duration = GETPOST('timespent', 'int') * 60; // We store duration in seconds
                                $task->timespent_date     = dol_now();
                                $task->timespent_withhour = 1;
                                $task->timespent_fk_user  = $user->id;

                                $id_message   = $task->id;
                                $name_message = $task->ref;

                                $task->addTimeSpent($user);
                                if (!headers_sent()) {
                                    setEventMessages($langs->trans('MessageTimeSpentCreate') . ' : ' . '<a href="' . DOL_URL_ROOT . '/projet/tasks/time.php?id=' . $id_message . '">' . $name_message . '</a>', []);
                                }
                            } else {
                                if (!headers_sent()) {
                                    setEventMessages($task->error, $task->errors, 'errors');
                                }
                                return -1;
                            }
                        }
                    } else {
                        if (!headers_sent()) {
                            setEventMessages($ticket->error, $ticket->errors, 'errors');
                        }
                        return -1;
                    }
                }
                // Since Dolibarr 23, the agenda links an event to a task with the element type project_task (task before)
                $isTaskEvent = in_array($object->elementtype ?? '', ['task', 'project_task'], true);
                if ($object->element == 'action' && !empty($object->array_options['options_timespent']) && $object->array_options['options_timespent'] == 1 && $object->fk_element > 0 && $isTaskEvent && !empty($object->datef)) {
                    require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';
                    require_once __DIR__ . '/../../lib/dolisirh_timespent.lib.php';
                    $task   = new Task($this->db);
                    $result = $task->fetch($object->fk_element);
                    if ($result > 0 && $task->id > 0) {
                        $contactsOfTask = $task->getListContactId();
                        if (in_array($user->id, $contactsOfTask)) {
                            $task->timespent_note     = $langs->transnoentities('TimeSpentAutoCreate', (string) $object->id) . '<br>' . $object->label . '<br>' . $object->note_private;
                            $task->timespent_duration = $object->datef - $object->datep;
                            $task->timespent_fk_user  = $user->id;

                            $idMessage   = $task->id;
                            $nameMessage = $task->ref;

                            if ($task->timespent_duration > 0) {
                                // The start of the event itself: as a text in the timezone of the user, it was read back as GMT
                                $result = dolisirh_add_time_spent($task, $user, (int) $object->datep, (int) $object->datep);
                            } else {
                                $result = -1;
                                $task->error = $langs->trans('ErrorTimeSpentDurationCantBeNegative');
                            }

                            if ($result > 0) {
                                if (!headers_sent()) {
                                    setEventMessages($langs->trans('MessageTimeSpentCreate') . ' : ' . '<a href="' . DOL_URL_ROOT . '/projet/tasks/time.php?id=' . $idMessage . '">' . $nameMessage . '</a>', []);
                                }
                            } else {
                                if (!headers_sent()) {
                                    setEventMessages($task->error, $task->errors, 'errors');
                                }
                                return -1;
                            }
                        } else {
                            if (!headers_sent()) {
                                setEventMessages($langs->trans('ErrorUserNotAssignedToTask'), $task->errors, 'errors');
                            }
                            return -1;
                        }
                    } else {
                        if (!headers_sent()) {
                            setEventMessages($task->error, $task->errors, 'errors');
                        }
                        return -1;
                    }
                } elseif ($object->element == 'action' && !empty($object->array_options['options_timespent']) && $object->array_options['options_timespent'] == 1 && !$isTaskEvent) {
                    if (!headers_sent()) {
                        setEventMessages('MissingTaskWithTimeSpentOption', $object->errors, 'errors');
                    }
                    return -1;
                } elseif ($object->element == 'action' && !empty($object->array_options['options_timespent']) && $object->array_options['options_timespent'] == 1 && empty($object->datef)) {
                    if (!headers_sent()) {
                        setEventMessages('MissingEndDateWithTimeSpentOption', $object->errors, 'errors');
                    }
                    return -1;
                }
                break;

            case 'BILL_CREATE':
                $categories = GETPOST('dolisirh_categories', 'array:int');
                $object->setCategoriesCommon($categories, 'facture', false);
                break;

            case 'BILLREC_CREATE':
                require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

                $categorie = new Categorie($this->db);
                $facture   = new Facture($this->db);

                $categories = GETPOST('categories', 'array:int');
                $object->setCategoriesCommon($categories, 'facturerec', false);

                $facture->fetch(GETPOSTINT('facid'));

                $categories = $categorie->containing($facture->id, 'facture');
                if (is_array($categories) && !empty($categories)) {
                    foreach ($categories as $categorie) {
                        $categorie->del_type($facture, 'facture');
                    }
                }
                break;

            case 'ECMFILES_CREATE' :
                if ($object->src_object_type == 'dolisirh_timesheet') {
                    dol_include_once('/saturne/class/saturnesignature.class.php');

                    $signatory = new SaturneSignature($this->db, 'dolisirh');

                    $signatories = $signatory->fetchSignatories($object->src_object_id, 'timesheet');
                    if (!empty($signatories) && $signatories > 0) {
                        foreach ($signatories as $signatory) {
                            $signatory->signature = $langs->transnoentities('FileGenerated');
                            $signatory->update($user, false);
                        }
                    }

                    $actioncomm->code       = 'AC_' . strtoupper($object->element) . '_GENERATE';
                    $actioncomm->label      = $langs->trans('ObjectGenerateTrigger', $langs->transnoentities(ucfirst($object->element)), $object->ref);
                    $actioncomm->fk_element = $object->src_object_id;
                    $actioncomm->create($user);
                }
                break;

            case 'TIMESHEET_CREATE' :
                if (!empty($object->fk_user_assign)) {
                    dol_include_once('/saturne/class/saturnesignature.class.php');

                    $signatory = new SaturneSignature($this->db, 'dolisirh', $object->element);
                    $userTmp   = new User($this->db);

                    $userTmp->fetch($object->fk_user_assign);
                    $signatory->setSignatory($object->id, $object->element, 'user', [$object->fk_user_assign], 'Signatory');

                    // The responsible is the supervisor of the user card: without one, only the employee would sign
                    if ((int) $userTmp->fk_user > 0) {
                        $signatory->setSignatory($object->id, $object->element, 'user', [(int) $userTmp->fk_user], 'Responsible');
                    } elseif (!headers_sent()) {
                        $langs->load('dolisirh@dolisirh');
                        setEventMessages($langs->trans('TimeSheetNoResponsible', $userTmp->getFullName($langs)), [], 'warnings');
                    }
                }

                if (getDolGlobalInt('DOLISIRH_PRODUCT_SERVICE_SET')) {
                    require_once DOL_DOCUMENT_ROOT . '/product/class/product.class.php';

                    $product       = new Product($this->db);
                    $timeSheetLine = new TimeSheetLine($this->db);

                    $i = 1;

                    $timesheetProductAndServices = get_timesheet_product_service();

                    foreach ($timesheetProductAndServices as $timesheetProductAndService) {
                        $confName = $timesheetProductAndService['code'];
                        $product->fetch($conf->global->$confName);
                        $timeSheetLine->date_creation  = $object->db->idate($now);
                        $timeSheetLine->qty            = 0;
                        $timeSheetLine->rang           = $i++;
                        $timeSheetLine->fk_timesheet   = $object->id;
                        $timeSheetLine->fk_parent_line = 0;
                        $timeSheetLine->fk_product     = $product->id;
                        $timeSheetLine->product_type   = $timesheetProductAndService['type'];
                        $timeSheetLine->create($user);
                    }
                }

                $actioncomm->code  = 'AC_' . strtoupper($object->element) . '_CREATE';
                $actioncomm->label = $langs->trans('ObjectCreateTrigger', $langs->transnoentities(ucfirst($object->element)), $object->ref);
                $actioncomm->create($user);
                break;

            case 'CERTIFICATE_CREATE' :
                if ($object->element_type == 'user') {
                    dol_include_once('/saturne/class/saturnesignature.class.php');

                    $signatory = new SaturneSignature($this->db, 'dolisirh', $object->element);

                    $signatory->setSignatory($object->id, $object->element, 'user', [$object->fk_element], 'Signatory');
                    if (getDolGlobalInt('DOLISIRH_CERTIFICATE_USER_RESPONSIBLE')) {
                        $signatory->setSignatory($object->id, $object->element, 'user', [$conf->global->DOLISIRH_CERTIFICATE_USER_RESPONSIBLE], 'Responsible');
                    }
                }

                $actioncomm->code  = 'AC_' . strtoupper($object->element) . '_CREATE';
                $actioncomm->label = $langs->trans('ObjectCreateTrigger', $langs->transnoentities(ucfirst($object->element)), $object->ref);
                $actioncomm->create($user);
                break;

            // MODIFY
            case 'TIMESHEET_MODIFY' :
            case 'CERTIFICATE_MODIFY' :
                $actioncomm->code  = 'AC_' . strtoupper($object->element) . '_MODIFY';
                $actioncomm->label = $langs->trans('ObjectModifyTrigger', $langs->transnoentities(ucfirst($object->element)), $object->ref);
                $actioncomm->create($user);
                break;

            // DELETE
            case 'TIMESHEET_DELETE' :
            case 'CERTIFICATE_DELETE' :
                $actioncomm->code  = 'AC_' . strtoupper($object->element) . '_DELETE';
                $actioncomm->label = $langs->trans('ObjectDeleteTrigger', $langs->transnoentities(ucfirst($object->element)), $object->ref);
                $actioncomm->create($user);
                break;

            // VALIDATE
            case 'TIMESHEET_VALIDATE' :
            case 'CERTIFICATE_VALIDATE' :
                // A validation trigger runs before the object takes its final ref, kept meanwhile in newref, as in Dolibarr core:
                // the event is labelled with it, not with the (PROVn) one
                $actioncomm->code  = 'AC_' . strtoupper($object->element) . '_VALIDATE';
                $actioncomm->label = $langs->trans('ObjectValidateTrigger', $langs->transnoentities(ucfirst($object->element)), !empty($object->newref) ? $object->newref : $object->ref);
                $actioncomm->create($user);
                break;

            // UNVALIDATE
            case 'TIMESHEET_UNVALIDATE' :
            case 'CERTIFICATE_UNVALIDATE' :
                $actioncomm->code  = 'AC_' . strtoupper($object->element) . '_UNVALIDATE';
                $actioncomm->label = $langs->trans('ObjectUnValidateTrigger', $langs->transnoentities(ucfirst($object->element)), $object->ref);
                $actioncomm->create($user);
                break;

            // LOCK
            case 'TIMESHEET_LOCK' :
            case 'CERTIFICATE_LOCK' :
                $actioncomm->code  = 'AC_' . strtoupper($object->element) . '_LOCK';
                $actioncomm->label = $langs->trans('ObjectLockedTrigger', $langs->transnoentities(ucfirst($object->element)), $object->ref);
                $actioncomm->create($user);
                break;

            // ARCHIVE
            case 'TIMESHEET_ARCHIVE' :
            case 'CERTIFICATE_ARCHIVE' :
                $actioncomm->code  = 'AC_' . strtoupper($object->element) . '_ARCHIVE';
                $actioncomm->label = $langs->trans('ObjectArchivedTrigger', $langs->transnoentities(ucfirst($object->element)), $object->ref);
                $actioncomm->create($user);
                break;

            // EXPIRE
            case 'CERTIFICATE_EXPIRE' :
                $actioncomm->code  = 'AC_' . strtoupper($object->element) . '_EXPIRE';
                $actioncomm->label = $langs->trans('ObjectExpiredTrigger', $langs->transnoentities(ucfirst($object->element)), $object->ref);
                $actioncomm->create($user);
                break;

            // SENTBYMAIL
            case 'TIMESHEET_SENTBYMAIL' :
            case 'CERTIFICATE_SENTBYMAIL' :
                $actioncomm->code  = 'AC_' . strtoupper($object->element) . '_SENTBYMAIL';
                $actioncomm->label = $langs->trans('ObjectSentByMailTrigger', $langs->transnoentities(ucfirst($object->element)), $object->ref);
                $actioncomm->create($user);
                break;

            // The last signature of a timesheet, or the last signatory set absent, locks it when it can be: the lock
            // generates its document. The signatory is saved before the event, signature included
            case 'SATURNE_SIGNATURE_SIGN' :
            case 'SATURNE_SIGNATURE_SIGN_PUBLIC' :
            case 'SATURNE_SIGNATURE_ATTENDANCE_ABSENT' :
                // Signatories made before Saturne kept the module name have none
                if ($object instanceof SaturneSignature && $object->object_type == 'timesheet' && in_array((string) $object->module_name, ['', 'dolisirh'], true) && $object->fk_object > 0) {
                    require_once __DIR__ . '/../../class/timesheet.class.php';

                    $timeSheet = new TimeSheet($this->db);
                    if ($timeSheet->fetch((int) $object->fk_object) > 0 && $timeSheet->isLockable() && $timeSheet->lock($user) < 0) {
                        // The signature stays recorded: the timesheet can still be locked from its card
                        dol_syslog('Timesheet ' . $timeSheet->ref . ' not locked after its last signature: ' . $timeSheet->error, LOG_WARNING);
                    }
                }
                break;
        }
        return 0;
    }
}
