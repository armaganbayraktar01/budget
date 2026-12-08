<?php
/** @var string $budgetBaseUrl */
/** @var string $aktif_donem */
/** @var int $aktif_yil */
/** @var array $selectbox_years */
/** @var array $ay_isimleri */
/** @var array $poolAccounts */
/** @var array $allAccounts */
/** @var array $fixedIncome */
/** @var array $variableIncome */
/** @var array $fixedExpense */
/** @var array $variableExpense */
/** @var array|null $damacana */
/** @var array $operationLogs */
/** @var float $kumulatif_net_tasarruf */
/** @var float $kumulatif_net_yatirim */
/** @var array $yillik_matris */
/** @var array $tepe_toplamlar */
/** @var array $yillik_toplam */
/** @var float|null $faiz_tutar */
/** @var float|null $faiz_oran */
/** @var int|null $faiz_gun */
/** @var array|null $flash */

$envBase = $_ENV['BASE_URL'] ?? getenv('BASE_URL') ?: 'http://localhost/budget';
$envBase = rtrim((string)$envBase, '/');

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
$cleanReqPath = rtrim($requestPath, '/');

if (!empty($budgetBaseUrl)) {
    $resolvedBaseUrl = rtrim((string)$budgetBaseUrl, '/');
} elseif (preg_match('#^(.*?/app/budget)(?:/.*)?$#i', $cleanReqPath, $m)) {
    $resolvedBaseUrl = $m[1];
} elseif (preg_match('#^(.*?/budget)(?:/.*)?$#i', $cleanReqPath, $m)) {
    $resolvedBaseUrl = $m[1];
} else {
    $envPath = rtrim((string)(parse_url($envBase, PHP_URL_PATH) ?: '/budget'), '/');
    $resolvedBaseUrl = $envPath . '/app/budget';
}

$safeBaseUrl = htmlspecialchars($resolvedBaseUrl, ENT_QUOTES, 'UTF-8');

$aktif_donem            = (string)($aktif_donem ?? date('Y-m'));
$aktif_yil              = (int)($aktif_yil ?? (int)substr($aktif_donem, 0, 4));
$selectbox_years        = is_array($selectbox_years ?? null) ? $selectbox_years : [$aktif_yil];
$ay_isimleri            = is_array($ay_isimleri ?? null) ? $ay_isimleri : [
    1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan',
    5 => 'Mayıs', 6 => 'Haziran', 7 => 'Temmuz', 8 => 'Ağustos',
    9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık',
];
$poolAccounts           = is_array($poolAccounts ?? null) ? $poolAccounts : [];
$allAccounts            = is_array($allAccounts ?? null) ? $allAccounts : [];
$fixedIncome            = is_array($fixedIncome ?? null) ? $fixedIncome : [];
$variableIncome         = is_array($variableIncome ?? null) ? $variableIncome : [];
$fixedExpense           = is_array($fixedExpense ?? null) ? $fixedExpense : [];
$variableExpense        = is_array($variableExpense ?? null) ? $variableExpense : [];
$damacana               = is_array($damacana ?? null) ? $damacana : null;
$operationLogs          = is_array($operationLogs ?? null) ? $operationLogs : [];
$kumulatif_net_tasarruf = (float)($kumulatif_net_tasarruf ?? 0);
$kumulatif_net_yatirim  = (float)($kumulatif_net_yatirim ?? 0);
$yillik_matris          = is_array($yillik_matris ?? null) ? $yillik_matris : [];
$yillik_toplam          = is_array($yillik_toplam ?? null) ? $yillik_toplam : [];
$tepe_toplamlar         = is_array($tepe_toplamlar ?? null) ? $tepe_toplamlar : $yillik_toplam;
$flash                  = is_array($flash ?? null) ? $flash : null;

$faizTutarDefault = isset($faiz_tutar) ? (float)$faiz_tutar : 53200.00;
$faizOranDefault  = isset($faiz_oran)  ? (float)$faiz_oran  : 28.00;
$faizGunDefault   = isset($faiz_gun)   ? (int)$faiz_gun     : 0;

$badgeKredi = $faizTutarDefault;
$badgeA     = 0.00;
$badgeO     = 0.00;
foreach ($poolAccounts as $pAcc) {
    $pCode = (string)($pAcc['account_code'] ?? '');
    if ($pCode === 'isbank_a') {
        $badgeA = (float)($pAcc['try_balance'] ?? 0);
    } elseif ($pCode === 'isbank_o') {
        $badgeO = (float)($pAcc['try_balance'] ?? 0);
    }
}

