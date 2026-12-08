<?php
/** @var int $aktif_yil */
/** @var string $aktif_donem */
/** @var array $yillik_matris */
/** @var array $tepe_toplamlar */
/** @var array $yillik_toplam */

$aktif_yil      = (int)($aktif_yil ?? date('Y'));
$aktif_donem    = (string)($aktif_donem ?? date('Y-m'));
$yillik_matris  = is_array($yillik_matris ?? null) ? $yillik_matris : [];
$yillik_toplam  = is_array($yillik_toplam ?? null) ? $yillik_toplam : [];
$tepe_toplamlar = is_array($tepe_toplamlar ?? null) ? $tepe_toplamlar : $yillik_toplam;

$fmtTl = static function ($val): string {
    return number_format((float)$val, 2, ',', '.') . ' ₺';
};

$fmtInv = static function ($val): string {
    return number_format((float)$val, 4, ',', '.');
};

$tGelir    = (float)($tepe_toplamlar['butun_gelir'] ?? 0);
$tGider    = (float)($tepe_toplamlar['butun_gider'] ?? 0);
$tYatirim  = (float)($tepe_toplamlar['butun_yatirim'] ?? 0);
$tTasarruf = (float)($tepe_toplamlar['butun_tasarruf'] ?? ($tGelir - $tGider - $tYatirim));
?>

