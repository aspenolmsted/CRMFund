<?php

define('sugarEntry', true);

$beanList = array();

require __DIR__ . '/../manifest.php';
require __DIR__ . '/../modules/fr_Donations/CRMFundReportInstaller.php';

class BeanFactory
{
    public static $available = false;
    public static $reports = array();
    public static $reportRoot = '';

    public static function newBean(string $module)
    {
        return self::$available ? new CRMBI() : false;
    }
}

class CRMBI
{
    public $id;
    public $lgx_filename;
    public $name;
    public $description;
    public $connection_id;
    public $assigned_user_id;

    public function retrieve_by_string_fields(array $fields): void
    {
        $report = BeanFactory::$reports[$fields['lgx_filename']] ?? null;
        if ($report) {
            $this->id = $report->id;
            $this->lgx_filename = $report->lgx_filename;
        }
    }

    public function save(): void
    {
        $this->id = bin2hex(random_bytes(8));
        BeanFactory::$reports[$this->lgx_filename] = $this;
    }

    public function getReportPath(): string
    {
        return BeanFactory::$reportRoot . DIRECTORY_SEPARATOR . $this->lgx_filename;
    }

    public function mark_deleted(string $id): void
    {
        unset(BeanFactory::$reports[$this->lgx_filename]);
    }
}

function checkCrmFundReports($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

checkCrmFundReports(
    !CRMFundReportInstaller::isCrmBiInstalled(),
    'CRMBI must not be reported as installed in a clean module map'
);
$missingResult = CRMFundReportInstaller::install();
checkCrmFundReports(
    $missingResult['installed'] === 0,
    'Reports must not be installed when CRMBI is unavailable'
);

$beanList['CRMBI'] = 'CRMBI';
checkCrmFundReports(
    CRMFundReportInstaller::isCrmBiInstalled(),
    'An installed CRMBI module must be detected'
);
checkCrmFundReports(
    strpos(CRMFundReportInstaller::install()['message'], 'could not be loaded') !== false,
    'A detected but unavailable CRMBI bean must be reported'
);

$originalCwd = getcwd();
chdir(dirname(__DIR__));
$reportFiles = CRMFundReportInstaller::reportFiles();
checkCrmFundReports(count($reportFiles) === 3, 'Expected three packaged CRMFund LGX reports');

$reportIds = array();
foreach ($reportFiles as $reportFile) {
    $document = new DOMDocument();
    checkCrmFundReports(
        $document->load($reportFile, LIBXML_NONET),
        basename($reportFile) . ' must be valid XML'
    );
    checkCrmFundReports(
        $document->documentElement->tagName === 'Report',
        basename($reportFile) . ' must have a Logi Report root'
    );
    $reportIds[] = $document->documentElement->getAttribute('ID');
    checkCrmFundReports(
        strpos($document->saveXML(), 'ConnectionID="SuiteCRM"') !== false,
        basename($reportFile) . ' must use the SuiteCRM CRMBI connection'
    );
    checkCrmFundReports(
        $document->documentElement->getAttribute('SavedBy') === 'CRMFund',
        basename($reportFile) . ' must be marked as a CRMFund-managed report'
    );

    $xpath = new DOMXPath($document);
    foreach ($xpath->query('//DataLayer[@Type="SQL"]') as $dataLayer) {
        $sql = $dataLayer->getAttribute('Source');
        preg_match_all('/:([A-Za-z_][A-Za-z0-9_]*)/', $sql, $placeholderMatches);
        $counts = array_count_values($placeholderMatches[1] ?? array());
        foreach ($counts as $placeholder => $count) {
            checkCrmFundReports(
                $count === 1,
                basename($reportFile) . ' reuses placeholder :' . $placeholder
                    . '; native PDO prepared statements require single-use placeholders'
            );
        }
    }
}

checkCrmFundReports(
    in_array('CRMFundDonationActivity', $reportIds, true)
        && in_array('CRMFundFundPerformance', $reportIds, true)
        && in_array('CRMFundPledgePipeline', $reportIds, true),
    'Donation activity, fund performance, and pledge pipeline reports must be packaged'
);

checkCrmFundReports(
    in_array('<basepath>/modules/fr_Donations', array_column($installdefs['copy'], 'from'), true),
    'The module package must include the CRMBI LGX reports'
);
checkCrmFundReports(
    file_exists(__DIR__ . '/../scripts/post_install.php')
        && strpos(file_get_contents(__DIR__ . '/../scripts/post_install.php'), 'CRMFundReportInstaller::install()') !== false,
    'The optional report installer must run from post-install'
);

$tempRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'crmfund-reports-' . bin2hex(random_bytes(5));
mkdir($tempRoot, 0775, true);
BeanFactory::$available = true;
BeanFactory::$reportRoot = $tempRoot . DIRECTORY_SEPARATOR . 'reports';
try {
    $installResult = CRMFundReportInstaller::install();
    checkCrmFundReports($installResult['installed'] === 3, 'The installer must copy all packaged reports');
    foreach ($reportFiles as $reportFile) {
        checkCrmFundReports(
            is_file(BeanFactory::$reportRoot . DIRECTORY_SEPARATOR . basename($reportFile)),
            basename($reportFile) . ' must be copied into CRMBI storage'
        );
    }
    checkCrmFundReports(
        CRMFundReportInstaller::install()['installed'] === 0,
        'Re-running the installer must not duplicate or overwrite unchanged reports'
    );
} finally {
    foreach ($reportFiles as $reportFile) {
        $installedPath = BeanFactory::$reportRoot . DIRECTORY_SEPARATOR . basename($reportFile);
        if (is_file($installedPath)) {
            unlink($installedPath);
        }
    }
    if (is_dir(BeanFactory::$reportRoot)) {
        rmdir(BeanFactory::$reportRoot);
    }
    if (is_dir($tempRoot)) {
        rmdir($tempRoot);
    }
    chdir($originalCwd);
}

echo "CRMBI LGX report installer tests passed\n";
