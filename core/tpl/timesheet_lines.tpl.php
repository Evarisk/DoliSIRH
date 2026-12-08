<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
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
 * \file    core/tpl/timesheet_lines.tpl.php
 * \ingroup dolisirh
 * \brief   Payroll items of the timesheet card: one row per line, the quantity is set with a stepper
 *          saved on the fly (action setlineqty of the card), the precision and the new lines by forms.
 */

/**
 * @var DoliDB      $db
 * @var Form        $form
 * @var HookManager $hookmanager
 * @var Translate   $langs
 * @var TimeSheet   $object          Timesheet, lines loaded
 * @var User        $user
 * @var string      $action
 * @var bool        $permissiontoadd
 */

$langs->load('products');

$isEditable    = $object->status == TimeSheet::STATUS_DRAFT && $permissiontoadd;
$cardUrl       = dol_buildpath('/dolisirh/view/timesheet/timesheet_card.php', 1) . '?id=' . $object->id;
$canSeeProduct = $user->hasRight('produit', 'lire') || $user->hasRight('service', 'lire');
$lines         = is_array($object->lines) ? $object->lines : [];
$nbLines       = count($lines);
$productTmp    = new Product($db);

/**
 * Quantity as typed in the stepper: no grouping, decimals only when there are some
 *
 * @param  float  $qty Quantity
 * @return string      Quantity to display
 */
$formatQty = function (float $qty) use ($langs): string {
    return str_replace('.', $langs->transnoentitiesnoconv('SeparatorDecimal'), (string) price2num($qty));
};

/**
 * Quantity stepper: minus, value, plus
 *
 * @param  float  $qty       Quantity
 * @param  string $inputName Name of the input, empty for the rows saved on the fly
 * @return string            HTML of the stepper
 */
$printStepper = function (float $qty, string $inputName = '') use ($langs, $formatQty): string {
    $out  = '<div class="ts-stepper' . ($qty <= 0 ? ' is-zero' : '') . '">';
    $out .= '<button type="button" class="ts-stepper__btn" data-step="-1" aria-label="' . dol_escape_htmltag($langs->trans('PayrollItemDecrease')) . '"' . ($qty <= 0 ? ' disabled' : '') . '><i class="fas fa-minus"></i></button>';
    $out .= '<input type="text" inputmode="decimal" autocomplete="off" class="ts-stepper__value form-field noborderfocus"' . ($inputName ? ' name="' . $inputName . '"' : '') . ' value="' . dol_escape_htmltag($formatQty($qty)) . '" aria-label="' . dol_escape_htmltag($langs->trans('PayrollItemQuantity')) . '">';
    $out .= '<button type="button" class="ts-stepper__btn" data-step="1" aria-label="' . dol_escape_htmltag($langs->trans('PayrollItemIncrease')) . '"><i class="fas fa-plus"></i></button>';
    $out .= '</div>';
    return $out;
};
?>

