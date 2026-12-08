<?php
namespace App\Controllers;

use System\Core\Controller;
use App\Models\Budget;

class BudgetController extends Controller
{
    /** @var Budget */
    protected $budgetModel;

    /** @var float */
    protected $faizTutarState = 53200.0;

    /** @var float */
    protected $faizOranState = 28.0;

    /** @var int */
    protected $faizGunState = 0;

    public function __construct()
    {
        $this->budgetModel = $this->model('Budget');
        $this->loadInterestState();
    }

    protected function ensureSession()
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }
    }

    protected function loadInterestState()
    {
        $this->ensureSession();
        $this->faizTutarState = isset($_SESSION['budget_faiz_tutar'])
            ? (float)$_SESSION['budget_faiz_tutar']
            : 53200.0;
        $this->faizOranState = isset($_SESSION['budget_faiz_oran'])
            ? (float)$_SESSION['budget_faiz_oran']
            : 28.0;
        $this->faizGunState = isset($_SESSION['budget_faiz_gun'])
            ? (int)$_SESSION['budget_faiz_gun']
            : 0;
    }

    protected function saveInterestState($tutar, $oran = null, $gun = null)
    {
        $this->ensureSession();
        $this->faizTutarState = (float)$tutar;
        $_SESSION['budget_faiz_tutar'] = $this->faizTutarState;

        if ($oran !== null) {
            $this->faizOranState = (float)$oran;
            $_SESSION['budget_faiz_oran'] = $this->faizOranState;
        }
        if ($gun !== null) {
            $this->faizGunState = (int)$gun;
            $_SESSION['budget_faiz_gun'] = $this->faizGunState;
        }
    }

    protected function isAjaxRequest()
    {
        $xrw = isset($_SERVER['HTTP_X_REQUESTED_WITH']) ? strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) : '';
        $accept = isset($_SERVER['HTTP_ACCEPT']) ? strtolower((string)$_SERVER['HTTP_ACCEPT']) : '';
        return ($xrw === 'xmlhttprequest') || (strpos($accept, 'application/json') !== false) || isset($_POST['ajax']);
    }

    protected function finishAction($period, $targetPeriod = null, $year = null)
    {
        $cleanPeriod = $this->sanitizePeriod($period);
        $finalPeriod = $targetPeriod !== null ? $this->sanitizePeriod($targetPeriod) : $cleanPeriod;

        if ($this->isAjaxRequest()) {
            $flash = $this->pullFlash();
            $this->json([
                'ok'         => true,
                'period'     => $finalPeriod,
                'flash'      => $flash,
                'message'    => isset($flash['text']) ? (string)$flash['text'] : '',
                'level'      => isset($flash['type']) ? (string)$flash['type'] : 'info',
                'logs_html'  => $this->renderLogsHtml($finalPeriod),
                'faiz_tutar' => $this->faizTutarState,
                'faiz_oran'  => $this->faizOranState,
                'faiz_gun'   => $this->faizGunState,
            ]);
            return;
        }

        $this->redirectToPeriod($finalPeriod, $year);
    }

    protected function redirect($url)
    {
        $target = trim((string)$url);
        if ($target === '') {
            $target = $this->resolveBaseUrl();
        }
        if (!headers_sent()) {
            header('Location: ' . $target, true, 302);
        }
        exit;
    }

    protected function resolveBaseUrl()
    {
        if (defined('BASE_URL') && BASE_URL !== '') {
            $base = rtrim((string)BASE_URL, '/');
            if (preg_match('#/app/budget$#i', $base)) {
                return $base;
            }
            if (preg_match('#/budget$#i', $base)) {
                return $base . '/app/budget';
            }
            return $base . '/app/budget';
        }

        $reqPath = isset($_SERVER['REQUEST_URI']) ? (string)parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH) : '';
        $cleanPath = rtrim($reqPath, '/');
        if (preg_match('#^(.*?/app/budget)(?:/.*)?$#i', $cleanPath, $m)) {
            return $m[1];
        }
        if (preg_match('#^(.*?/budget)(?:/.*)?$#i', $cleanPath, $m)) {
            return $m[1] . '/app/budget';
        }

        return '/budget/app/budget';
    }

    protected function sanitizePeriod($raw)
    {
        $p = trim((string)$raw);
        if (preg_match('/^\d{4}-\d{2}$/', $p)) {
            return $p;
        }
        return date('Y-m');
    }

    protected function sanitizeYear($raw, $fallbackPeriod)
    {
        $yStr = trim((string)$raw);
        if (preg_match('/^\d{4}$/', $yStr)) {
            return (int)$yStr;
        }
        return (int)substr($fallbackPeriod, 0, 4);
    }

    protected function setFlash($type, $text)
    {
        $this->ensureSession();
        $_SESSION['budget_flash'] = [
            'type' => (string)$type,
            'text' => (string)$text,
        ];
    }

    protected function pullFlash()
    {
        $this->ensureSession();
        if (!empty($_SESSION['budget_flash']) && is_array($_SESSION['budget_flash'])) {
            $flash = $_SESSION['budget_flash'];
            unset($_SESSION['budget_flash']);
            return $flash;
        }
        return null;
    }

    protected function redirectToPeriod($period, $year = null)
    {
        $period = $this->sanitizePeriod($period);
        $baseUrl = $this->resolveBaseUrl();
        $query = '?period=' . urlencode($period);
        if ($year !== null && preg_match('/^\d{4}$/', (string)$year)) {
            $query .= '&year=' . urlencode((string)(int)$year);
        }
        $this->redirect($baseUrl . $query);
    }

    protected function renderLogsHtml($period)
    {
        $period = $this->sanitizePeriod($period);
        $aktif_donem = $period;
        $operationLogs = method_exists($this->budgetModel, 'getOperationLogs')
            ? $this->budgetModel->getOperationLogs($period)
            : [];
        $filteredOperationLogs = $operationLogs;

        ob_start();
        $budgetPartial  = __DIR__ . '/../Views/budget/partials/operation_logs_table.php';
        $expensePartial = __DIR__ . '/../Views/expense/partials/operation_logs_table.php';
        if (file_exists($budgetPartial)) {
            require $budgetPartial;
        } elseif (file_exists($expensePartial)) {
            require $expensePartial;
        }
        return (string)ob_get_clean();
    }

    public function index()
    {
        $aktifDonem = isset($_GET['period']) ? $this->sanitizePeriod($_GET['period']) : date('Y-m');
        $aktifYil   = isset($_GET['year'])
            ? $this->sanitizeYear($_GET['year'], $aktifDonem)
            : (int)substr($aktifDonem, 0, 4);

        $flows = method_exists($this->budgetModel, 'getFlowsByPeriod')
            ? $this->budgetModel->getFlowsByPeriod($aktifDonem)
            : [];
        $fixedIncome     = [];
        $variableIncome  = [];
        $fixedExpense    = [];
        $variableExpense = [];
        $damacana        = null;

        foreach ($flows as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (($row['sys_key'] ?? '') === 'damacana_su') {
                $damacana = $row;
                continue;
            }
            $dir     = (string)($row['direction'] ?? 'expense');
            $isFixed = ((int)($row['is_fixed'] ?? 1) === 1);
            if ($dir === 'income') {
                if ($isFixed) {
                    $fixedIncome[] = $row;
                } else {
                    $variableIncome[] = $row;
                }
            } else {
                if ($isFixed) {
                    $fixedExpense[] = $row;
                } else {
                    $variableExpense[] = $row;
                }
            }
        }

        $matrixData = method_exists($this->budgetModel, 'buildAnnualMatrix')
            ? $this->budgetModel->buildAnnualMatrix($aktifYil, $aktifDonem)
            : ['rows' => [], 'totals' => []];
        $cumTotals = method_exists($this->budgetModel, 'getCumulativeTotals')
            ? $this->budgetModel->getCumulativeTotals()
            : ['kumulatif_net_tasarruf' => 0.0, 'kumulatif_net_yatirim' => 0.0];
        $months = method_exists($this->budgetModel, 'getMonthNames')
            ? $this->budgetModel->getMonthNames()
            : [
                1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan',
                5 => 'Mayıs', 6 => 'Haziran', 7 => 'Temmuz', 8 => 'Ağustos',
                9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık',
            ];
        $years = method_exists($this->budgetModel, 'getAvailableYears')
            ? $this->budgetModel->getAvailableYears()
            : [$aktifYil];
        $poolAccounts = method_exists($this->budgetModel, 'getPoolAccounts')
            ? $this->budgetModel->getPoolAccounts()
            : [];
        $allAccounts = method_exists($this->budgetModel, 'getAllAccounts')
            ? $this->budgetModel->getAllAccounts()
            : $poolAccounts;
        $operationLogs = method_exists($this->budgetModel, 'getOperationLogs')
            ? $this->budgetModel->getOperationLogs($aktifDonem)
            : [];

        $this->view('budget/index', [
            'pageTitle'              => 'Bütçe Yönetimi',
            'budgetBaseUrl'          => $this->resolveBaseUrl(),
            'aktif_donem'            => $aktifDonem,
            'aktif_yil'              => $aktifYil,
            'selectbox_years'        => $years,
            'ay_isimleri'            => $months,
            'poolAccounts'           => $poolAccounts,
            'allAccounts'            => $allAccounts,
            'fixedIncome'            => $fixedIncome,
            'variableIncome'         => $variableIncome,
            'fixedExpense'           => $fixedExpense,
            'variableExpense'        => $variableExpense,
            'damacana'               => $damacana,
            'operationLogs'          => $operationLogs,
            'kumulatif_net_tasarruf' => (float)($cumTotals['kumulatif_net_tasarruf'] ?? 0),
            'kumulatif_net_yatirim'  => (float)($cumTotals['kumulatif_net_yatirim'] ?? 0),
            'yillik_matris'          => $matrixData['rows'] ?? [],
            'yillik_toplam'          => $matrixData['totals'] ?? [],
            'tepe_toplamlar'         => $matrixData['totals'] ?? [],
            'faiz_tutar'             => $this->faizTutarState,
            'faiz_oran'              => $this->faizOranState,
            'faiz_gun'               => $this->faizGunState,
            'flash'                  => $this->pullFlash(),
        ]);
    }

    public function ajaxUpdateAmount()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'message' => 'Geçersiz istek yöntemi.'], 405);
            return;
        }
        $id     = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $period = $this->sanitizePeriod(isset($_POST['period']) ? $_POST['period'] : date('Y-m'));
        $amount = isset($_POST['amount']) ? (float)$_POST['amount'] : 0.0;

        if ($id <= 0) {
            $this->json(['ok' => false, 'message' => 'Geçersiz kalem ID.'], 422);
            return;
        }

        $ok = method_exists($this->budgetModel, 'updateAmount')
            ? (bool)$this->budgetModel->updateAmount($id, $period, $amount)
            : false;

        $this->json([
            'ok'      => $ok,
            'message' => $ok ? 'Kaydedildi' : 'Güncellenemedi',
        ]);
    }

    public function ajaxSaveInterestSettings()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'message' => 'Geçersiz istek yöntemi.'], 405);
            return;
        }

        $tutar = isset($_POST['faiz_tutar'])
            ? (float)$_POST['faiz_tutar']
            : (isset($_POST['credit_budget']) ? (float)$_POST['credit_budget'] : $this->faizTutarState);
        $oran = isset($_POST['faiz_oran'])
            ? (float)$_POST['faiz_oran']
            : (isset($_POST['rate_pct']) ? (float)$_POST['rate_pct'] : $this->faizOranState);
        $gun = isset($_POST['faiz_gun'])
            ? (int)$_POST['faiz_gun']
            : (isset($_POST['days']) ? (int)$_POST['days'] : $this->faizGunState);

        $this->saveInterestState($tutar, $oran, $gun);

        $this->json([
            'ok'         => true,
            'faiz_tutar' => $this->faizTutarState,
            'faiz_oran'  => $this->faizOranState,
            'faiz_gun'   => $this->faizGunState,
            'message'    => 'Faiz tutarı güncellendi (' . number_format($this->faizTutarState, 2, ',', '.') . ' ₺)',
        ]);
    }

    public function ajaxOperationLogs()
    {
        $period = isset($_GET['period'])
            ? $this->sanitizePeriod($_GET['period'])
            : (isset($_POST['period']) ? $this->sanitizePeriod($_POST['period']) : date('Y-m'));

        $this->json([
            'ok'     => true,
            'period' => $period,
            'html'   => $this->renderLogsHtml($period),
        ]);
    }

    public function settleItem()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->finishAction(date('Y-m'));
            return;
        }

        $id     = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $period = $this->sanitizePeriod(isset($_POST['period']) ? $_POST['period'] : date('Y-m'));
        $amount = isset($_POST['amount']) && $_POST['amount'] !== '' ? (float)$_POST['amount'] : null;

        $this->ensureSession();
        if (isset($_POST['faiz_tutar']) && $_POST['faiz_tutar'] !== '') {
            $this->saveInterestState(
                (float)$_POST['faiz_tutar'],
                isset($_POST['faiz_oran']) && $_POST['faiz_oran'] !== '' ? (float)$_POST['faiz_oran'] : null,
                isset($_POST['faiz_gun']) && $_POST['faiz_gun'] !== '' ? (int)$_POST['faiz_gun'] : null
            );
        }

        $extra = [
            'faiz_tutar' => $this->faizTutarState,
            'faiz_oran'  => $this->faizOranState,
            'faiz_gun'   => $this->faizGunState,
        ];

        try {
            if ($id <= 0 || !method_exists($this->budgetModel, 'settleItem')) {
                $this->setFlash('warning', 'Geçersiz işlem veya model metodu bulunamadı.');
                $this->finishAction($period);
                return;
            }

            $res = $this->budgetModel->settleItem($id, $period, $amount, $extra);
            if (is_array($res)) {
                $ok = !empty($res['ok']);
                $type = isset($res['type']) ? (string)$res['type'] : ($ok ? 'success' : 'warning');
                $msg  = isset($res['message']) ? (string)$res['message'] : ($ok ? 'İşlem tamamlandı.' : 'İşlem gerçekleştirilemedi.');
                $this->setFlash($type, $msg);
            } else {
                $this->setFlash($res ? 'success' : 'warning', $res ? 'Kalem işlendi.' : 'Kalem işlenemedi.');
            }
        } catch (\Throwable $e) {
            $this->setFlash('danger', 'İşlem hatası: ' . $e->getMessage());
        }

        $this->finishAction($period);
    }

    public function balanceCarryoverEft()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->finishAction(date('Y-m'));
            return;
        }

        $period      = $this->sanitizePeriod(isset($_POST['period']) ? $_POST['period'] : date('Y-m'));
        $accountCode = isset($_POST['account_code']) ? trim((string)$_POST['account_code']) : '';
        $amount      = isset($_POST['amount']) ? (float)$_POST['amount'] : 0.0;

        try {
            if ($accountCode === '' || abs($amount) < 0.0001) {
                $this->setFlash('warning', 'Lütfen hesap ve geçerli bir tutar girin.');
                $this->finishAction($period);
                return;
            }

            if (method_exists($this->budgetModel, 'transferBalanceCarryover')) {
                $res = $this->budgetModel->transferBalanceCarryover($period, $accountCode, $amount);
                if (is_array($res)) {
                    $this->setFlash(
                        !empty($res['ok']) ? 'success' : 'warning',
                        isset($res['message']) ? (string)$res['message'] : 'Bakiye devri işlendi.'
                    );
                } else {
                    $this->setFlash($res ? 'success' : 'warning', $res ? 'Bakiye devredildi.' : 'Bakiye devredilemedi.');
                }
            } else {
                $this->setFlash('warning', 'Bakiye devret metodu tanımlı değil.');
            }
        } catch (\Throwable $e) {
            $this->setFlash('danger', 'Bakiye devir hatası: ' . $e->getMessage());
        }

        $this->finishAction($period);
    }

    public function calculateInterest()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->finishAction(date('Y-m'));
            return;
        }

        $period    = $this->sanitizePeriod(isset($_POST['period']) ? $_POST['period'] : date('Y-m'));
        $faizTutar = isset($_POST['faiz_tutar'])
            ? (float)$_POST['faiz_tutar']
            : (isset($_POST['credit_budget']) ? (float)$_POST['credit_budget'] : $this->faizTutarState);
        $faizOran = isset($_POST['faiz_oran'])
            ? (float)$_POST['faiz_oran']
            : (isset($_POST['rate_pct']) ? (float)$_POST['rate_pct'] : $this->faizOranState);
        $faizGun = isset($_POST['faiz_gun'])
            ? (int)$_POST['faiz_gun']
            : (isset($_POST['days']) ? (int)$_POST['days'] : $this->faizGunState);

        $this->saveInterestState($faizTutar, $faizOran, $faizGun);

        try {
            if (method_exists($this->budgetModel, 'applyInterestCalculation')) {
                $res = $this->budgetModel->applyInterestCalculation($period, $faizOran, $faizGun, $faizTutar);
                if (is_array($res)) {
                    $this->setFlash(
                        !empty($res['ok']) ? 'success' : 'info',
                        isset($res['message']) ? (string)$res['message'] : 'Faiz parametreleri güncellendi.'
                    );
                } else {
                    $this->setFlash('success', 'Faiz parametreleri kaydedildi.');
                }
            } else {
                $this->setFlash('success', 'Faiz tutarı ve parametreleri güncellendi.');
            }
        } catch (\Throwable $e) {
            $this->setFlash('danger', 'Faiz hesaplama hatası: ' . $e->getMessage());
        }

        $this->finishAction($period);
    }

    public function damacana()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->finishAction(date('Y-m'));
            return;
        }

        $id        = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $period    = $this->sanitizePeriod(isset($_POST['period']) ? $_POST['period'] : date('Y-m'));
        $direction = isset($_POST['direction']) ? (string)$_POST['direction'] : '-1';
        $unitPrice = isset($_POST['unit_price']) && (float)$_POST['unit_price'] > 0 ? (float)$_POST['unit_price'] : 140.0;

        try {
            if ($id <= 0 || !method_exists($this->budgetModel, 'adjustDamacana')) {
                $this->setFlash('warning', 'Damacana işlemi yapılamadı.');
                $this->finishAction($period);
                return;
            }

            $res = $this->budgetModel->adjustDamacana($id, $period, $direction, $unitPrice);
            if (is_array($res)) {
                $this->setFlash(
                    !empty($res['ok']) ? 'success' : 'warning',
                    isset($res['message']) ? (string)$res['message'] : 'Damacana işlemi güncellendi.'
                );
            } else {
                $this->setFlash($res ? 'success' : 'warning', $res ? 'Damacana güncellendi.' : 'Damacana güncellenemedi.');
            }
        } catch (\Throwable $e) {
            $this->setFlash('danger', 'Damacana hatası: ' . $e->getMessage());
        }

        $this->finishAction($period);
    }

    public function addVariable()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->finishAction(date('Y-m'));
            return;
        }

        $period      = $this->sanitizePeriod(isset($_POST['period']) ? $_POST['period'] : date('Y-m'));
        $direction   = (isset($_POST['direction']) && $_POST['direction'] === 'income') ? 'income' : 'expense';
        $title       = isset($_POST['title']) ? trim((string)$_POST['title']) : '';
        $amount      = isset($_POST['amount']) ? (float)$_POST['amount'] : 0.0;
        $accountCode = isset($_POST['account_code']) ? trim((string)$_POST['account_code']) : '';

        try {
            if ($title === '' || abs($amount) < 0.0001) {
                $this->setFlash('warning', 'Lütfen geçerli bir başlık ve tutar girin.');
                $this->finishAction($period);
                return;
            }

            if (method_exists($this->budgetModel, 'addVariableItem')) {
                $this->budgetModel->addVariableItem($period, $direction, $title, $amount, $accountCode);
                $this->setFlash('success', 'Kalem eklendi. İşlemek için EFT / ÖDE butonunu kullanın.');
            } else {
                $this->setFlash('warning', 'Kalem ekleme metodu tanımlı değil.');
            }
        } catch (\Throwable $e) {
            $this->setFlash('danger', 'Kalem ekleme hatası: ' . $e->getMessage());
        }

        $this->finishAction($period);
    }

    public function deleteVariable()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->finishAction(date('Y-m'));
            return;
        }

        $id     = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $period = $this->sanitizePeriod(isset($_POST['period']) ? $_POST['period'] : date('Y-m'));

        try {
            $ok = ($id > 0 && method_exists($this->budgetModel, 'deleteVariableItem'))
                ? (bool)$this->budgetModel->deleteVariableItem($id, $period)
                : false;
            $this->setFlash($ok ? 'success' : 'warning', $ok ? 'Kalem silindi.' : 'Kalem silinemedi.');
        } catch (\Throwable $e) {
            $this->setFlash('danger', 'Silme hatası: ' . $e->getMessage());
        }

        $this->finishAction($period);
    }

    public function rolloverPeriod()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->finishAction(date('Y-m'));
            return;
        }

        $period = $this->sanitizePeriod(isset($_POST['period']) ? $_POST['period'] : date('Y-m'));

        try {
            if (!method_exists($this->budgetModel, 'rolloverPeriod')) {
                $this->setFlash('danger', 'App\\Models\\Budget içinde rolloverPeriod() metodu bulunamadı.');
                $this->finishAction($period);
                return;
            }

            $res = $this->budgetModel->rolloverPeriod($period);
            if (is_array($res)) {
                $ok = !empty($res['ok']);
                $nextPeriod = isset($res['next_period']) ? $this->sanitizePeriod($res['next_period']) : $period;
                $msg = isset($res['message'])
                    ? (string)$res['message']
                    : (isset($res['error']) ? (string)$res['error'] : ($ok ? 'Dönem devredildi.' : 'Dönem devredilemedi.'));
                $this->setFlash($ok ? 'success' : 'warning', $msg);
                $this->finishAction($period, $ok ? $nextPeriod : $period);
                return;
            }

            $this->setFlash($res ? 'success' : 'warning', $res ? 'Dönem devredildi.' : 'Dönem devredilemedi.');
        } catch (\Throwable $e) {
            $this->setFlash('danger', 'Dönem devretme hatası: ' . $e->getMessage());
        }

        $this->finishAction($period);
    }

    public function undoRollover()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->finishAction(date('Y-m'));
            return;
        }

        $period = $this->sanitizePeriod(isset($_POST['period']) ? $_POST['period'] : date('Y-m'));

        try {
            if (!method_exists($this->budgetModel, 'undoRollover')) {
                $this->setFlash('danger', 'App\\Models\\Budget içinde undoRollover() metodu bulunamadı.');
                $this->finishAction($period);
                return;
            }

            $res = $this->budgetModel->undoRollover($period);
            if (is_array($res)) {
                $ok = !empty($res['ok']);
                $targetPeriod = isset($res['restored_period']) ? $this->sanitizePeriod($res['restored_period']) : $period;
                $msg = isset($res['message'])
                    ? (string)$res['message']
                    : (isset($res['error']) ? (string)$res['error'] : ($ok ? 'Dönem devri geri alındı.' : 'Dönem devri geri alınamadı.'));
                $this->setFlash($ok ? 'success' : 'warning', $msg);
                $this->finishAction($period, $targetPeriod);
                return;
            }

            $this->setFlash($res ? 'success' : 'warning', $res ? 'Dönem devri geri alındı.' : 'Dönem devri geri alınamadı.');
        } catch (\Throwable $e) {
            $this->setFlash('danger', 'Dönem geri alma hatası: ' . $e->getMessage());
        }

        $this->finishAction($period);
    }

    public function resetPeriod()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->finishAction(date('Y-m'));
            return;
        }

        $period = $this->sanitizePeriod(isset($_POST['period']) ? $_POST['period'] : date('Y-m'));

        try {
            if (!method_exists($this->budgetModel, 'resetPeriod')) {
                $this->setFlash('danger', 'App\\Models\\Budget içinde resetPeriod() metodu bulunamadı.');
                $this->finishAction($period);
                return;
            }

            $this->budgetModel->resetPeriod($period);
            $this->setFlash('success', "{$period} dönemi varsayılan şablona sıfırlandı.");
        } catch (\Throwable $e) {
            $this->setFlash('danger', 'Dönem sıfırlama hatası: ' . $e->getMessage());
        }

        $this->finishAction($period);
    }
}