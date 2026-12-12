<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/views/view.edit.php';

class fr_MembershipsViewEdit extends ViewEdit
{
    public function display()
    {
        global $mod_strings;

        parent::display();
        echo '<script>var membershipDuesLookupError = '
            . json_encode($mod_strings['LBL_DUES_LOOKUP_ERROR'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
            . ';' . <<<'JS'
(function () {
    var lastLevel = null;
    var requestNumber = 0;
    var errorNode = null;

    function form() {
        for (var i = 0; i < document.forms.length; i++) {
            if (document.forms[i].elements['level_id'] && document.forms[i].elements['amount']) {
                return document.forms[i];
            }
        }
        return null;
    }

    function showError(amount, message) {
        if (!errorNode) {
            errorNode = document.createElement('span');
            errorNode.setAttribute('role', 'alert');
            errorNode.className = 'error';
            amount.parentNode.appendChild(errorNode);
        }
        errorNode.textContent = message;
    }

    function check() {
        var editForm = form();
        if (!editForm) {
            return;
        }
        var level = editForm.elements['level_id'].value;
        var amount = editForm.elements['amount'];
        if (lastLevel === null) {
            lastLevel = level;
            return;
        }
        if (level === lastLevel) {
            return;
        }
        lastLevel = level;
        var currentRequest = ++requestNumber;
        if (errorNode) {
            errorNode.textContent = '';
        }
        if (!level) {
            return;
        }

        var previousAmount = amount.value;
        var xhr = new XMLHttpRequest();
        xhr.open('GET', 'index.php?entryPoint=frMembershipLevelLookup&id=' + encodeURIComponent(level));
        xhr.timeout = 15000;
        xhr.onload = function () {
            if (currentRequest !== requestNumber || editForm.elements['level_id'].value !== level) {
                return;
            }
            var data;
            try {
                data = JSON.parse(xhr.responseText);
            } catch (e) {
                showError(amount, membershipDuesLookupError);
                return;
            }
            if (xhr.status !== 200 || !data || data.id !== level || data.dues_amount === undefined || data.dues_amount === null || data.dues_amount === '') {
                showError(amount, membershipDuesLookupError);
                return;
            }
            if (amount.value === previousAmount) {
                amount.value = data.dues_amount;
            }
        };
        xhr.onerror = xhr.ontimeout = function () {
            if (currentRequest === requestNumber && editForm.elements['level_id'].value === level) {
                showError(amount, membershipDuesLookupError);
            }
        };
        xhr.send();
    }

    // Relate popups and autocomplete can change the hidden ID without dispatching an event.
    check();
    setInterval(check, 400);
})();
JS
            . '</script>';
    }
}
