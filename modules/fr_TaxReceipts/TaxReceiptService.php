<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

use SuiteCRM\PDF\Exceptions\PDFException;
use SuiteCRM\PDF\PDFWrapper;

/**
 * Annual consolidated tax receipts for a Contacts record.
 *
 * Generates a PDF from an AOS_PDF_Templates template of type "fr_TaxReceipts",
 * always archives it as a Document linked to the contact, and can also attach
 * it to an email draft addressed to the donor.
 */
class TaxReceiptService
{
    public const TEMPLATE_TYPE = 'fr_TaxReceipts';

    /** @var array currency_id => display symbol/code cache */
    private $currencyCache = array();

    /**
     * @return Contact|null
     */
    public function findContact($contactId)
    {
        if (empty($contactId)) {
            return null;
        }
        $contact = BeanFactory::newBean('Contacts');
        if (!$contact->retrieve($contactId) || !empty($contact->deleted)) {
            return null;
        }
        if (!$contact->ACLAccess('view')) {
            return null;
        }
        return $contact;
    }

    /**
     * Active PDF templates usable for tax receipts.
     *
     * @return array id => name
     */
    public function getTemplates()
    {
        $templates = array();
        $db = DBManagerFactory::getInstance();
        $type = $db->quote(self::TEMPLATE_TYPE);
        $res = $db->query("SELECT id, name FROM aos_pdf_templates WHERE deleted = 0 AND active = 1 AND type = '$type' ORDER BY name");
        while ($row = $db->fetchByAssoc($res)) {
            $templates[$row['id']] = $row['name'];
        }
        return $templates;
    }

