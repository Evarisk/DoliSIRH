<?php
/* Copyright (C) 2026 EVARISK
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
 * \file    lib/dolisirh_pwa_nav.lib.php
 * \ingroup dolisirh
 * \brief   Bottom navigation of the DoliSIRH PWA: the buttons a user may use
 */

require_once __DIR__ . '/dolisirh_pwa_expensereport.lib.php';

/**
 * Whether the user may open the clocking page of the PWA (Pointer, Semaine, Mensuel).
 *
 * @param  User $user User
 * @return bool
 */
function dolisirh_pwa_time_allowed(User $user): bool
{
	return $user->hasRight('dolisirh', 'lire') || $user->hasRight('projet', 'lire');
}

/**
 * Buttons of the bottom bar, in display order, those the user may open only.
 *
 * The three clocking tabs are on one page: there, the script switches the tab in place instead of following the link.
 * The last button leaves the app for the Dolibarr page matching the current one.
 *
 * @param  User      $user    User
 * @param  Translate $langs   Translations
 * @param  string    $pwaPage Current page: 'timespent' or 'expensereport'
 * @return array<string,array{url:string,icon:string,label:string,mode:string,active:bool}> Buttons per slug
 */
function dolisirh_pwa_nav_items(User $user, Translate $langs, string $pwaPage): array
{
	$items = [];

	if (dolisirh_pwa_time_allowed($user)) {
		$timeUrl = dol_buildpath('/dolisirh/view/frontend/pwa_timespent.php', 1);
		// On the clocking page the tab kept by the browser is only known by the script, unless the link named one
		$askedMode = $pwaPage === 'timespent' ? GETPOST('mode', 'aZ09') : '';
		$modes     = [
			'project' => ['icon' => 'fas fa-stopwatch', 'label' => $langs->trans('PwaClockTab')],
			'week'    => ['icon' => 'far fa-clock', 'label' => $langs->trans('Week')],
			'monthly' => ['icon' => 'far fa-calendar-alt', 'label' => $langs->trans('Monthly')],
		];
		foreach ($modes as $mode => $modeItem) {
			$items[$mode] = $modeItem + ['url' => $timeUrl . '?mode=' . $mode, 'mode' => $mode, 'active' => $askedMode === $mode];
		}
	}

	if (dolisirh_pwa_expense_allowed($user)) {
		$items['expensereport'] = [
			'url'    => dol_buildpath('/dolisirh/view/frontend/pwa_expensereport.php', 1),
			'icon'   => 'fas fa-receipt',
			'label'  => $langs->trans('PwaNavExpense'),
			'mode'   => '',
			'active' => $pwaPage === 'expensereport',
		];
	}

	$items['dolibarr'] = [
		'url'    => $pwaPage === 'expensereport' ? DOL_URL_ROOT . '/expensereport/list.php' : dol_buildpath('/dolisirh/view/timesheet/timesheet_page.php', 1),
		'icon'   => 'fas fa-sign-out-alt',
		'label'  => 'Dolibarr',
		'mode'   => '',
		'active' => false,
	];

	return $items;
}