<div class="card shadow-sm border-0 bg-white">
    <div class="card-header bg-white border-bottom py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="fw-bold small text-dark">Aylık Harcama &amp; Bütçe Raporu</span>
            <span class="badge bg-secondary font-monospace"><?= $aktif_yil ?></span>
            <span class="badge bg-info text-dark font-monospace">Aktif: <?= htmlspecialchars($aktif_donem, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-3 small font-monospace">
            <span>Yıllık Gelir: <strong class="excel-pozitif-tutar"><?= $fmtTl($tGelir) ?></strong></span>
            <span>Yıllık Gider: <strong class="excel-negatif-tutar"><?= $fmtTl($tGider) ?></strong></span>
            <span>Yıllık Yatırım: <strong class="excel-mor-tutar"><?= $fmtInv($tYatirim) ?></strong></span>
            <span>Net Tasarruf: <strong class="<?= $tTasarruf >= 0 ? 'excel-pozitif-tutar' : 'excel-negatif-tutar' ?>"><?= $fmtTl($tTasarruf) ?></strong></span>
        </div>
    </div>

    <div class="card-body p-2">
        <div class="table-responsive">
            <table class="table table-bordered table-sm table-hover align-middle mb-0 excel-table">
                <thead>
                    <tr>
                        <th rowspan="2" class="text-center align-middle bg-light">Dönem</th>
                        <th rowspan="2" class="text-center align-middle bg-light">Ay</th>
                        <th colspan="2" class="text-center excel-ozet-hdr">Devir</th>
                        <th colspan="5" class="text-center excel-gelir-hdr">Gelirler</th>
                        <th colspan="6" class="text-center excel-gider-hdr">Giderler</th>
                        <th colspan="5" class="text-center excel-fatura-hdr">Fatura Kırılımı</th>
                        <th colspan="2" class="text-center excel-ozet-hdr">Yatırım &amp; Net</th>
                    </tr>
                    <tr class="excel-sub-hdr">
                        <th class="text-end">Bakiye</th>
                        <th class="text-end">Yatırım</th>

                        <th class="text-end">Maaş (Ö)</th>
                        <th class="text-end">Maaş (A)</th>
                        <th class="text-end">Mesai</th>
                        <th class="text-end">Ek Gelir</th>
                        <th class="text-end">Faiz</th>

                        <th class="text-end">KK (Ö)</th>
                        <th class="text-end">KK (A)</th>
                        <th class="text-end">Ev Kredi</th>
                        <th class="text-end">Aidat</th>
                        <th class="text-end">Nakit/Harc.</th>
                        <th class="text-end">Fatura Top.</th>

                        <th class="text-end">Elektrik</th>
                        <th class="text-end">Su</th>
                        <th class="text-end">Doğalgaz</th>
                        <th class="text-end">Telefon</th>
                        <th class="text-end">İnternet</th>

                        <th class="text-end">Yatırım</th>
                        <th class="text-end">Net Tasarruf</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($yillik_matris)): ?>
                        <tr>
                            <td colspan="22" class="text-center text-muted py-3">Seçilen yıl için aylık rapor satırı bulunamadı.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($yillik_matris as $row): ?>
                            <?php
                            $pRow       = (string)($row['period'] ?? '');
                            $mName      = (string)($row['month_name'] ?? '');
                            $isActive   = !empty($row['is_active']) || ($pRow === $aktif_donem);
                            $netSavings = (float)($row['net_tasarruf'] ?? 0);
                            ?>
                            <tr class="<?= $isActive ? 'excel-aktif-satir fw-semibold' : '' ?>">
                                <td class="text-center font-monospace">
                                    <a href="?period=<?= urlencode($pRow) ?>" class="text-decoration-none">
                                        <?= htmlspecialchars($pRow, ENT_QUOTES, 'UTF-8') ?>
                                    </a>
                                </td>
                                <td class="text-center"><?= htmlspecialchars($mName, ENT_QUOTES, 'UTF-8') ?></td>

                                <td class="text-end font-monospace"><?= $fmtTl($row['devir_bakiye'] ?? 0) ?></td>
                                <td class="text-end font-monospace"><?= $fmtInv($row['devir_yatirim'] ?? 0) ?></td>

                                <td class="text-end font-monospace excel-pozitif-tutar"><?= $fmtTl($row['maas_o'] ?? 0) ?></td>
                                <td class="text-end font-monospace excel-pozitif-tutar"><?= $fmtTl($row['maas_a'] ?? 0) ?></td>
                                <td class="text-end font-monospace excel-pozitif-tutar"><?= $fmtTl($row['maktu_mesai'] ?? 0) ?></td>
                                <td class="text-end font-monospace excel-pozitif-tutar"><?= $fmtTl($row['ek_gelir'] ?? 0) ?></td>
                                <td class="text-end font-monospace excel-pozitif-tutar"><?= $fmtTl($row['faiz_gelir'] ?? 0) ?></td>

                                <td class="text-end font-monospace excel-negatif-tutar"><?= $fmtTl($row['kredi_karti_o'] ?? 0) ?></td>
                                <td class="text-end font-monospace excel-negatif-tutar"><?= $fmtTl($row['kredi_karti_a'] ?? 0) ?></td>
                                <td class="text-end font-monospace excel-negatif-tutar"><?= $fmtTl($row['ev_kredisi'] ?? 0) ?></td>
                                <td class="text-end font-monospace excel-negatif-tutar"><?= $fmtTl($row['aidat'] ?? 0) ?></td>
                                <td class="text-end font-monospace excel-negatif-tutar"><?= $fmtTl($row['harcama_nakit'] ?? 0) ?></td>
                                <td class="text-end font-monospace excel-fatura-tutar"><?= $fmtTl($row['fatura_nakit'] ?? 0) ?></td>

                                <td class="text-end font-monospace"><?= $fmtTl($row['elektrik'] ?? 0) ?></td>
                                <td class="text-end font-monospace"><?= $fmtTl($row['su'] ?? 0) ?></td>
                                <td class="text-end font-monospace"><?= $fmtTl($row['dogalgaz'] ?? 0) ?></td>
                                <td class="text-end font-monospace"><?= $fmtTl($row['telefon'] ?? 0) ?></td>
                                <td class="text-end font-monospace"><?= $fmtTl($row['internet'] ?? 0) ?></td>

                                <td class="text-end font-monospace excel-mor-tutar"><?= $fmtInv($row['yatirim_tutari'] ?? 0) ?></td>
                                <td class="text-end font-monospace fw-bold <?= $netSavings >= 0 ? 'excel-pozitif-tutar' : 'excel-negatif-tutar' ?>">
                                    <?= $fmtTl($netSavings) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr class="excel-toplam-row fw-bold">
                        <td colspan="2" class="text-center"><?= $aktif_yil ?> Toplam</td>

                        <td class="text-end font-monospace"><?= $fmtTl($yillik_toplam['devir_bakiye'] ?? 0) ?></td>
                        <td class="text-end font-monospace"><?= $fmtInv($yillik_toplam['devir_yatirim'] ?? 0) ?></td>

                        <td class="text-end font-monospace excel-pozitif-tutar"><?= $fmtTl($yillik_toplam['maas_o'] ?? 0) ?></td>
                        <td class="text-end font-monospace excel-pozitif-tutar"><?= $fmtTl($yillik_toplam['maas_a'] ?? 0) ?></td>
                        <td class="text-end font-monospace excel-pozitif-tutar"><?= $fmtTl($yillik_toplam['maktu_mesai'] ?? 0) ?></td>
                        <td class="text-end font-monospace excel-pozitif-tutar"><?= $fmtTl($yillik_toplam['ek_gelir'] ?? 0) ?></td>
                        <td class="text-end font-monospace excel-pozitif-tutar"><?= $fmtTl($yillik_toplam['faiz_gelir'] ?? 0) ?></td>

                        <td class="text-end font-monospace excel-negatif-tutar"><?= $fmtTl($yillik_toplam['kredi_karti_o'] ?? 0) ?></td>
                        <td class="text-end font-monospace excel-negatif-tutar"><?= $fmtTl($yillik_toplam['kredi_karti_a'] ?? 0) ?></td>
                        <td class="text-end font-monospace excel-negatif-tutar"><?= $fmtTl($yillik_toplam['ev_kredisi'] ?? 0) ?></td>
                        <td class="text-end font-monospace excel-negatif-tutar"><?= $fmtTl($yillik_toplam['aidat'] ?? 0) ?></td>
                        <td class="text-end font-monospace excel-negatif-tutar"><?= $fmtTl($yillik_toplam['harcama_nakit'] ?? 0) ?></td>
                        <td class="text-end font-monospace excel-fatura-tutar"><?= $fmtTl($yillik_toplam['fatura_nakit'] ?? 0) ?></td>

                        <td class="text-end font-monospace"><?= $fmtTl($yillik_toplam['elektrik'] ?? 0) ?></td>
                        <td class="text-end font-monospace"><?= $fmtTl($yillik_toplam['su'] ?? 0) ?></td>
                        <td class="text-end font-monospace"><?= $fmtTl($yillik_toplam['dogalgaz'] ?? 0) ?></td>
                        <td class="text-end font-monospace"><?= $fmtTl($yillik_toplam['telefon'] ?? 0) ?></td>
                        <td class="text-end font-monospace"><?= $fmtTl($yillik_toplam['internet'] ?? 0) ?></td>

                        <td class="text-end font-monospace excel-mor-tutar"><?= $fmtInv($yillik_toplam['yatirim_tutari'] ?? 0) ?></td>
                        <td class="text-end font-monospace <?= $tTasarruf >= 0 ? 'excel-pozitif-tutar' : 'excel-negatif-tutar' ?>">
                            <?= $fmtTl($tTasarruf) ?>
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>