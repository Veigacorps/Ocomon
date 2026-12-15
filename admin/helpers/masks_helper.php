<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";

?>
<div class="modal-content">
    <div class="modal-header bg-light">
        <h5 class="modal-title"><i class="fas fa-info-circle text-secondary"></i>&nbsp;<?= trans('MASKS_HELP_TITLE'); ?></h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
            <span aria-hidden="true">&times;</span>
        </button>
    </div>
    <div class="modal-body">
        <p><?= trans('MASKS_HELP_TEXT_1'); ?>.</p>
        <p><?= trans('MASKS_HELP_TEXT_2'); ?>:</p>
        <ul>
            <li><?= trans('MASKS_HELP_TEXT_3'); ?>;</li>
            <li><?= trans('MASKS_HELP_TEXT_4'); ?>;</li>
            <li><?= trans('MASKS_HELP_TEXT_5'); ?>;</li>
        </ul>
        <p><?= trans('MASKS_HELP_TEXT_6'); ?>.</p>
        <p><?= trans('MASKS_HELP_TEXT_7'); ?>:</p>
        <p><code>(99) 9999-9999[9]</code></p>
        <p><code>999[-AAA]</code></p>
        <p><code>aa-9{4}</code></p>
        <p><code>aa-9{1,4}</code></p>
        <p><?= trans('MASKS_HELP_TEXT_8'); ?>.</p>
        <p><?= trans('MASKS_HELP_TEXT_9'); ?>.</p>
        <p><code>\d{3}\.\d{3}\.\d{3}\-\d{2}</code> : <?= trans('MASK_CPF_REGEX'); ?></p>
        <p><code>\d{2}\.\d{3}\.\d{3}\/\d{4}\-\d{2}</code> : <?= trans('MASK_CNPJ_REGEX'); ?></p>
        <p><code>[A-Za-z0-9]{2}\.[A-Za-z0-9]{3}\.[A-Za-z0-9]{3}\/[A-Za-z0-9]{4}\-\d{2}</code> : <?= trans('MASK_CNPJ_NEW_REGEX'); ?></p>
        <p><code>([1-9]\d{0,2}(\.\d{3})*(\,\d{2}))|(\0(\,\d{2}))</code> : <?= trans('MASK_CURRENCY_REGEX'); ?></p>
        <p><code>((\d{1,3}(\.\d{3})*(\,\d{2}))|(\0(\,\d{2})))</code> : <?= trans('MASK_CURRENCY_REGEX_CENTS'); ?></p>
        <p><code>[a-z0-9.]+@[a-z0-9]+\.[a-z]+(\.[a-z]+)?</code> : <?= trans('MASK_MAIL_REGEX'); ?></p>
        <p><code>(25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\.(25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\.(25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\.(25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)</code> : <?= trans('MASK_IPV4_REGEX'); ?></p>
        <p><code>[a-fA-F0-9]{2}(:[a-fA-F0-9]{2}){5}</code> : <?= trans('MASK_MAC_REGEX'); ?></p>
        <p><code>[a-zA-Z]{3}[0-9][0-9a-zA-Z][0-9]{2}</code> : <?= trans('MASK_PLATE_REGEX'); ?></p>

    </div>
    <!-- Footer -->
    <div class="modal-footer bg-light">
        <button type="button" class="btn btn-secondary" data-dismiss="modal"><?= trans('BT_CLOSE'); ?></button>
    </div>
</div>