$donemSecenekleri = [];
$yearsForDonem = !empty($selectbox_years) ? $selectbox_years : [$aktif_yil];
foreach ($yearsForDonem as $yItem) {
    $yInt = (int)$yItem;
    for ($m = 1; $m <= 12; $m++) {
        $pVal = sprintf('%04d-%02d', $yInt, $m);
        $ayAd = $ay_isimleri[$m] ?? sprintf('%02d', $m);
        $donemSecenekleri[$pVal] = "{$pVal} ({$ayAd} {$yInt})";
    }
}
if (!isset($donemSecenekleri[$aktif_donem])) {
    $donemSecenekleri[$aktif_donem] = $aktif_donem;
}
krsort($donemSecenekleri);

$filteredOperationLogs = array_values(array_filter(
    $operationLogs,
    static function ($log) use ($aktif_donem): bool {
        if (!is_array($log)) {
            return false;
        }
        $logDonem = (string)($log['donem'] ?? ($log['period'] ?? ($log['islem_donemi'] ?? '')));
        if ($logDonem !== '') {
            return $logDonem === $aktif_donem;
        }
        $tarih = (string)($log['created_at'] ?? ($log['tarih'] ?? ''));
        return substr($tarih, 0, 7) === $aktif_donem;
    }
));

$renderRows = static function (
    array $items,
    string $btnClass,
    string $btnText,
    string $textClass,
    string $period,
    string $baseUrl
): void {
    $safePer  = htmlspecialchars($period, ENT_QUOTES, 'UTF-8');
    $safeBase = htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8');

    foreach ($items as $kalem) {
        if (($kalem['sys_key'] ?? '') === 'damacana_su') {
            continue;
        }
        $id        = (int)($kalem['id'] ?? 0);
        $locked    = ((int)($kalem['is_locked'] ?? 0) === 1);
        $isFixed   = ((int)($kalem['is_fixed'] ?? 1) === 1);
        $titleRaw  = (string)($kalem['title'] ?? '');
        $sysKeyRaw = (string)($kalem['sys_key'] ?? '');
        $title     = htmlspecialchars($titleRaw, ENT_QUOTES, 'UTF-8');
        $amountVal = number_format((float)($kalem['amount'] ?? 0), 2, '.', '');
        $isOzge    = ($sysKeyRaw === 'ozge_maas' || stripos($titleRaw, 'özge') !== false || stripos($titleRaw, 'ozge') !== false);
        ?>
        <div class="d-flex align-items-center gap-1 mb-1">
            <span class="badge <?= $isFixed ? 'text-bg-light border text-dark' : 'text-bg-info text-dark' ?>" style="font-size: 9px; width: 22px;">
                <?= $isFixed ? 'S' : 'D' ?>
            </span>
            <input type="text"
                   class="form-control form-control-sm <?= $isFixed ? 'fw-semibold' : '' ?>"
                   value="<?= $title ?>"
                   <?= $isFixed ? 'readonly' : '' ?>
                   style="font-size: 11px; height: 26px;">
            <form method="post" action="<?= $safeBase ?>/settleItem" class="d-flex align-items-center gap-1 m-0 <?= $isOzge ? 'ozge-settle-form' : '' ?>">
                <input type="hidden" name="period" value="<?= $safePer ?>">
                <input type="hidden" name="id" value="<?= $id ?>">
                <?php if ($isOzge): ?>
                    <input type="hidden" name="faiz_tutar" class="ozge-faiz-tutar-hidden" value="53200.00">
                    <input type="hidden" name="faiz_oran" class="ozge-faiz-oran-hidden" value="28.00">
                    <input type="hidden" name="faiz_gun" class="ozge-faiz-gun-hidden" value="0">
                <?php endif; ?>
                <input type="number"
                       step="0.01"
                       name="amount"
                       class="form-control form-control-sm text-end <?= $textClass ?> fw-bold font-monospace ajax-amount-input <?= $isOzge ? 'ozge-maas-amount' : '' ?>"
                       data-id="<?= $id ?>"
                       data-period="<?= $safePer ?>"
                       value="<?= $amountVal ?>"
                       <?= $locked ? 'disabled' : '' ?>
                       style="width: 96px; min-width: 96px; font-size: 11px; height: 26px;">
                <?php if ($locked): ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary" disabled style="width: 52px; min-width: 52px; height: 26px; font-size: 10px; padding: 0;">✓</button>
                <?php else: ?>
                    <button type="submit" class="btn btn-sm <?= $btnClass ?> fw-bold" style="width: 52px; min-width: 52px; height: 26px; font-size: 10px; padding: 0;">
                        <?= $btnText ?>
                    </button>
                <?php endif; ?>
            </form>
            <?php if (!$isFixed && !$locked): ?>
                <form method="post" action="<?= $safeBase ?>/deleteVariable" class="d-inline m-0">
                    <input type="hidden" name="period" value="<?= $safePer ?>">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <button type="submit" class="btn btn-sm btn-outline-secondary fw-bold" title="Sil" style="width: 24px; min-width: 24px; height: 26px; font-size: 10px; padding: 0;">×</button>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }
};
?>
<style>
.pool-card {
    border: 1px solid #dee2e6;
    border-radius: 8px;
    padding: 10px 12px;
    background: #fff;
    height: 100%;
}
.pool-card.isbank-a {
    background: #edf6ff;
    border-color: #b6daff;
}
.pool-card.vakif-o {
    background: #fff9e6;
    border-color: #ffe69c;
}
.pool-card.nakit {
    background: #eefaf1;
    border-color: #badbcc;
}
.pool-title {
    font-size: 0.8rem;
    font-weight: 700;
    text-transform: uppercase;
    color: #495057;
}
.pool-sub {
    font-size: 0.7rem;
    color: #6c757d;
    text-transform: uppercase;
}
.pool-amount {
    font-size: 1.05rem;
    font-weight: 700;
    margin: 4px 0;
}
.pool-meta {
    font-size: 0.72rem;
    color: #495057;
}

