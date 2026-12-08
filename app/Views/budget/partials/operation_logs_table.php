<?php
/** @var string $aktif_donem */
/** @var array $operationLogs */
/** @var array|null $filteredOperationLogs */
/** @var array|null $selectbox_years */
/** @var array|null $ay_isimleri */

$aktif_donem    = (string)($aktif_donem ?? date('Y-m'));
$operationLogs  = is_array($operationLogs ?? null) ? $operationLogs : [];
$selectboxYears = is_array($selectbox_years ?? null) ? $selectbox_years : [(int)substr($aktif_donem, 0, 4)];
$ayIsimleri     = is_array($ay_isimleri ?? null) ? $ay_isimleri : [
    1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan',
    5 => 'Mayıs', 6 => 'Haziran', 7 => 'Temmuz', 8 => 'Ağustos',
    9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık',
];

if (!isset($filteredOperationLogs) || !is_array($filteredOperationLogs)) {
    $filteredOperationLogs = array_values(array_filter(
        $operationLogs,
        static function ($log) use ($aktif_donem): bool {
            if (!is_array($log)) {
                return false;
            }
            $d = (string)($log['donem'] ?? ($log['period'] ?? ''));
            if ($d !== '') {
                return $d === $aktif_donem;
            }
            $t = (string)($log['created_at'] ?? '');
            return substr($t, 0, 7) === $aktif_donem;
        }
    ));
}

$logDonemSecenekleri = [];
foreach ($selectboxYears as $yItem) {
    $yInt = (int)$yItem;
    for ($m = 1; $m <= 12; $m++) {
        $pVal = sprintf('%04d-%02d', $yInt, $m);
        $ayAd = $ayIsimleri[$m] ?? sprintf('%02d', $m);
        $logDonemSecenekleri[$pVal] = "{$pVal} ({$ayAd} {$yInt})";
    }
}
if (!isset($logDonemSecenekleri[$aktif_donem])) {
    $logDonemSecenekleri[$aktif_donem] = $aktif_donem;
}
krsort($logDonemSecenekleri);
?>

<div class="tab-o-card shadow-sm">
    <div class="tab-o-header py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="fw-bold small">İşlem &amp; Operasyon Logları</span>
            <span class="badge bg-light text-dark font-monospace"><?= count($filteredOperationLogs) ?> kayıt</span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <label for="logsPeriodSelect" class="small mb-0">Dönem Filtresi:</label>
            <select id="logsPeriodSelect" class="form-select form-select-sm" style="width: auto; font-size: 11px;">
                <?php foreach ($logDonemSecenekleri as $pKey => $pLabel): ?>
                    <option value="<?= htmlspecialchars((string)$pKey, ENT_QUOTES, 'UTF-8') ?>" <?= $pKey === $aktif_donem ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string)$pLabel, ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="p-2">
        <div class="table-responsive">
            <table class="table table-bordered table-sm mb-0 tab-o-table">
                <thead>
                    <tr>
                        <th style="width: 60px;">#</th>
                        <th style="width: 145px;">Tarih</th>
                        <th style="width: 95px;">Dönem</th>
                        <th style="width: 105px;">Tip</th>
                        <th style="width: 120px;">Aksiyon</th>
                        <th>Açıklama</th>
                        <th style="width: 110px;">Hesap</th>
                        <th class="text-end" style="width: 130px;">Tutar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($filteredOperationLogs)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-3">
                                <?= htmlspecialchars($aktif_donem, ENT_QUOTES, 'UTF-8') ?> dönemi için operasyon logu bulunamadı.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($filteredOperationLogs as $idx => $log): ?>
                            <?php
                            $tip      = strtolower(trim((string)($log['islem_tipi'] ?? 'neutral')));
                            $rowClass = 'tab-o-row-neutral';
                            if ($tip === 'income') {
                                $rowClass = 'tab-o-row-income';
                            } elseif ($tip === 'expense') {
                                $rowClass = 'tab-o-row-expense';
                            } elseif ($tip === 'transfer') {
                                $rowClass = 'tab-o-row-transfer';
                            }
                            $tutar = (float)($log['tutar'] ?? 0);
                            ?>
                            <tr class="<?= $rowClass ?>">
                                <td class="font-monospace"><?= (int)($log['id'] ?? ($idx + 1)) ?></td>
                                <td class="font-monospace"><?= htmlspecialchars((string)($log['created_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="font-monospace"><?= htmlspecialchars((string)($log['donem'] ?? $aktif_donem), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><span class="badge text-bg-light border text-dark"><?= htmlspecialchars($tip, ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td class="font-monospace small"><?= htmlspecialchars((string)($log['aksiyon'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string)($log['aciklama'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="font-monospace small"><?= htmlspecialchars((string)($log['hesap_kodu'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-end font-monospace fw-bold">
                                    <?= number_format($tutar, 2, ',', '.') ?> ₺
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>