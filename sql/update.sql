-- Copyright (C) 2021-2023 EVARISK <technique@evarisk.com>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program.  If not, see https://www.gnu.org/licenses/.

-- 1.4.0
ALTER TABLE `llx_dolisirh_timesheet` DROP `last_main_doc`, DROP `model_pdf`, DROP `model_odt`;
ALTER TABLE `llx_element_workinghours` CHANGE `tms` `tms` TIMESTAMP on update CURRENT_TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP;
ALTER TABLE `llx_element_workinghours` ADD `fk_user_modif` INT NULL AFTER `fk_user_creat`;

RENAME TABLE `llx_categorie_invoice` TO `llx_categorie_facture`;
ALTER TABLE `llx_categorie_facture` CHANGE `fk_invoice` `fk_facture` INT NOT NULL;

RENAME TABLE `llx_categorie_invoicerec` TO `llx_categorie_facturerec`;
ALTER TABLE `llx_categorie_facturerec` CHANGE `fk_invoicerec` `fk_facturerec` INT NOT NULL;

ALTER TABLE `llx_dolisirh_timesheetdet` ADD `entity` INT NOT NULL DEFAULT '1' AFTER `rowid`;

-- #639 : horaires vides enregistrés en « BadFirstParameterForGETPOST » avant le correctif de GETPOST (b0f05b4, 23.0.0)
UPDATE `llx_element_workinghours` SET `schedule_monday` = '' WHERE `schedule_monday` = 'BadFirstParameterForGETPOST';
UPDATE `llx_element_workinghours` SET `schedule_tuesday` = '' WHERE `schedule_tuesday` = 'BadFirstParameterForGETPOST';
UPDATE `llx_element_workinghours` SET `schedule_wednesday` = '' WHERE `schedule_wednesday` = 'BadFirstParameterForGETPOST';
UPDATE `llx_element_workinghours` SET `schedule_thursday` = '' WHERE `schedule_thursday` = 'BadFirstParameterForGETPOST';
UPDATE `llx_element_workinghours` SET `schedule_friday` = '' WHERE `schedule_friday` = 'BadFirstParameterForGETPOST';
UPDATE `llx_element_workinghours` SET `schedule_saturday` = '' WHERE `schedule_saturday` = 'BadFirstParameterForGETPOST';
UPDATE `llx_element_workinghours` SET `schedule_sunday` = '' WHERE `schedule_sunday` = 'BadFirstParameterForGETPOST';
