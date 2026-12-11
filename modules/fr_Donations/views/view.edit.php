<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/views/view.edit.php';

/** Injects the pledge defaults script inline so it does not depend on a static JS file being served. */
class fr_DonationsViewEdit extends ViewEdit
{
    public function display()
    {
        parent::display();
        echo '<script>' . <<<'JS'
// When a pledge is chosen on the donation edit view, default amount, gift type, donor and fund from it.
(function () {
    var lastPledge = '';

    function field(name) {
        for (var i = 0; i < document.forms.length; i++) {
            var el = document.forms[i].elements['pledge_id'] ? document.forms[i].elements[name] : null;
            if (el) {
                return el;
            }
        }
        return null;
    }

    function setValue(name, value, onlyIfEmpty) {
        var el = field(name);
        if (!el || value === undefined || value === '') {
            return;
        }
        if (onlyIfEmpty && el.value) {
            return;
        }
        el.value = value;
    }

    function apply(data) {
        if (!data || !data.id) {
            return;
        }
        setValue('amount', data.installment_amount);
        setValue('gift_type', 'Pledge Payment');
        setValue('contact_id', data.contact_id, true);
        setValue('contact_name', data.contact_name, true);
        setValue('account_id', data.account_id, true);
        setValue('account_name', data.account_name, true);
        setValue('fund_id', data.fund_id, true);
        setValue('fund_name', data.fund_name, true);
    }

    function check() {
        var el = field('pledge_id');
        if (!el || el.value === lastPledge) {
            return;
        }
        lastPledge = el.value;
        if (!lastPledge) {
            return;
        }
        var xhr = new XMLHttpRequest();
        xhr.open('GET', 'index.php?entryPoint=frPledgeLookup&id=' + encodeURIComponent(lastPledge));
        xhr.onload = function () {
            try {
                apply(JSON.parse(xhr.responseText));
            } catch (e) {}
        };
        xhr.send();
    }

    // The pledge popup/autocomplete sets the hidden id without firing events, so poll for it.
    // The first poll only records the existing value, so editing a saved donation doesn't overwrite it.
    var started = false;
    setInterval(function () {
        if (!started) {
            var el = field('pledge_id');
            if (!el) {
                return;
            }
            lastPledge = el.value;
            started = true;
            return;
        }
        check();
    }, 400);
})();

JS
        . '</script>';
    }
}