<div class="ts-lines<?php echo $isEditable ? ' ts-lines--editable' : ''; ?>" id="ts-lines" data-url="<?php echo dol_escape_htmltag($cardUrl); ?>" data-error="<?php echo dol_escape_htmltag($langs->transnoentities('ErrorQtyProductServiceTimeSheet')); ?>">
    <div class="ts-lines__head">
        <div class="ts-lines__title"><?php echo $langs->trans('TimeSheetPayrollItems'); ?> <span class="ts-lines__count">(<?php echo $nbLines; ?>)</span></div>
        <?php if ($isEditable && $nbLines > 0) : ?>
            <button type="button" class="ts-lines__btn ts-lines__btn--primary ts-lines__add-toggle"><i class="fas fa-plus"></i><?php echo $langs->trans('PayrollItemAdd'); ?></button>
        <?php endif; ?>
    </div>

    <?php if ($nbLines > 0) : ?>
        <div class="ts-lines__table" role="table" aria-label="<?php echo dol_escape_htmltag($langs->trans('TimeSheetPayrollItems')); ?>">
            <div class="ts-lines__row ts-lines__row--head" role="row">
                <div role="columnheader"><?php echo $langs->trans('PayrollItem'); ?></div>
                <div role="columnheader" class="ts-lines__qty"><?php echo $langs->trans('PayrollItemQuantity'); ?></div>
                <?php if ($isEditable) : ?>
                    <div role="columnheader" class="ts-lines__actions"><?php echo $langs->trans('PayrollItemActions'); ?></div>
                <?php endif; ?>
            </div>

            <?php foreach ($lines as $line) :
                $qty         = (float) $line->qty;
                $description = (string) $line->description;
                $label       = '';
                $ref         = '';
                $icon        = 'fa-align-left';
                $typeLabel   = $langs->trans('PayrollItemFreeLine');
                if ($line->fk_product > 0 && $productTmp->fetch($line->fk_product) > 0) {
                    $isService = $productTmp->type == Product::TYPE_SERVICE;
                    $label     = $productTmp->label;
                    $ref       = $productTmp->ref;
                    $icon      = $isService ? 'fa-concierge-bell' : 'fa-cube';
                    $typeLabel = $langs->trans($isService ? 'Service' : 'Product');
                }
                // A free line has no product: its description is its label
                $isFreeLine = $ref === '';
                if ($isFreeLine) {
                    $label = dol_string_nohtmltag($description);
                } ?>
                <div class="ts-lines__row" role="row" id="line_<?php echo $line->id; ?>" data-lineid="<?php echo $line->id; ?>" data-saved="<?php echo dol_escape_htmltag($formatQty($qty)); ?>">
                    <div class="ts-lines__item" role="cell">
                        <span class="ts-lines__icon" title="<?php echo dol_escape_htmltag($typeLabel); ?>"><i class="fas <?php echo $icon; ?>"></i></span>
                        <div class="ts-lines__text">
                            <?php if (!$isFreeLine && $canSeeProduct) : ?>
                                <a class="ts-lines__label" href="<?php echo DOL_URL_ROOT . '/product/card.php?id=' . ((int) $line->fk_product); ?>"><?php echo dol_escape_htmltag($label); ?></a>
                            <?php else : ?>
                                <span class="ts-lines__label"><?php echo dol_escape_htmltag($label); ?></span>
                            <?php endif; ?>
                            <span class="ts-lines__ref"><?php echo dol_escape_htmltag($isFreeLine ? $typeLabel : $ref); ?></span>
                            <?php if (!$isFreeLine && dol_strlen($description) > 0) : ?>
                                <span class="ts-lines__desc"><?php echo dolPrintHTML($description); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="ts-lines__qty" role="cell">
                        <?php if ($isEditable) : ?>
                            <?php echo $printStepper($qty); ?>
                            <span class="ts-lines__state" aria-live="polite" data-saved-text="<?php echo dol_escape_htmltag($langs->trans('PayrollItemSaved')); ?>"></span>
                        <?php else : ?>
                            <span class="ts-lines__qty-value<?php echo $qty <= 0 ? ' is-zero' : ''; ?>"><?php echo $formatQty($qty); ?></span>
                        <?php endif; ?>
                    </div>

                    <?php if ($isEditable) : ?>
                        <div class="ts-lines__actions" role="cell">
                            <button type="button" class="ts-lines__action ts-lines__edit-toggle" title="<?php echo dol_escape_htmltag($langs->trans('PayrollItemEditPrecision')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('PayrollItemEditPrecision')); ?>"><i class="fas fa-pen"></i></button>
                            <a class="ts-lines__action ts-lines__action--danger" href="<?php echo $cardUrl . '&action=ask_deleteline&lineid=' . $line->id . '&token=' . newToken(); ?>" title="<?php echo dol_escape_htmltag($langs->trans('Delete')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('Delete')); ?>"><i class="fas fa-trash-alt"></i></a>
                        </div>

                        <form class="ts-lines__edit" method="POST" action="<?php echo $cardUrl . '#line_' . $line->id; ?>" hidden>
                            <input type="hidden" name="token" value="<?php echo newToken(); ?>">
                            <input type="hidden" name="action" value="updateline">
                            <input type="hidden" name="lineid" value="<?php echo $line->id; ?>">
                            <input type="hidden" name="qty" value="<?php echo dol_escape_htmltag($formatQty($qty)); ?>">
                            <textarea name="product_desc" rows="2" placeholder="<?php echo dol_escape_htmltag($langs->trans($isFreeLine ? 'Label' : 'PayrollItemPrecision')); ?>"><?php echo dol_escape_htmltag(dol_string_nohtmltag($description, 0), 0, 1); ?></textarea>
                            <div class="ts-lines__form-buttons">
                                <button type="submit" class="ts-lines__btn ts-lines__btn--primary"><?php echo $langs->trans('Save'); ?></button>
                                <button type="button" class="ts-lines__btn ts-lines__btn--ghost ts-lines__edit-cancel"><?php echo $langs->trans('Cancel'); ?></button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php elseif (!$isEditable) : ?>
        <div class="ts-lines__empty"><?php echo $langs->trans('PayrollItemNone'); ?></div>
    <?php endif; ?>

    <?php if ($isEditable) :
        $parameters = [];
        $reshook    = $hookmanager->executeHooks('formAddObjectLine', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
        if ($reshook < 0) {
            setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
        }
        if (empty($reshook)) : ?>
            <form class="ts-lines__add" method="POST" action="<?php echo $cardUrl; ?>"<?php echo $nbLines > 0 ? ' hidden' : ''; ?>>
                <input type="hidden" name="token" value="<?php echo newToken(); ?>">
                <input type="hidden" name="action" value="addline">
                <input type="hidden" name="id" value="<?php echo $object->id; ?>">
                <div class="ts-lines__add-product">
                    <?php echo $form->select_produits(0, 'idprod', '', 0, 0, 1, 2, '', 0, [], 0, $langs->transnoentitiesnoconv('PayrollItemChooseProduct'), 0, 'widthcentpercentminusx', 1, '', null, 1); ?>
                </div>
                <input type="text" name="dp_desc" class="ts-lines__add-desc" placeholder="<?php echo dol_escape_htmltag($langs->trans('PayrollItemPrecisionOrLabel')); ?>">
                <?php echo $printStepper(1, 'qty'); ?>
                <div class="ts-lines__form-buttons">
                    <button type="submit" class="ts-lines__btn ts-lines__btn--primary"><?php echo $langs->trans('Add'); ?></button>
                    <?php if ($nbLines > 0) : ?>
                        <button type="button" class="ts-lines__btn ts-lines__btn--ghost ts-lines__add-cancel"><?php echo $langs->trans('Cancel'); ?></button>
                    <?php endif; ?>
                </div>
            </form>
        <?php endif;
    endif; ?>
</div>