    /**
     * Completed donations for the contact within a calendar year.
     *
     * @return array
     */
    public function getDonations($contactId, $year)
    {
        global $db;

        $cid = $db->quote($contactId);
        $start = $db->quote($year . '-01-01');
        $end = $db->quote($year . '-12-31');
        // An empty status counts as Completed, matching DonorRollupHook, and a
        // missing date_received falls back to the record's entry date.
        $sql = "SELECT d.id, d.name, d.amount, d.tax_deductible_amount, d.currency_id,
                       d.date_received, d.payment_method, d.gift_type, d.transaction_id,
                       COALESCE(NULLIF(d.date_received, ''), DATE(d.date_entered)) AS gift_date,
                       f.name AS fund_name
                FROM fr_donations d
                LEFT JOIN fr_funds f ON f.id = d.fund_id AND f.deleted = 0
                WHERE d.contact_id = '$cid'
                  AND COALESCE(NULLIF(d.status, ''), 'Completed') = 'Completed'
                  AND d.deleted = 0
                  AND COALESCE(NULLIF(d.date_received, ''), DATE(d.date_entered)) >= '$start'
                  AND COALESCE(NULLIF(d.date_received, ''), DATE(d.date_entered)) <= '$end'
                ORDER BY gift_date ASC, d.date_entered ASC";

        $rows = array();
        $res = $db->query($sql);
        while ($row = $db->fetchByAssoc($res)) {
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * Reasonable tax-year choices for the chooser: from the donor's first
     * completed gift (capped at 10 years back) through the current year.
     *
     * @return int[]
     */
    public function getYearOptions($contactId)
    {
        global $db;

        $currentYear = (int) date('Y');
        $cid = $db->quote($contactId);
        $first = (int) $db->getOne(
            "SELECT MIN(YEAR(COALESCE(NULLIF(date_received, ''), DATE(date_entered)))) FROM fr_donations
             WHERE contact_id = '$cid'
               AND COALESCE(NULLIF(status, ''), 'Completed') = 'Completed'
               AND deleted = 0"
        );
        $earliest = $first > 0 ? $first : $currentYear;
        $earliest = max($earliest, $currentYear - 10);

        $years = array();
        for ($y = $currentYear; $y >= $earliest; $y--) {
            $years[] = $y;
        }
        return $years;
    }

    /** Most recent year with at least one completed donation, or null. */
    public function getLatestGiftYear($contactId)
    {
        global $db;

        $cid = $db->quote($contactId);
        $year = $db->getOne(
            "SELECT MAX(YEAR(COALESCE(NULLIF(date_received, ''), DATE(date_entered)))) FROM fr_donations
             WHERE contact_id = '$cid'
               AND COALESCE(NULLIF(status, ''), 'Completed') = 'Completed'
               AND deleted = 0"
        );
        return $year ? (int) $year : null;
    }

    public function isValidYear($year)
    {
        return is_numeric($year) && (int) $year >= 1990 && (int) $year <= (int) date('Y');
    }

    public function findTemplate($templateId)
    {
        $template = BeanFactory::newBean('AOS_PDF_Templates');
        if (!$template->retrieve($templateId) || !empty($template->deleted)) {
            return null;
        }
        if ($template->type !== self::TEMPLATE_TYPE || empty($template->active)) {
            return null;
        }
        if (!$template->ACLAccess('view')) {
            return null;
        }
        return $template;
    }

    /**
     * Render the template body/header/footer to HTML with all tokens resolved.
     *
     * @return array{body:string,header:string,footer:string}
     */
    public function renderHtml($template, $contact, $year, array $rows)
    {
        require_once 'modules/AOS_PDF_Templates/templateParser.php';

        $tokens = $this->buildTokens($contact, $year, $rows);

        // Templates saved through the AOS editor can store entity-encoded
        // markup (&lt;p&gt;); decode so TCPDF receives real HTML tags.
        $body = $this->replaceTokens(
            html_entity_decode((string) $template->description, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $tokens
        );
        $header = $this->replaceTokens(
            html_entity_decode((string) $template->pdfheader, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $tokens
        );
        $footer = $this->replaceTokens(
            html_entity_decode((string) $template->pdffooter, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $tokens
        );

        // Resolve $contacts_* and related AOS-style variables from the contact bean.
        $objectArr = array('Contacts' => $contact->id);

        return array(
            'body' => templateParser::parse_template($body, $objectArr),
            'header' => templateParser::parse_template($header, $objectArr),
            'footer' => templateParser::parse_template($footer, $objectArr),
        );
    }

    /**
     * Generate the receipt PDF.
     *
     * @param string $destination TCPDF destination: 'F' (file), 'D' (download), 'I' (inline)
     * @param string $name        file name; for 'F' a path relative to the SuiteCRM root
     * @return string|null
     */
    public function generatePdf($template, $contact, $year, array $rows, $name, $destination = 'F')
    {
        $html = $this->renderHtml($template, $contact, $year, $rows);
        $printable = str_replace("\n", "<br />\n", $html['body']);

        try {
            $pdf = PDFWrapper::getPDFEngine();
            $pdf->configurePDF(array(
                'mode' => 'en',
                'page_size' => $template->page_size,
                'font' => 'DejaVuSansCondensed',
                'margin_left' => $template->margin_left,
                'margin_right' => $template->margin_right,
                'margin_top' => $template->margin_top,
                'margin_bottom' => $template->margin_bottom,
                'margin_header' => $template->margin_header,
                'margin_footer' => $template->margin_footer,
                'orientation' => $template->orientation,
            ));
            $pdf->writeHeader($html['header']);
            $pdf->writeFooter($html['footer']);
            $pdf->writeHTML($printable);

            return $pdf->outputPDF($name, $destination);
        } catch (PDFException $e) {
            $GLOBALS['log']->error('TaxReceiptService PDFException: ' . $e->getMessage());
            return null;
        } catch (\Throwable $e) {
            $GLOBALS['log']->error('TaxReceiptService PDF error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Suggested file/download name for a receipt.
     */
    public function receiptFileName($contact, $year)
    {
        $safe = preg_replace('/[^A-Za-z0-9 _\-]/', '', (string) $contact->name);
        $safe = trim(preg_replace('/\s+/', ' ', $safe));
        return 'Tax_Receipt_' . $year . ($safe !== '' ? '_' . str_replace(' ', '_', $safe) : '') . '.pdf';
    }

    /**
     * Store a generated PDF as a Document revision linked to the contact.
     *
     * @return Document|null the saved document bean
     */
    public function saveDocument($contact, $year, $fileName, $sourcePath)
    {
        require_once 'include/UploadFile.php';

        global $current_user, $timedate, $log;

        $docId = create_guid();
        $revId = create_guid();

        $destination = UploadFile::realpath('upload://' . $revId);
        if ($destination === false || !@copy($sourcePath, $destination)) {
            $log->error('TaxReceiptService: unable to store receipt file for contact ' . $contact->id);
            return null;
        }

        $revision = BeanFactory::newBean('DocumentRevisions');
        $revision->id = $revId;
        $revision->new_with_id = true;
        $revision->document_id = $docId;
        $revision->filename = $fileName;
        $revision->file_ext = 'pdf';
        $revision->file_mime_type = 'application/pdf';
        $revision->revision = '1';
        $revision->doc_type = 'Sugar';
        if (!$revision->save()) {
            $log->error('TaxReceiptService: unable to save receipt revision for contact ' . $contact->id);
            return null;
        }

        $document = BeanFactory::newBean('Documents');
        $document->id = $docId;
        $document->new_with_id = true;
        $document->document_name = 'Tax Receipt ' . $year . ' - ' . $contact->name;
        $document->filename = $fileName;
        $document->document_revision_id = $revId;
        $document->revision = '1';
        $document->active_date = $timedate->nowDbDate();
        $document->assigned_user_id = $current_user->id;
        if (!$document->save()) {
            $log->error('TaxReceiptService: unable to save receipt document for contact ' . $contact->id);
            return null;
        }

        $document->load_relationship('contacts');
        $document->contacts->add($contact->id);

        return $document;
    }

    /**
     * Create a draft email to the donor with the receipt PDF attached,
     * mirroring the AOS "Email PDF" flow.
     *
     * @return Emails|null
     */
    public function createEmailDraft($contact, $subject, $bodyHtml, $sourcePath, $fileName)
    {
        require_once 'include/UploadFile.php';

        global $current_user, $timedate, $log, $sugar_config;

        $email = BeanFactory::newBean('Emails');
        $email->id = create_guid();
        $email->new_with_id = true;
        $email->name = $subject;
        $email->description_html = $bodyHtml;
        $email->type = 'draft';
        $email->status = 'draft';
        $email->parent_type = 'Contacts';
        $email->parent_id = $contact->id;

        if (!empty($contact->email1)) {
            $email->to_addrs_emails = $contact->email1 . ';';
            $email->to_addrs = $contact->name . ' <' . $contact->email1 . '>';
            $email->to_addrs_names = $contact->name . ' <' . $contact->email1 . '>';
            $email->parent_name = $contact->name;
        }

        $email->mailbox_id = $current_user->getPreference('defaultIEAccount', 'Emails');
        $email->team_id = $current_user->default_team ?? '';
        $email->assigned_user_id = $current_user->id;
        $email->date_start = $timedate->nowDb();
        $email->save(false);

        if (empty($email->id)) {
            $log->error('TaxReceiptService: unable to create receipt email draft for contact ' . $contact->id);
            return null;
        }

        $note = BeanFactory::newBean('Notes');
        $note->modified_user_id = $current_user->id;
        $note->created_by = $current_user->id;
        $note->name = $fileName;
        $note->parent_type = 'Emails';
        $note->parent_id = $email->id;
        $note->file_mime_type = 'application/pdf';
        $note->filename = $fileName;
        $noteId = $note->save();

        if (!empty($noteId)) {
            $notePath = UploadFile::realpath('upload://' . $note->id);
            if ($notePath !== false) {
                @copy($sourcePath, $notePath);
            }
            $email->attachNote($note);
        } else {
            $log->error('TaxReceiptService: unable to attach receipt PDF to email draft ' . $email->id);
        }

        return $email;
    }

    /**
     * Build the {TOKEN} replacement map for a receipt.
     */
    private function buildTokens($contact, $year, array $rows)
    {
        $count = count($rows);

        return array(
            'TAX_YEAR' => (string) (int) $year,
            'DONATION_COUNT' => (string) $count,
            'TOTAL_AMOUNT' => $this->formatTotals($rows, 'amount'),
            'TOTAL_TAX_DEDUCTIBLE' => $this->formatTotals($rows, 'tax_deductible_amount'),
            'DONATIONS_TABLE' => $this->buildDonationsTable($rows),
            'DONOR_NAME' => htmlspecialchars((string) $contact->name, ENT_QUOTES, 'UTF-8'),
            'ORGANIZATION_NAME' => htmlspecialchars($this->getOrganizationName(), ENT_QUOTES, 'UTF-8'),
        );
    }

    private function replaceTokens($text, array $tokens)
    {
        $text = (string) $text;
        $text = preg_replace_callback(
            '/\{DATE\s+(.*?)\}/',
            function ($matches) {
                return date($matches[1]);
            },
            $text
        );
        foreach ($tokens as $key => $value) {
            $text = str_replace('{' . $key . '}', $value, $text);
        }
        return $text;
    }

    /**
     * Sum an amount field per currency and format each total.
     *
     * @return string e.g. "USD 1,234.00" or "USD 1,234.00 / EUR 50.00"
     */
    private function formatTotals(array $rows, $field)
    {
        $sums = array();
        foreach ($rows as $row) {
            $cid = (string) ($row['currency_id'] ?? '');
            $sums[$cid] = ($sums[$cid] ?? 0.0) + (float) ($row[$field] ?? 0);
        }
        $parts = array();
        foreach ($sums as $cid => $sum) {
            $parts[] = $this->formatMoney($sum, $cid);
        }
        return implode(' / ', $parts);
    }

    private function formatMoney($amount, $currencyId)
    {
        $label = $this->getCurrencyLabel($currencyId);
        $number = $this->formatNumber($amount);
        return $label !== '' ? $label . ' ' . $number : $number;
    }

    private function formatNumber($amount)
    {
        if (function_exists('currency_format_number')) {
            return currency_format_number((float) $amount, array('currency_symbol' => false));
        }
        return number_format((float) $amount, 2);
    }

    private function getCurrencyLabel($currencyId)
    {
        if (empty($currencyId)) {
            return '';
        }
        if (!array_key_exists($currencyId, $this->currencyCache)) {
            $currency = BeanFactory::newBean('Currencies');
            $label = '';
            if ($currency->retrieve($currencyId) && empty($currency->deleted)) {
                $label = trim((string) ($currency->symbol ?: $currency->iso4217));
            }
            $this->currencyCache[$currencyId] = $label;
        }
        return $this->currencyCache[$currencyId];
    }

    private function getOrganizationName()
    {
        static $name = null;
        if ($name === null) {
            $name = '';
            if (!empty($GLOBALS['sugar_config']['company_name'])) {
                $name = (string) $GLOBALS['sugar_config']['company_name'];
            } else {
                $admin = BeanFactory::newBean('Administration');
                $admin->retrieveSettings();
                if (!empty($admin->settings['company_name'])) {
                    $name = (string) $admin->settings['company_name'];
                }
            }
        }
        return $name;
    }

    private function buildDonationsTable(array $rows)
    {
        global $timedate;

        $html = '<table border="1" cellpadding="4" cellspacing="0" width="100%">'
            . '<tr>'
            . '<td><b>Date</b></td><td><b>Fund</b></td>'
            . '<td align="right"><b>Amount</b></td><td align="right"><b>Tax-Deductible</b></td>'
            . '<td><b>Payment Method</b></td><td><b>Transaction ID</b></td>'
            . '</tr>';

        if (!$rows) {
            $html .= '<tr><td colspan="6" align="center">No completed donations recorded for this period.</td></tr>';
        }

        foreach ($rows as $row) {
            $giftDate = $row['gift_date'] ?? $row['date_received'];
            $date = $timedate ? $timedate->to_display_date($giftDate) : $giftDate;
            $fund = htmlspecialchars((string) ($row['fund_name'] ?? ''), ENT_QUOTES, 'UTF-8');
            $method = htmlspecialchars(
                (string) translate('fr_payment_method_list', 'fr_Donations', $row['payment_method']),
                ENT_QUOTES,
                'UTF-8'
            );
            $txn = htmlspecialchars((string) ($row['transaction_id'] ?? ''), ENT_QUOTES, 'UTF-8');
            $cid = (string) ($row['currency_id'] ?? '');

            $html .= '<tr>'
                . '<td>' . htmlspecialchars((string) $date, ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . ($fund !== '' ? $fund : '-') . '</td>'
                . '<td align="right">' . htmlspecialchars($this->formatMoney($row['amount'], $cid), ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td align="right">' . htmlspecialchars($this->formatMoney($row['tax_deductible_amount'] ?? 0, $cid), ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . $method . '</td>'
                . '<td>' . ($txn !== '' ? $txn : '-') . '</td>'
                . '</tr>';
        }

        return $html . '</table>';
    }
}