.faiz-box-card {
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #ffffff;
}
.faiz-mini-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    border: 1px solid #cbd5e1;
    border-radius: 999px;
    padding: 1px 8px;
    font-size: 10px;
    font-weight: 700;
    background: #f8fafc;
    color: #334155;
    font-variant-numeric: tabular-nums;
}
.faiz-btn-transfer {
    background: linear-gradient(180deg, #0ea5e9 0%, #0284c7 100%);
    border: 1px solid #0369a1;
    color: #ffffff;
    font-weight: 700;
    letter-spacing: 0.2px;
}
.faiz-btn-transfer:hover {
    background: linear-gradient(180deg, #0284c7 0%, #0369a1 100%);
    color: #ffffff;
}

.excel-table th,
.excel-table td {
    font-size: 11px;
    white-space: nowrap;
}
.excel-gelir-hdr { background-color: #dcfce7 !important; color: #14532d !important; }
.excel-gider-hdr { background-color: #fee2e2 !important; color: #7f1d1d !important; }
.excel-fatura-hdr { background-color: #e0f2fe !important; color: #0c4a6e !important; }
.excel-ozet-hdr { background-color: #ede9fe !important; color: #4c1d95 !important; }
.excel-sub-hdr th { background-color: #f1f5f9 !important; color: #1e293b !important; }
.excel-toplam-row td,
.excel-toplam-row th,
tr.excel-toplam-row > td,
tr.excel-toplam-row > th {
    background-color: #e2e8f0 !important;
    color: #1e293b !important;
    font-weight: 700 !important;
    border-top: 2px solid #94a3b8 !important;
}
.excel-pozitif-tutar { color: #15803d !important; }
.excel-negatif-tutar { color: #b91c1c !important; }
.excel-mor-tutar { color: #6d28d9 !important; }
.excel-fatura-tutar { color: #0369a1 !important; }
.excel-aktif-satir,
.excel-aktif-satir td,
tr.excel-aktif-satir > td {
    background-color: #fef08a !important;
    color: #0f172a !important;
}

.tab-o-card { border: 1px solid #cbd5e1; border-radius: 10px; background: #ffffff; }
.tab-o-header { background: linear-gradient(90deg, #1e3a8a 0%, #0f766e 100%); color: #ffffff; border-radius: 9px 9px 0 0; }
.tab-o-table th { font-size: 11px; text-transform: uppercase; letter-spacing: 0.3px; background-color: #e0e7ff !important; color: #1e1b4b !important; border-color: #c7d2fe !important; }
.tab-o-table td { font-size: 11.5px; vertical-align: middle; border-color: #e2e8f0 !important; }
.tab-o-row-income { background-color: #f0fdf4; }
.tab-o-row-expense { background-color: #fef2f2; }
.tab-o-row-transfer { background-color: #eff6ff; }
.tab-o-row-neutral { background-color: #f8fafc; }
</style>

<div class="container-fluid py-3">
    <?php if (!empty($flash)): ?>
        <div class="alert alert-<?= htmlspecialchars((string)($flash['type'] ?? 'info'), ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show py-2" role="alert">
            <?= htmlspecialchars((string)($flash['text'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
        </div>
    <?php endif; ?>

    <!-- 1. SATIR: DÖNEM, DEVİR / GERİ AL / SIFIRLAMA & DURUM BİLGİSİ -->
    <div class="row mb-3">
        <div class="col-md-12">
            <div class="border rounded p-2 px-3 bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <form method="get" action="<?= $safeBaseUrl ?>" class="d-flex align-items-center gap-2 m-0">
                        <span class="fw-bold small">Dönem:</span>
                        <select name="period" class="form-select form-select-sm" style="width: auto; font-size: 12px;" onchange="this.form.submit()">
                            <?php foreach ($donemSecenekleri as $pKey => $pLabel): ?>
                                <option value="<?= htmlspecialchars((string)$pKey, ENT_QUOTES, 'UTF-8') ?>" <?= $pKey === $aktif_donem ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string)$pLabel, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <span class="badge bg-primary font-monospace"><?= (int)$aktif_yil ?> Yılı</span>

                    <form method="post" action="<?= $safeBaseUrl ?>/rolloverPeriod" class="d-inline m-0" onsubmit="return confirm('Mevcut dönemi mühürleyip bir sonraki aya devretmek istediğinize emin misiniz?');">
                        <input type="hidden" name="period" value="<?= htmlspecialchars($aktif_donem, ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="btn btn-sm btn-outline-primary py-0" style="font-size: 11px; height: 26px;">Dönem Devret</button>
                    </form>

                    <form method="post" action="<?= $safeBaseUrl ?>/undoRollover" class="d-inline m-0" onsubmit="return confirm('Son dönem devrini geri almak istediğinize emin misiniz?');">
                        <input type="hidden" name="period" value="<?= htmlspecialchars($aktif_donem, ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="btn btn-sm btn-outline-warning text-dark py-0" style="font-size: 11px; height: 26px;">Dönem Geri Al</button>
                    </form>

                    <form method="post" action="<?= $safeBaseUrl ?>/resetPeriod" class="d-inline m-0" onsubmit="return confirm('Dönemi varsayılan şablona sıfırlamak istediğinize emin misiniz?');">
                        <input type="hidden" name="period" value="<?= htmlspecialchars($aktif_donem, ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger py-0" style="font-size: 11px; height: 26px;">Dönem Sıfırla</button>
                    </form>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <span class="small text-muted" id="ajax-status-badge">Tutar değişiklikleri AJAX ile kaydedilir</span>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. SATIR: KÜMÜLATİF ÖZET | GELİR-GİDER KARTLARI | FAİZ HESAPLA + HAVUZ KARTLARI -->
    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="border rounded p-3 bg-white h-100">
                <div class="small fw-bold text-secondary mb-2">Kümülatif Özet</div>
                <div class="small mb-1">Net Tasarruf: <strong><?= number_format($kumulatif_net_tasarruf, 2, ',', '.') ?> ₺</strong></div>
                <div class="small">Net Yatırım: <strong><?= number_format($kumulatif_net_yatirim, 2, ',', '.') ?> ₺</strong></div>
            </div>
        </div>

        <!-- 2. SATIR - 2. SÜTUN: ALT ALTA GELİR VE GİDER KARTLARI -->
        <div class="col-md-4">
            <!-- KART 1: GELİR (SABİT + DEĞİŞKEN + BAKİYE DEVRET) -->
            <div class="card shadow-sm border-0 bg-white mb-3">
                <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-success small">Gelir Kalemleri</span>
                    <span class="text-muted" style="font-size: 10px;">Sabit / Değişken</span>
                </div>
                <div class="card-body p-2">
                    <?php
                    $renderRows($fixedIncome, 'btn-success', 'EFT', 'text-success', $aktif_donem, $resolvedBaseUrl);
                    if (!empty($variableIncome)) {
                        echo '<hr class="my-2">';
                        $renderRows($variableIncome, 'btn-success', 'EFT', 'text-success', $aktif_donem, $resolvedBaseUrl);
                    }
                    ?>

                    <form method="post" action="<?= $safeBaseUrl ?>/balanceCarryoverEft" class="d-flex align-items-center gap-1 border-top pt-2 mt-2" title="Harcama raporuna eklemeden seçilen havuza bakiye ekler">
                        <input type="hidden" name="period" value="<?= htmlspecialchars($aktif_donem, ENT_QUOTES, 'UTF-8') ?>">
                        <span class="badge text-bg-light border text-dark fw-semibold" style="font-size: 10px; height: 26px; line-height: 18px; white-space: nowrap;">Bakiye Devret</span>
                        <select name="account_code" class="form-select form-select-sm" style="width: 104px; min-width: 104px; font-size: 10px; height: 26px; padding: 0 4px;">
                            <?php foreach ($allAccounts as $acc): ?>
                                <?php $aCode = (string)($acc['account_code'] ?? ''); ?>
                                <option value="<?= htmlspecialchars($aCode, ENT_QUOTES, 'UTF-8') ?>" <?= $aCode === 'halkbank_o' ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string)($acc['account_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" step="0.01" name="amount" value="0.00" class="form-control form-control-sm text-end font-monospace" required style="width: 78px; min-width: 78px; font-size: 11px; height: 26px;">
                        <button type="submit" class="btn btn-sm btn-primary fw-bold" style="width: 44px; min-width: 44px; height: 26px; font-size: 10px; padding: 0;">EFT</button>
                    </form>

                    <form method="post" action="<?= $safeBaseUrl ?>/addVariable" class="d-flex align-items-center gap-1 border-top pt-2 mt-2">
                        <input type="hidden" name="period" value="<?= htmlspecialchars($aktif_donem, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="direction" value="income">
                        <input type="text" name="title" class="form-control form-control-sm" placeholder="Ek gelir adı..." required style="font-size: 11px; height: 26px;">
                        <input type="number" step="0.01" name="amount" class="form-control form-control-sm text-end font-monospace" placeholder="0.00" required style="width: 82px; min-width: 82px; font-size: 11px; height: 26px;">
                        <select name="account_code" class="form-select form-select-sm" style="width: 95px; min-width: 95px; font-size: 10px; height: 26px; padding: 0 4px;">
                            <?php foreach ($allAccounts as $acc): ?>
                                <option value="<?= htmlspecialchars((string)($acc['account_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars((string)($acc['account_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-sm btn-primary fw-bold" style="width: 48px; min-width: 48px; height: 26px; font-size: 10px; padding: 0;">EKLE</button>
                    </form>
                </div>
            </div>

            <!-- KART 2: GİDER (SABİT + DAMACANA + DEĞİŞKEN) -->
            <div class="card shadow-sm border-0 bg-white">
                <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-danger small">Gider &amp; Fatura Kalemleri</span>
                    <span class="text-muted" style="font-size: 10px;">Sabit / Değişken</span>
                </div>
                <div class="card-body p-2">
                    <?php
                    $renderRows($fixedExpense, 'btn-danger', 'ÖDE', 'text-danger', $aktif_donem, $resolvedBaseUrl);

                    if (!empty($damacana)):
                        $dId     = (int)($damacana['id'] ?? 0);
                        $dAmount = (float)($damacana['amount'] ?? 0);
                        $dTitle  = htmlspecialchars((string)($damacana['title'] ?? 'Damacana Su'), ENT_QUOTES, 'UTF-8');
                        ?>
                        <div class="d-flex align-items-center gap-1 mb-1 border-top pt-1 mt-1">
                            <span class="badge text-bg-light border text-dark" style="font-size: 9px; width: 22px;">S</span>
                            <input type="text" class="form-control form-control-sm fw-semibold" value="<?= $dTitle ?>" readonly style="font-size: 11px; height: 26px;">
                            <form method="post" action="<?= $safeBaseUrl ?>/damacana" class="d-flex align-items-center gap-1 m-0">
                                <input type="hidden" name="period" value="<?= htmlspecialchars($aktif_donem, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="id" value="<?= $dId ?>">
                                <input type="number" step="0.01" name="unit_price" value="140.00" title="Birim Fiyat" class="form-control form-control-sm text-center font-monospace" style="width: 58px; min-width: 58px; font-size: 10px; height: 26px; padding: 0 2px;">
                                <input type="text" readonly value="<?= number_format($dAmount, 2, '.', '') ?>" class="form-control form-control-sm text-end text-danger fw-bold font-monospace" style="width: 74px; min-width: 74px; font-size: 11px; height: 26px;">
                                <button type="submit" name="direction" value="-1" class="btn btn-sm btn-warning text-dark fw-bold" style="width: 28px; min-width: 28px; height: 26px; font-size: 10px; padding: 0;" <?= $dAmount <= 0 ? 'disabled' : '' ?>>-1</button>
                                <button type="submit" name="direction" value="+1" class="btn btn-sm btn-outline-success fw-bold" style="width: 28px; min-width: 28px; height: 26px; font-size: 10px; padding: 0;">+1</button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <?php
                    if (!empty($variableExpense)) {
                        echo '<hr class="my-2">';
                        $renderRows($variableExpense, 'btn-danger', 'ÖDE', 'text-danger', $aktif_donem, $resolvedBaseUrl);
                    }
                    ?>

                    <form method="post" action="<?= $safeBaseUrl ?>/addVariable" class="d-flex align-items-center gap-1 border-top pt-2 mt-2">
                        <input type="hidden" name="period" value="<?= htmlspecialchars($aktif_donem, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="direction" value="expense">
                        <input type="text" name="title" class="form-control form-control-sm" placeholder="Ek gider adı..." required style="font-size: 11px; height: 26px;">
                        <input type="number" step="0.01" name="amount" class="form-control form-control-sm text-end font-monospace" placeholder="0.00" required style="width: 82px; min-width: 82px; font-size: 11px; height: 26px;">
                        <select name="account_code" class="form-select form-select-sm" style="width: 95px; min-width: 95px; font-size: 10px; height: 26px; padding: 0 4px;">
                            <?php foreach ($allAccounts as $acc): ?>
                                <option value="<?= htmlspecialchars((string)($acc['account_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars((string)($acc['account_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-sm btn-primary fw-bold" style="width: 48px; min-width: 48px; height: 26px; font-size: 10px; padding: 0;">EKLE</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- 2. SATIR - 3. SÜTUN: FAİZ HESAPLA + HAVUZ KARTLARI -->
        <div class="col-md-4">
            <div class="faiz-box-card mb-2 p-2 px-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="fw-bold small text-dark"><span class="text-warning fw-bold">%</span> Faiz Hesapla</span>
                    <div class="d-flex align-items-center gap-1">
                        <span class="faiz-mini-badge"><span class="text-secondary">#</span> <?= number_format($badgeKredi, 2, ',', '.') ?> &#8378;</span>
                        <span class="faiz-mini-badge"><span class="text-primary">A</span> <?= number_format($badgeA, 2, ',', '.') ?> &#8378;</span>
                        <span class="faiz-mini-badge"><span class="text-success">&#214;</span> <?= number_format($badgeO, 2, ',', '.') ?> &#8378;</span>
                    </div>
                </div>

                <form method="post" action="<?= $safeBaseUrl ?>/calculateInterest" id="faizAyarForm" class="m-0">
                    <input type="hidden" name="period" value="<?= htmlspecialchars($aktif_donem, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="row g-2 align-items-center mb-1">
                        <div class="col-3">
                            <label for="faizOranInput" class="form-label mb-0 fw-semibold text-dark" style="font-size: 10.5px;">Oran %</label>
                        </div>
                        <div class="col-3">
                            <input type="number" step="0.01" min="0" name="faiz_oran" id="faizOranInput"
                                   value="<?= number_format($faizOranDefault, 2, '.', '') ?>"
                                   class="form-control form-control-sm text-center font-monospace fw-semibold"
                                   style="height: 26px; font-size: 11px;">
                        </div>
                        <div class="col-2 text-end">
                            <label for="faizGunInput" class="form-label mb-0 fw-semibold text-dark" style="font-size: 10.5px;">G&#252;n</label>
                        </div>
                        <div class="col-4">
                            <input type="number" step="1" min="0" name="faiz_gun" id="faizGunInput"
                                   value="<?= (int)$faizGunDefault ?>"
                                   class="form-control form-control-sm text-center font-monospace fw-semibold"
                                   style="height: 26px; font-size: 11px;">
                        </div>
                    </div>

                    <div class="row g-2 align-items-center mb-2">
                        <div class="col-4">
                            <label for="faizTutarInput" class="form-label mb-0 fw-semibold text-dark" style="font-size: 10.5px;">
                                <span class="text-primary">&#127974;</span> Faiz Tutarı
                            </label>
                        </div>
                        <div class="col-8">
                            <input type="number" step="0.01" min="0" name="faiz_tutar" id="faizTutarInput"
                                   value="<?= number_format($faizTutarDefault, 2, '.', '') ?>"
                                   class="form-control form-control-sm text-end font-monospace fw-bold text-danger"
                                   style="height: 26px; font-size: 11.5px;">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-sm faiz-btn-transfer w-100 py-1" style="font-size: 10.5px;">
                        &#128178; ELDE EDİLEN FAİZLERİ HESAPLARA AKTAR
                    </button>
                </form>
            </div>

            <div class="row g-2">
                <div class="col-12">
                    <div class="border rounded p-2 bg-white">
                        <div class="row g-2 mb-0">
                            <?php foreach ($poolAccounts as $acc): ?>
                                <?php
                                if (($acc['account_type'] ?? '') === 'salary') {
                                    continue;
                                }
                                $code       = (string)($acc['account_code'] ?? '');
                                $extraClass = '';
                                if ($code === 'isbank_a') {
                                    $extraClass = 'isbank-a';
                                } elseif ($code === 'vakif_o') {
                                    $extraClass = 'vakif-o';
                                } elseif ($code === 'nakit') {
                                    $extraClass = 'nakit';
                                }
                                $anapara = number_format((float)($acc['try_balance'] ?? 0), 2, ',', '.');
                                $nema    = number_format((float)($acc['nema_balance'] ?? 0), 2, ',', '.');
                                $bloke   = number_format((float)($acc['blocked_balance'] ?? 0), 2, ',', '.');
                                ?>
                                <div class="col-md-6">
                                    <div class="pool-card <?= $extraClass ?>">
                                        <div class="pool-title"><?= htmlspecialchars((string)($acc['account_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="pool-sub"><?= htmlspecialchars((string)($acc['bank_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="pool-amount"><strong><?= $anapara ?> ₺</strong></div>
                                        <div class="pool-meta mt-1">Anapara: <?= $anapara ?> ₺</div>
                                        <div class="pool-meta">Nema: <?= $nema ?> ₺</div>
                                        <div class="pool-meta">Bloke: <?= $bloke ?> ₺</div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. SATIR: AYLIK HARCAMA TABLOSU -->
    <div class="row g-3 mb-3" id="aylik-harcama-raporu-bolumu">
        <div class="col-12">
            <div id="annualReportContainer">
                <?php
                $annualPartial = __DIR__ . '/partials/annual_report_table.php';
                $expenseAnnualPartial = __DIR__ . '/../expense/partials/annual_report_table.php';
                if (file_exists($annualPartial)) {
                    require $annualPartial;
                } elseif (file_exists($expenseAnnualPartial)) {
                    require $expenseAnnualPartial;
                }
                ?>
            </div>
        </div>
    </div>

    <!-- 4. SATIR: EN ALTTA OPERATION_LOGS -->
    <div class="row g-3" id="operation-logs-bolumu">
        <div class="col-12">
            <div id="operationLogsContainer" class="mt-2">
                <?php
                $logsPartial = __DIR__ . '/partials/operation_logs_table.php';
                $expenseLogsPartial = __DIR__ . '/../expense/partials/operation_logs_table.php';
                if (file_exists($logsPartial)) {
                    require $logsPartial;
                } elseif (file_exists($expenseLogsPartial)) {
                    require $expenseLogsPartial;
                }
                ?>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const logsContainer  = document.getElementById('operationLogsContainer');
    const statusBadge    = document.getElementById('ajax-status-badge');
    const fallbackPeriod = '<?= htmlspecialchars($aktif_donem, ENT_QUOTES, 'UTF-8') ?>';
    const configuredBase = '<?= $safeBaseUrl ?>';
    const envOriginBase  = '<?= rtrim((string)($_ENV['BASE_URL'] ?? getenv('BASE_URL') ?: 'http://localhost/budget'), '/') ?>';

    function getBudgetBaseUrl() {
        const cleanPath = (window.location.pathname || '').replace(/\/+$/, '');
        const appBudgetMatch = cleanPath.match(/^(.*?\/app\/budget)(?:\/.*)?$/i);
        if (appBudgetMatch) {
            return `${window.location.origin}${appBudgetMatch[1]}`;
        }
        const budgetMatch = cleanPath.match(/^(.*?\/budget)(?:\/.*)?$/i);
        if (budgetMatch) {
            return `${window.location.origin}${budgetMatch[1]}`;
        }
        if (configuredBase.startsWith('http://') || configuredBase.startsWith('https://')) {
            return configuredBase;
        }
        if (configuredBase.startsWith('/')) {
            return `${window.location.origin}${configuredBase}`;
        }
        return `${envOriginBase}/app/budget`;
    }

    function syncOzgeHiddenFields() {
        const tutarEl = document.getElementById('faizTutarInput');
        const oranEl  = document.getElementById('faizOranInput');
        const gunEl   = document.getElementById('faizGunInput');

        const tutarVal = tutarEl ? (tutarEl.value || '53200.00') : '53200.00';
        const oranVal  = oranEl  ? (oranEl.value  || '28.00')    : '28.00';
        const gunVal   = gunEl   ? (gunEl.value   || '0')        : '0';

        document.querySelectorAll('.ozge-faiz-tutar-hidden').forEach(function (el) { el.value = tutarVal; });
        document.querySelectorAll('.ozge-faiz-oran-hidden').forEach(function (el) { el.value = oranVal; });
        document.querySelectorAll('.ozge-faiz-gun-hidden').forEach(function (el) { el.value = gunVal; });
    }

    async function postInterestAjax() {
        syncOzgeHiddenFields();
        const tutarEl = document.getElementById('faizTutarInput');
        const oranEl  = document.getElementById('faizOranInput');
        const gunEl   = document.getElementById('faizGunInput');

        const faizTutar = tutarEl ? (tutarEl.value || '53200.00') : '53200.00';
        const faizOran  = oranEl  ? (oranEl.value  || '28.00')    : '28.00';
        const faizGun   = gunEl   ? (gunEl.value   || '0')        : '0';

        try {
            const body = new URLSearchParams({
                faiz_tutar: faizTutar,
                faiz_oran: faizOran,
                faiz_gun: faizGun
            });
            await fetch(`${getBudgetBaseUrl()}/ajaxSaveInterestSettings`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: body.toString()
            });
        } catch (err) {
            console.error('Faiz tutarı AJAX kaydetme hatası:', err);
        }
    }

    ['faizTutarInput', 'faizOranInput', 'faizGunInput'].forEach(function (id) {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', syncOzgeHiddenFields);
            el.addEventListener('change', function () {
                postInterestAjax();
            });
        }
    });
    syncOzgeHiddenFields();

    document.querySelectorAll('.ozge-settle-form').forEach(function (form) {
        form.addEventListener('submit', function () {
            syncOzgeHiddenFields();
        });
    });

    function getLogsEndpoint(selectedPeriod) {
        const url = new URL(`${getBudgetBaseUrl()}/ajaxOperationLogs`);
        if (selectedPeriod) {
            url.searchParams.set('period', selectedPeriod);
        }
        return url.toString();
    }

    function setStatus(text, isError = false) {
        if (!statusBadge) {
            return;
        }
        statusBadge.textContent = text;
        statusBadge.className = isError ? 'small text-danger fw-semibold' : 'small text-muted';
    }

    async function saveAmountAjax(input) {
        const id     = input.dataset.id;
        const period = input.dataset.period || fallbackPeriod;
        const amount = input.value;
        if (!id || amount === '') {
            return;
        }

        setStatus('Kaydediliyor...');
        try {
            const body = new URLSearchParams({ id, period, amount });
            const resp = await fetch(`${getBudgetBaseUrl()}/ajaxUpdateAmount`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: body.toString()
            });
            const data = await resp.json();
            if (resp.ok && (!data || data.ok !== false)) {
                setStatus('Tutar kaydedildi (' + amount + ' ₺)');
            } else {
                setStatus((data && data.message) ? data.message : 'Kayıt başarısız', true);
            }
        } catch (err) {
            console.error('Tutar AJAX hatası:', err);
            setStatus('AJAX bağlantı hatası', true);
        }
    }

    async function loadLogsForPeriod(selectedPeriod) {
        if (!logsContainer) {
            return;
        }
        const periodToLoad = selectedPeriod || fallbackPeriod;
        logsContainer.style.opacity = '0.5';

        try {
            const resp = await fetch(getLogsEndpoint(periodToLoad), {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await resp.json();

            if (data && data.ok && typeof data.html === 'string') {
                logsContainer.innerHTML = data.html;

                const nextSelect = document.getElementById('logsPeriodSelect');
                if (nextSelect && periodToLoad) {
                    nextSelect.value = periodToLoad;
                }

                const currentUrl = new URL(window.location.href);
                currentUrl.searchParams.set('period', periodToLoad);
                window.history.replaceState({}, '', currentUrl.toString());
            }
        } catch (err) {
            console.error('Hareket logları AJAX hatası:', err);
        } finally {
            logsContainer.style.opacity = '1';
        }
    }

    document.addEventListener('change', async function (e) {
        const target = e.target;
        if (!target) {
            return;
        }
        if (target.classList && target.classList.contains('ajax-amount-input')) {
            await saveAmountAjax(target);
            return;
        }
        if (target.id === 'logsPeriodSelect') {
            await loadLogsForPeriod(target.value);
        }
    });

    document.querySelectorAll('.alert').forEach(function (alertEl) {
        setTimeout(function () {
            alertEl.style.transition = 'opacity 0.4s ease';
            alertEl.style.opacity = '0';
            setTimeout(function () {
                if (alertEl && alertEl.parentNode) {
                    alertEl.parentNode.removeChild(alertEl);
                }
            }, 400);
        }, 5000);
    });
});
</script>