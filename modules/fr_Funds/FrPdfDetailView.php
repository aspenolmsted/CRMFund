<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/views/view.detail.php';

/**
 * Shared detail view for CRMFund modules that support PDF templates.
 * Renders a template chooser popup used by the "Print as PDF" and "Email PDF" buttons;
 * the actual PDF is produced by the core AOS_PDF_Templates generatePdf entry point.
 */
#[\AllowDynamicProperties]
class FrPdfDetailView extends ViewDetail
{
    public function display()
    {
        $this->displayPopupHtml();
        parent::display();
    }

    protected function getTemplates()
    {
        $templates = [];
        $db = $this->bean->db;
        $type = $db->quote($this->module);
        $res = $db->query("SELECT id, name FROM aos_pdf_templates WHERE deleted = 0 AND active = 1 AND type = '$type' ORDER BY name");
        while ($row = $db->fetchByAssoc($res)) {
            $templates[$row['id']] = $row['name'];
        }
        return $templates;
    }

    protected function displayPopupHtml()
    {
        global $app_strings, $mod_strings;

        $templates = $this->getTemplates();

        if (!$templates) {
            $msg = json_encode($mod_strings['LBL_NO_TEMPLATE'] ?? 'No PDF templates are available for this module.');
            echo '<script>function showPopup(task){alert(' . $msg . ');}</script>';
            return;
        }

        $module = htmlspecialchars($this->module, ENT_QUOTES);
        $uid = htmlspecialchars($this->bean->id, ENT_QUOTES);
        $title = htmlspecialchars($app_strings['LBL_SELECT_TEMPLATE'] ?? 'Select Template', ENT_QUOTES);
        $close = "document.getElementById('popupDivBack_ara').style.display='none';document.getElementById('popupDiv_ara').style.display='none';";

        echo '<div id="popupDiv_ara" style="display:none;position:fixed;top:39%;left:41%;opacity:1;z-index:9999;background:#FFFFFF;">'
            . '<form id="popupForm" action="index.php?entryPoint=generatePdf" method="post">'
            . '<table style="border:#000 solid 2px;padding:10px 40px;font-size:110%;">'
            . '<tr height="20"><td colspan="2"><b>' . $title . ':</b></td></tr>';
        foreach ($templates as $id => $name) {
            $id = htmlspecialchars($id, ENT_QUOTES);
            $js = $close . "var f=document.getElementById('popupForm');f.templateID.value='" . $id . "';f.submit();return false;";
            echo '<tr height="20"><td><b><a href="#" onclick="' . $js . '">' . htmlspecialchars($name) . '</a></b></td></tr>';
        }
        echo '</table>'
            . '<input type="hidden" name="templateID" value="">'
            . '<input type="hidden" name="task" value="pdf">'
            . '<input type="hidden" name="module" value="' . $module . '">'
            . '<input type="hidden" name="uid" value="' . $uid . '">'
            . '</form>'
            . '<div style="text-align:center;padding:6px;"><button onclick="' . $close . 'return false;">Cancel</button></div>'
            . '</div>'
            . '<div id="popupDivBack_ara" onclick="' . $close . '" style="top:0;left:0;position:fixed;height:100%;width:100%;background:#000;opacity:0.5;display:none;z-index:9998;"></div>';

        $only = count($templates) === 1 ? json_encode(array_key_first($templates)) : 'null';
        echo '<script>function showPopup(task){'
            . 'var f=document.getElementById("popupForm");f.task.value=task;var only=' . $only . ';'
            . 'if(only){f.templateID.value=only;f.submit();return;}'
            . 'document.getElementById("popupDivBack_ara").style.display="block";'
            . 'document.getElementById("popupDiv_ara").style.display="block";}</script>';
    }
}
