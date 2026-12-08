<?php
namespace App\Models;

use System\Core\Model;
use PDO;

class Budget extends Model
{
    /** @var array|null */
    protected $reportColumnsCache = null;

    public function getAvailableYears()
    {
        $sql = "SELECT DISTINCT LEFT(period, 4) AS yil
                FROM budget_flows
                WHERE CHAR_LENGTH(period) >= 4
                UNION
                SELECT DISTINCT LEFT(donem, 4) AS yil
                FROM operation_logs
                WHERE CHAR_LENGTH(donem) >= 4
                UNION
                SELECT DISTINCT LEFT(period, 4) AS yil
                FROM monthly_reports
                WHERE CHAR_LENGTH(period) >= 4";
        $stmt = $this->db()->query($sql);
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];

        $years = [];
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $y = (int)$r;
                if ($y > 2000) {
                    $years[$y] = $y;
                }
            }
        }
        $currentYear = (int)date('Y');
        $years[$currentYear] = $currentYear;
        krsort($years);
        return array_values($years);
    }

    public function getMonthNames()
    {
        return [
            1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan',
            5 => 'Mayıs', 6 => 'Haziran', 7 => 'Temmuz', 8 => 'Ağustos',
            9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık',
        ];
    }

    public function getPoolAccounts()
    {
        $stmt = $this->db()->query(
            "SELECT * FROM accounts WHERE is_active = 1 ORDER BY id ASC"
        );
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public function getAllAccounts()
    {
        $stmt = $this->db()->query("SELECT * FROM accounts ORDER BY account_name ASC");
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public function getFlowsByPeriod($period)
    {
        $period = trim((string)$period);
        $stmt = $this->db()->prepare(
            "SELECT * FROM budget_flows WHERE period = :period ORDER BY is_fixed DESC, id ASC"
        );
        $stmt->execute(['period' => $period]);
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public function updateAmount($id, $period, $amount)
    {
        $stmt = $this->db()->prepare(
            "UPDATE budget_flows SET amount = :amount WHERE id = :id AND period = :period"
        );
        return $stmt->execute([
            'amount' => (float)$amount,
            'id'     => (int)$id,
            'period' => (string)$period,
        ]);
    }

    protected function getMonthlyReportColumns()
    {
        if (is_array($this->reportColumnsCache)) {
            return $this->reportColumnsCache;
        }
        try {
            $stmt = $this->db()->query("SHOW COLUMNS FROM `monthly_reports`");
            $cols = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
            $this->reportColumnsCache = is_array($cols) ? $cols : [];
        } catch (\Throwable $e) {
            $this->reportColumnsCache = [];
        }
        return $this->reportColumnsCache;
    }

    protected function ensureMonthlyReportRow(PDO $db, $period)
    {
        $period = trim((string)$period);
        if (!preg_match('/^\d{4}-\d{2}$/', $period)) {
            return;
        }
        $stmt = $db->prepare("SELECT COUNT(*) FROM `monthly_reports` WHERE `period` = :p");
        $stmt->execute(['p' => $period]);
        if ((int)$stmt->fetchColumn() === 0) {
            $ins = $db->prepare("INSERT IGNORE INTO `monthly_reports` (`period`) VALUES (:p)");
            $ins->execute(['p' => $period]);
        }
    }

    protected function isBillColumn($column)
    {
        return in_array((string)$column, ['elektrik', 'su', 'dogalgaz', 'telefon', 'internet'], true);
    }

    protected function resolveReportColumn($direction, $sysKey, $title, $accountCode = '')
    {
        $key   = strtolower(trim((string)$sysKey));
        $label = mb_strtolower(trim((string)$title), 'UTF-8');
        $acc   = strtolower(trim((string)$accountCode));

        // Nergiz Cep istisnası: harcama tablosuna / rapora işlenmez
        if ($key === 'nergiz_cep' || strpos($label, 'nergiz cep') !== false || strpos($label, 'nergiz') !== false) {
            return null;
        }

        if ($direction === 'income') {
            if ($key === 'ozge_maas' || strpos($label, 'özge') !== false || strpos($label, 'ozge') !== false) {
                return 'maas_o';
            }
            if ($key === 'armagan_maas' || strpos($label, 'armağan') !== false || strpos($label, 'armagan') !== false) {
                return 'maas_a';
            }
            if ($key === 'maktu_mesai' || strpos($label, 'mesai') !== false) {
                return 'maktu_mesai';
            }
            return 'ek_gelir';
        }

        // Fatura kalemleri kendi sütunlarına işlenir
        if ($key === 'elektrik' || strpos($label, 'elektrik') !== false) {
            return 'elektrik';
        }
        if ($key === 'su' || (strpos($label, 'su') !== false && strpos($label, 'damacana') === false)) {
            return 'su';
        }
        if ($key === 'dogalgaz' || strpos($label, 'doğalgaz') !== false || strpos($label, 'dogalgaz') !== false || strpos($label, 'gaz') !== false) {
            return 'dogalgaz';
        }
        if ($key === 'telefon' || strpos($label, 'telefon') !== false) {
            return 'telefon';
        }
        if ($key === 'internet' || strpos($label, 'internet') !== false) {
            return 'internet';
        }
        if ($key === 'fatura' || strpos($label, 'fatura') !== false) {
            return 'fatura_nakit';
        }

        // Kredi / Aidat
        if ($key === 'ev_kredisi' || strpos($label, 'ev kred') !== false || strpos($label, 'kredi') !== false) {
            return 'ev_kredisi';
        }
        if ($key === 'aidat' || strpos($label, 'aidat') !== false) {
            return 'aidat';
        }

        // Kredi Kartı: İşbank KK -> kredi_karti_a, Vakıfbank KK -> kredi_karti_o
        if (strpos($key, 'kk') !== false || strpos($label, ' kk') !== false || strpos($label, 'kredi kart') !== false) {
            if (strpos($acc, 'vakif') !== false || strpos($key, 'vakif') !== false || strpos($label, 'vakıf') !== false || strpos($label, 'vakif') !== false) {
                return 'kredi_karti_o';
            }
            if (strpos($acc, 'isbank') !== false || strpos($key, 'isbank') !== false || strpos($label, 'iş') !== false || strpos($label, 'is') !== false) {
                return 'kredi_karti_a';
            }
            return 'kredi_karti_a';
        }

        return 'harcama_nakit';
    }

    protected function syncBillTotalForPeriod(PDO $db, $period)
    {
        $cols = $this->getMonthlyReportColumns();
        if (!in_array('fatura_nakit', $cols, true)) {
            return;
        }
        $billParts = [];
        foreach (['elektrik', 'su', 'dogalgaz', 'telefon', 'internet'] as $bCol) {
            if (in_array($bCol, $cols, true)) {
                $billParts[] = "COALESCE(`{$bCol}`, 0)";
            }
        }
        if (empty($billParts)) {
            return;
        }
        $expr = implode(' + ', $billParts);
        $stmt = $db->prepare("UPDATE `monthly_reports` SET `fatura_nakit` = ({$expr}) WHERE `period` = :period");
        $stmt->execute(['period' => $period]);
    }

    protected function addToMonthlyReport(PDO $db, $period, $column, $deltaAmount)
    {
        $period = trim((string)$period);
        $delta  = (float)$deltaAmount;
        if ($column === null || $column === '' || abs($delta) < 0.0001 || !preg_match('/^\d{4}-\d{2}$/', $period)) {
            return;
        }

        $cols = $this->getMonthlyReportColumns();
        if (!empty($cols) && !in_array($column, $cols, true)) {
            if (in_array('harcama_nakit', $cols, true)) {
                $column = 'harcama_nakit';
            } else {
                return;
            }
        }

        $this->ensureMonthlyReportRow($db, $period);
        $sql = "UPDATE `monthly_reports`
                SET `{$column}` = COALESCE(`{$column}`, 0) + :delta
                WHERE `period` = :period";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            'delta'  => $delta,
            'period' => $period,
        ]);

        if ($this->isBillColumn($column)) {
            $this->syncBillTotalForPeriod($db, $period);
        }
    }

    protected function isOzgeSalaryItem(array $item)
    {
        $key   = strtolower(trim((string)($item['sys_key'] ?? '')));
        $title = mb_strtolower(trim((string)($item['title'] ?? '')), 'UTF-8');
        return ($key === 'ozge_maas' || strpos($title, 'özge') !== false || strpos($title, 'ozge') !== false);
    }

    protected function isNergizItem(array $item)
    {
        $key   = strtolower(trim((string)($item['sys_key'] ?? '')));
        $title = mb_strtolower(trim((string)($item['title'] ?? '')), 'UTF-8');
        return ($key === 'nergiz_cep' || strpos($title, 'nergiz cep') !== false || strpos($title, 'nergiz') !== false);
    }

    /**
     * Yalnızca kalem ekler; tutar ne hesaba ne aylık rapora işlenir.
     * Hesaba ve aylık rapora işleme EFT / ÖDE (settleItem) ile yapılır.
     */
    public function addVariableItem($period, $direction, $title, $amount, $accountCode)
    {
        $period      = trim((string)$period);
        $direction   = ($direction === 'income') ? 'income' : 'expense';
        $title       = trim((string)$title);
        $amount      = (float)$amount;
        $accountCode = trim((string)$accountCode);

        $db = $this->db();
        $db->beginTransaction();

        try {
            $stmt = $db->prepare(
                "INSERT INTO budget_flows (period, title, direction, amount, is_fixed, is_locked, account_code, created_at)
                 VALUES (:period, :title, :direction, :amount, 0, 0, :account_code, NOW())"
            );
            $stmt->execute([
                'period'       => $period,
                'title'        => $title,
                'direction'    => $direction,
                'amount'       => $amount,
                'account_code' => $accountCode !== '' ? $accountCode : null,
            ]);
            $newId = (int)$db->lastInsertId();

            $action = ($direction === 'income') ? 'add_variable_income' : 'add_variable_expense';
            $this->insertLog($period, $direction, "{$title} (Kalem Eklendi - Beklemede)", $amount, $accountCode, $action);

            $db->commit();
            return $newId;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public function deleteVariableItem($id, $period)
    {
        $stmt = $this->db()->prepare(
            "DELETE FROM budget_flows WHERE id = :id AND period = :period AND is_fixed = 0 AND is_locked = 0"
        );
        return $stmt->execute([
            'id'     => (int)$id,
            'period' => (string)$period,
        ]);
    }

    public function settleItem($id, $period, $amount = null, array $extra = [])
    {
        $period = trim((string)$period);
        $db = $this->db();
        $db->beginTransaction();

        try {
            $stmt = $db->prepare("SELECT * FROM budget_flows WHERE id = :id AND period = :period LIMIT 1 FOR UPDATE");
            $stmt->execute(['id' => (int)$id, 'period' => $period]);
            $item = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$item || (int)($item['is_locked'] ?? 0) === 1) {
                $db->rollBack();
                return ['ok' => false, 'type' => 'warning', 'message' => 'Kalem bulunamadı veya zaten işlenmiş.'];
            }

            $finalAmount = ($amount !== null) ? (float)$amount : (float)($item['amount'] ?? 0);
            $direction   = (string)($item['direction'] ?? 'expense');
            $accCode     = trim((string)($item['account_code'] ?? ''));
            $title       = (string)($item['title'] ?? '');
            $sysKey      = (string)($item['sys_key'] ?? '');
            $isNergiz    = $this->isNergizItem($item);

            if ($direction === 'expense' && !$isNergiz && $accCode !== '' && $finalAmount > 0) {
                $balStmt = $db->prepare("SELECT try_balance FROM accounts WHERE account_code = :code LIMIT 1 FOR UPDATE");
                $balStmt->execute(['code' => $accCode]);
                $currentBal = (float)$balStmt->fetchColumn();
                if (($currentBal + 0.0001) < $finalAmount) {
                    $db->rollBack();
                    $this->insertLog($period, 'expense', "Yetersiz Bakiye: {$title}", $finalAmount, $accCode, 'insufficient_balance');
                    return [
                        'ok'      => false,
                        'type'    => 'warning',
                        'message' => "{$title} için {$accCode} hesabında bakiye yetersiz (Mevcut: " . number_format($currentBal, 2, ',', '.') . " ₺).",
                    ];
                }
            }

            $upd = $db->prepare("UPDATE budget_flows SET amount = :amount, is_locked = 1, settled_at = NOW() WHERE id = :id");
            $upd->execute(['amount' => $finalAmount, 'id' => (int)$id]);

            // Özge Maaş EFT bölünmesi: faizTutarInput kadar isbank_o, kalan isbank_a
            if ($direction === 'income' && $this->isOzgeSalaryItem($item)) {
                $splitToO = isset($extra['faiz_tutar']) ? max(0.0, (float)$extra['faiz_tutar']) : 53200.0;
                if ($splitToO > $finalAmount) {
                    $splitToO = $finalAmount;
                }
                $remainderToA = max(0.0, round($finalAmount - $splitToO, 2));

                if ($splitToO > 0) {
                    $accO = $db->prepare("UPDATE accounts SET try_balance = try_balance + :amt WHERE account_code = 'isbank_o'");
                    $accO->execute(['amt' => $splitToO]);
                    $this->insertLog($period, 'income', "{$title} (İşbank Ö Payı)", $splitToO, 'isbank_o', 'settle_ozge_o');
                }

                if ($remainderToA > 0) {
                    $accA = $db->prepare("UPDATE accounts SET try_balance = try_balance + :amt WHERE account_code = 'isbank_a'");
                    $accA->execute(['amt' => $remainderToA]);
                    $this->insertLog($period, 'income', "{$title} (İşbank A Kalan)", $remainderToA, 'isbank_a', 'settle_ozge_a');
                }
            } elseif (!$isNergiz && $accCode !== '' && abs($finalAmount) >= 0.0001) {
                $delta = ($direction === 'income') ? $finalAmount : -$finalAmount;
                $accStmt = $db->prepare("UPDATE accounts SET try_balance = try_balance + :delta WHERE account_code = :code");
                $accStmt->execute(['delta' => $delta, 'code' => $accCode]);
                $logAction = ($direction === 'income') ? 'settle_income' : 'settle_expense';
                $this->insertLog($period, $direction, $title, $finalAmount, $accCode, $logAction);
            } elseif ($isNergiz) {
                $this->insertLog($period, 'expense', "{$title} (Kasa/Rapor Dışı)", $finalAmount, $accCode, 'settle_nergiz');
            }

            $reportCol = $this->resolveReportColumn($direction, $sysKey, $title, $accCode);
            if ($reportCol !== null) {
                $this->addToMonthlyReport($db, $period, $reportCol, $finalAmount);
            }

            $db->commit();
            return [
                'ok'      => true,
                'type'    => 'success',
                'message' => "{$title} işlendi ve aylık rapora kaydedildi.",
            ];
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public function transferBalanceCarryover($period, $accountCode, $amount)
    {
        $period      = trim((string)$period);
        $accountCode = trim((string)$accountCode);
        $amount      = (float)$amount;

        if ($accountCode === '' || abs($amount) < 0.0001) {
            return ['ok' => false, 'type' => 'warning', 'message' => 'Geçersiz hesap veya tutar.'];
        }

        $db = $this->db();
        $db->beginTransaction();

        try {
            $accStmt = $db->prepare("UPDATE accounts SET try_balance = try_balance + :amt WHERE account_code = :code");
            $accStmt->execute(['amt' => $amount, 'code' => $accountCode]);

            $type = ($amount >= 0) ? 'transfer' : 'expense';
            $this->insertLog($period, $type, "Bakiye Devret ({$accountCode})", $amount, $accountCode, 'balance_carryover');

            $db->commit();
            return [
                'ok'      => true,
                'type'    => 'success',
                'message' => "Bakiye devri {$accountCode} hesabına işlendi (harcama raporuna eklenmedi).",
            ];
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public function applyInterestCalculation($period, $ratePct, $days, $principalAmount)
    {
        $period          = trim((string)$period);
        $ratePct         = max(0.0, (float)$ratePct);
        $days            = max(0, (int)$days);
        $principalAmount = max(0.0, (float)$principalAmount);

        $interestEarned = round(($principalAmount * $ratePct * $days) / 36500.0, 2);

        if ($interestEarned > 0.0) {
            $db = $this->db();
            $db->beginTransaction();
            try {
                $accUpd = $db->prepare("UPDATE accounts SET nema_balance = nema_balance + :nema WHERE account_code = 'isbank_o'");
                $accUpd->execute(['nema' => $interestEarned]);

                $this->addToMonthlyReport($db, $period, 'faiz_gelir', $interestEarned);
                $this->insertLog(
                    $period,
                    'income',
                    "Faiz Hesaplandı ({$days} gün, %{$ratePct})",
                    $interestEarned,
                    'isbank_o',
                    'interest_calc'
                );
                $db->commit();
            } catch (\Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        }

        return [
            'ok'              => true,
            'type'            => 'success',
            'interest_earned' => $interestEarned,
            'message'         => 'Faiz parametreleri güncellendi. Hesaplanan nema: ' . number_format($interestEarned, 2, ',', '.') . ' ₺',
        ];
    }

    public function adjustDamacana($id, $period, $direction, $unitPrice)
    {
        $period    = trim((string)$period);
        $unitPrice = $unitPrice > 0 ? (float)$unitPrice : 140.0;
        $db = $this->db();
        $db->beginTransaction();

        try {
            $stmt = $db->prepare("SELECT * FROM budget_flows WHERE id = :id AND period = :period LIMIT 1 FOR UPDATE");
            $stmt->execute(['id' => (int)$id, 'period' => $period]);
            $item = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$item) {
                $db->rollBack();
                return ['ok' => false, 'type' => 'warning', 'message' => 'Damacana kalemi bulunamadı.'];
            }

            $currentAmount = (float)($item['amount'] ?? 0);
            $accCode       = trim((string)($item['account_code'] ?? 'nakit'));
            if ($accCode === '') {
                $accCode = 'nakit';
            }

            if ($direction === '-1') {
                if (($currentAmount + 0.0001) < $unitPrice) {
                    $db->rollBack();
                    return ['ok' => false, 'type' => 'warning', 'message' => 'Damacana bütçesi yetersiz.'];
                }
                $balStmt = $db->prepare("SELECT try_balance FROM accounts WHERE account_code = :code LIMIT 1 FOR UPDATE");
                $balStmt->execute(['code' => $accCode]);
                $curBal = (float)$balStmt->fetchColumn();
                if (($curBal + 0.0001) < $unitPrice) {
                    $db->rollBack();
                    return ['ok' => false, 'type' => 'warning', 'message' => 'Nakit bakiyesi yetersiz.'];
                }

                $newAmount = max(0.0, round($currentAmount - $unitPrice, 2));
                $upd = $db->prepare("UPDATE budget_flows SET amount = :amount WHERE id = :id");
                $upd->execute(['amount' => $newAmount, 'id' => (int)$id]);

                $accStmt = $db->prepare("UPDATE accounts SET try_balance = try_balance - :amt WHERE account_code = :code");
                $accStmt->execute(['amt' => $unitPrice, 'code' => $accCode]);

                $this->addToMonthlyReport($db, $period, 'harcama_nakit', $unitPrice);
                $this->insertLog($period, 'expense', 'Damacana Su (-1)', $unitPrice, $accCode, 'damacana_minus');
                $msg = 'Damacana (-1) işlendi; bütçe ve nakit kasası ' . number_format($unitPrice, 2, ',', '.') . ' ₺ azaldı, nakit harcama arttı.';
            } else {
                $newAmount = round($currentAmount + $unitPrice, 2);
                $upd = $db->prepare("UPDATE budget_flows SET amount = :amount WHERE id = :id");
                $upd->execute(['amount' => $newAmount, 'id' => (int)$id]);

                $this->insertLog($period, 'expense', 'Damacana Su (+1 Bütçe)', $unitPrice, $accCode, 'damacana_plus');
                $msg = 'Damacana bütçesi ' . number_format($unitPrice, 2, ',', '.') . ' ₺ artırıldı.';
            }

            $db->commit();
            return ['ok' => true, 'type' => 'success', 'message' => $msg];
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public function insertLog($period, $type, $title, $amount, $accountCode = '', $action = 'info')
    {
        $stmt = $this->db()->prepare(
            "INSERT INTO operation_logs (donem, islem_tipi, aciklama, tutar, hesap_kodu, aksiyon, created_at)
             VALUES (:donem, :tip, :aciklama, :tutar, :hesap, :aksiyon, NOW())"
        );
        $stmt->execute([
            'donem'    => (string)$period,
            'tip'      => (string)$type,
            'aciklama' => (string)$title,
            'tutar'    => (float)$amount,
            'hesap'    => (string)$accountCode,
            'aksiyon'  => (string)$action,
        ]);
    }

    public function getOperationLogs($period = null)
    {
        if ($period !== null && $period !== '') {
            $stmt = $this->db()->prepare("SELECT * FROM operation_logs WHERE donem = :donem ORDER BY id DESC");
            $stmt->execute(['donem' => (string)$period]);
            return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        }
        $stmt = $this->db()->query("SELECT * FROM operation_logs ORDER BY id DESC LIMIT 200");
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    protected function clearPeriodReportsAndLogs(array $periods)
    {
        $db = $this->db();
        $cleanPeriods = [];
        foreach ($periods as $p) {
            $p = trim((string)$p);
            if ($p !== '' && !in_array($p, $cleanPeriods, true)) {
                $cleanPeriods[] = $p;
            }
        }
        if (empty($cleanPeriods)) {
            return;
        }

        $cols = $this->getMonthlyReportColumns();
        $resetExprs = [];
        foreach ($cols as $col) {
            if (in_array($col, ['id', 'period', 'is_archived', 'notes', 'created_at', 'updated_at'], true)) {
                continue;
            }
            $resetExprs[] = "`{$col}` = 0";
        }

        foreach ($cleanPeriods as $p) {
            $delLogs = $db->prepare("DELETE FROM `operation_logs` WHERE `donem` = :p");
            $delLogs->execute(['p' => $p]);

            if (!empty($resetExprs)) {
                $updRep = $db->prepare(
                    "UPDATE `monthly_reports` SET " . implode(', ', $resetExprs) . " WHERE `period` = :p"
                );
                $updRep->execute(['p' => $p]);
            }
        }
    }

    protected function applySnapshot(array $snap)
    {
        $db = $this->db();
        $period = isset($snap['period']) ? trim((string)$snap['period']) : '';

        if (!empty($snap['accounts']) && is_array($snap['accounts'])) {
            foreach ($snap['accounts'] as $acc) {
                if (empty($acc['account_code'])) {
                    continue;
                }
                $accUpd = $db->prepare(
                    "UPDATE `accounts`
                     SET `try_balance` = :try_balance,
                         `nema_balance` = :nema_balance,
                         `blocked_balance` = :blocked_balance
                     WHERE `account_code` = :code"
                );
                $accUpd->execute([
                    'try_balance'     => isset($acc['try_balance']) ? (float)$acc['try_balance'] : 0.0,
                    'nema_balance'    => isset($acc['nema_balance']) ? (float)$acc['nema_balance'] : 0.0,
                    'blocked_balance' => isset($acc['blocked_balance']) ? (float)$acc['blocked_balance'] : 0.0,
                    'code'            => (string)$acc['account_code'],
                ]);
            }
        }

        if ($period !== '' && isset($snap['flows']) && is_array($snap['flows'])) {
            $db->prepare("DELETE FROM `budget_flows` WHERE `period` = :p")->execute(['p' => $period]);
            $ins = $db->prepare(
                "INSERT INTO `budget_flows`
                 (`period`, `sys_key`, `title`, `direction`, `amount`, `is_fixed`, `is_locked`, `account_code`, `settled_at`, `created_at`)
                 VALUES
                 (:period, :sys_key, :title, :direction, :amount, :is_fixed, :is_locked, :account_code, :settled_at, NOW())"
            );
            foreach ($snap['flows'] as $f) {
                if (!is_array($f)) {
                    continue;
                }
                $ins->execute([
                    'period'       => $period,
                    'sys_key'      => isset($f['sys_key']) ? $f['sys_key'] : null,
                    'title'        => isset($f['title']) ? (string)$f['title'] : '',
                    'direction'    => ((isset($f['direction']) ? $f['direction'] : 'expense') === 'income') ? 'income' : 'expense',
                    'amount'       => isset($f['amount']) ? (float)$f['amount'] : 0.0,
                    'is_fixed'     => !empty($f['is_fixed']) ? 1 : 0,
                    'is_locked'    => !empty($f['is_locked']) ? 1 : 0,
                    'account_code' => isset($f['account_code']) ? $f['account_code'] : null,
                    'settled_at'   => isset($f['settled_at']) ? $f['settled_at'] : null,
                ]);
            }
        }
    }

    public function resetPeriod($period)
    {
        $period = trim((string)$period);
        if ($period === '') {
            return;
        }

        $db = $this->db();
        $db->beginTransaction();

        try {
            $this->clearPeriodReportsAndLogs([$period]);

            $stmt = $db->prepare(
                "SELECT `snapshot_json` FROM `budget_period_logs`
                 WHERE `period` IN (:p_plain, :p_init)
                 ORDER BY `id` ASC LIMIT 1"
            );
            $stmt->execute([
                'p_plain' => $period,
                'p_init'  => $period . '#init',
            ]);
            $raw = $stmt->fetchColumn();

            if ($raw) {
                $snap = json_decode((string)$raw, true);
                if (is_array($snap) && !empty($snap['accounts']) && is_array($snap['accounts'])) {
                    foreach ($snap['accounts'] as $acc) {
                        if (empty($acc['account_code'])) {
                            continue;
                        }
                        $accUpd = $db->prepare(
                            "UPDATE `accounts`
                             SET `try_balance` = :try_balance,
                                 `nema_balance` = :nema_balance,
                                 `blocked_balance` = :blocked_balance
                             WHERE `account_code` = :code"
                        );
                        $accUpd->execute([
                            'try_balance'     => isset($acc['try_balance']) ? (float)$acc['try_balance'] : 0.0,
                            'nema_balance'    => isset($acc['nema_balance']) ? (float)$acc['nema_balance'] : 0.0,
                            'blocked_balance' => isset($acc['blocked_balance']) ? (float)$acc['blocked_balance'] : 0.0,
                            'code'            => (string)$acc['account_code'],
                        ]);
                    }
                }
            }

            $db->prepare("DELETE FROM `budget_flows` WHERE `period` = :period")->execute(['period' => $period]);

            $tplStmt = $db->query(
                "SELECT `sys_key`, `title`, `direction`, `default_amount`, `account_code`
                 FROM `budget_flow_templates`
                 WHERE `is_active` = 1
                 ORDER BY `sort_order` ASC, `id` ASC"
            );
            $templates = $tplStmt ? $tplStmt->fetchAll(PDO::FETCH_ASSOC) : [];

            if (!empty($templates)) {
                $ins = $db->prepare(
                    "INSERT INTO `budget_flows`
                     (`period`, `sys_key`, `title`, `direction`, `amount`, `is_fixed`, `is_locked`, `account_code`, `settled_at`, `created_at`)
                     VALUES
                     (:period, :sys_key, :title, :direction, :amount, 1, 0, :account_code, NULL, NOW())"
                );
                foreach ($templates as $tpl) {
                    $ins->execute([
                        'period'       => $period,
                        'sys_key'      => isset($tpl['sys_key']) ? $tpl['sys_key'] : null,
                        'title'        => isset($tpl['title']) ? (string)$tpl['title'] : '',
                        'direction'    => ((isset($tpl['direction']) ? $tpl['direction'] : 'expense') === 'income') ? 'income' : 'expense',
                        'amount'       => isset($tpl['default_amount']) ? (float)$tpl['default_amount'] : 0.0,
                        'account_code' => isset($tpl['account_code']) ? $tpl['account_code'] : null,
                    ]);
                }
            }

            $this->clearPeriodReportsAndLogs([$period]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public function undoRollover($period)
    {
        $period = trim((string)$period);
        $db = $this->db();
        $db->beginTransaction();

        try {
            $dt = \DateTime::createFromFormat('Y-m', $period);
            if (!$dt) {
                $dt = new \DateTime();
            }
            $prevDt = clone $dt;
            $prevDt->modify('-1 month');
            $prevPeriod = $prevDt->format('Y-m');

            $stmt = $db->prepare(
                "SELECT `id`, `period`, `snapshot_json`
                 FROM `budget_period_logs`
                 WHERE `period` = :p OR `period` LIKE :pat
                 ORDER BY `id` DESC
                 LIMIT 1"
            );
            $stmt->execute([
                'p'   => $prevPeriod,
                'pat' => $prevPeriod . '#%',
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            $snap = ($row && !empty($row['snapshot_json'])) ? json_decode((string)$row['snapshot_json'], true) : null;
            $targetPeriod = (is_array($snap) && !empty($snap['period'])) ? (string)$snap['period'] : $prevPeriod;

            $targetDt = \DateTime::createFromFormat('Y-m', $targetPeriod) ?: clone $prevDt;
            $rolledToDt = clone $targetDt;
            $rolledToDt->modify('+1 month');
            $rolledToPeriod = $rolledToDt->format('Y-m');

            $this->clearPeriodReportsAndLogs([$targetPeriod, $rolledToPeriod, $period]);
            $db->prepare("DELETE FROM `budget_flows` WHERE `period` = :next_p")->execute(['next_p' => $rolledToPeriod]);
            $db->prepare("DELETE FROM `monthly_reports` WHERE `period` = :next_p")->execute(['next_p' => $rolledToPeriod]);

            if (is_array($snap)) {
                $snap['report'] = ['period' => $targetPeriod];
                $this->applySnapshot($snap);
                $this->clearPeriodReportsAndLogs([$targetPeriod, $rolledToPeriod, $period]);
            }

            $db->commit();
            return [
                'ok'              => true,
                'restored_period' => $targetPeriod,
            ];
        } catch (\Throwable $e) {
            $db->rollBack();
            return ['ok' => false, 'error' => 'Geri alma hatası: ' . $e->getMessage()];
        }
    }

    public function rolloverPeriod($period)
    {
        $period = trim((string)$period);
        if (!preg_match('/^\d{4}-\d{2}$/', $period)) {
            $period = date('Y-m');
        }

        $db = $this->db();
        $db->beginTransaction();

        try {
            $dt = \DateTime::createFromFormat('Y-m', $period) ?: new \DateTime();
            $nextDt = clone $dt;
            $nextDt->modify('+1 month');
            $nextPeriod = $nextDt->format('Y-m');

            $flowsStmt = $db->prepare("SELECT * FROM `budget_flows` WHERE `period` = :p ORDER BY `id` ASC");
            $flowsStmt->execute(['p' => $period]);
            $flows = $flowsStmt->fetchAll(PDO::FETCH_ASSOC);

            $accStmt = $db->query("SELECT * FROM `accounts` ORDER BY `id` ASC");
            $accounts = $accStmt ? $accStmt->fetchAll(PDO::FETCH_ASSOC) : [];

            $snapshot = [
                'period'   => $period,
                'flows'    => $flows,
                'accounts' => $accounts,
            ];

            $insSnap = $db->prepare(
                "INSERT INTO `budget_period_logs` (`period`, `action`, `snapshot_json`, `created_at`)
                 VALUES (:period, 'rollover', :snap, NOW())"
            );
            $insSnap->execute([
                'period' => $period . '#' . date('His'),
                'snap'   => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
            ]);

            $existsNext = $db->prepare("SELECT COUNT(*) FROM `budget_flows` WHERE `period` = :np");
            $existsNext->execute(['np' => $nextPeriod]);
            if ((int)$existsNext->fetchColumn() === 0) {
                $this->resetPeriod($nextPeriod);
            }

            $this->insertLog($period, 'transfer', "Dönem devredildi ({$period} -> {$nextPeriod})", 0.0, '', 'rollover_period');

            $db->commit();
            return [
                'ok'          => true,
                'next_period' => $nextPeriod,
            ];
        } catch (\Throwable $e) {
            $db->rollBack();
            return ['ok' => false, 'next_period' => $period, 'error' => $e->getMessage()];
        }
    }

    public function buildAnnualMatrix($year, $activePeriod)
    {
        $year = (int)$year;
        $activePeriod = (string)$activePeriod;
        $months = $this->getMonthNames();
        $stmt = $this->db()->prepare("SELECT * FROM monthly_reports WHERE period LIKE :yr ORDER BY period ASC");
        $stmt->execute(['yr' => $year . '-%']);
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        $byPeriod = [];
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $byPeriod[(string)$r['period']] = $r;
            }
        }

        $matrix = [];
        $totals = [
            'devir_bakiye' => 0.0, 'devir_yatirim' => 0.0,
            'salary_primary' => 0.0, 'salary_secondary' => 0.0, 'overtime_pay' => 0.0,
            'extra_income' => 0.0, 'interest_income' => 0.0, 'investment_amount' => 0.0,
            'card_expenses' => 0.0, 'loan_payment' => 0.0, 'dues_amount' => 0.0,
            'cash_expenses' => 0.0, 'bills_amount' => 0.0, 'net_savings' => 0.0,
            'maas_o' => 0.0, 'maas_a' => 0.0, 'maktu_mesai' => 0.0, 'ek_gelir' => 0.0,
            'faiz_gelir' => 0.0, 'yatirim_tutari' => 0.0, 'kredi_karti_o' => 0.0,
            'kredi_karti_a' => 0.0, 'ev_kredisi' => 0.0, 'aidat' => 0.0,
            'harcama_nakit' => 0.0, 'fatura_nakit' => 0.0, 'elektrik' => 0.0,
            'su' => 0.0, 'dogalgaz' => 0.0, 'telefon' => 0.0, 'internet' => 0.0,
            'net_tasarruf' => 0.0, 'butun_gelir' => 0.0, 'butun_gider' => 0.0,
            'butun_yatirim' => 0.0, 'butun_tasarruf' => 0.0,
        ];

        for ($m = 1; $m <= 12; $m++) {
            $p = sprintf('%04d-%02d', $year, $m);
            $r = $byPeriod[$p] ?? [];

            $devBak = (float)($r['devir_bakiye'] ?? 0);
            $devYat = (float)($r['devir_yatirim'] ?? 0);

            $s1   = (float)($r['maas_o'] ?? 0);
            $s2   = (float)($r['maas_a'] ?? 0);
            $ot   = (float)($r['maktu_mesai'] ?? 0);
            $ext  = (float)($r['ek_gelir'] ?? 0);
            $intr = (float)($r['faiz_gelir'] ?? 0);
            $inv  = (float)($r['yatirim_tutari'] ?? 0);

            $kkO  = (float)($r['kredi_karti_o'] ?? 0);
            $kkA  = (float)($r['kredi_karti_a'] ?? 0);
            $card = $kkO + $kkA;
            $loan = (float)($r['ev_kredisi'] ?? 0);
            $dues = (float)($r['aidat'] ?? 0);
            $cash = (float)($r['harcama_nakit'] ?? 0);

            $elk  = (float)($r['elektrik'] ?? 0);
            $su   = (float)($r['su'] ?? 0);
            $gaz  = (float)($r['dogalgaz'] ?? 0);
            $tel  = (float)($r['telefon'] ?? 0);
            $net  = (float)($r['internet'] ?? 0);
            $bill = $elk + $su + $gaz + $tel + $net;

            $totalIncome  = $s1 + $s2 + $ot + $ext + $intr;
            $totalExpense = $card + $loan + $dues + $cash + $bill;
            $netSavings   = $totalIncome - $totalExpense - $inv;

            $matrix[$m] = [
                'period'            => $p,
                'month_name'        => $months[$m],
                'is_active'         => ($p === $activePeriod),
                'devir_bakiye'      => $devBak,
                'devir_yatirim'     => $devYat,
                'salary_primary'    => $s1,
                'salary_secondary'  => $s2,
                'overtime_pay'      => $ot,
                'extra_income'      => $ext,
                'interest_income'   => $intr,
                'investment_amount' => $inv,
                'card_expenses'     => $card,
                'loan_payment'      => $loan,
                'dues_amount'       => $dues,
                'cash_expenses'     => $cash,
                'bills_amount'      => $bill,
                'net_savings'       => $netSavings,
                'net_tasarruf'      => $netSavings,
                'maas_o'            => $s1,
                'maas_a'            => $s2,
                'maktu_mesai'       => $ot,
                'ek_gelir'          => $ext,
                'faiz_gelir'        => $intr,
                'yatirim_tutari'    => $inv,
                'kredi_karti_o'     => $kkO,
                'kredi_karti_a'     => $kkA,
                'ev_kredisi'        => $loan,
                'aidat'             => $dues,
                'harcama_nakit'     => $cash,
                'fatura_nakit'      => $bill,
                'elektrik'          => $elk,
                'su'                => $su,
                'dogalgaz'          => $gaz,
                'telefon'           => $tel,
                'internet'          => $net,
            ];

            $totals['devir_bakiye']      += $devBak;
            $totals['devir_yatirim']     += $devYat;
            $totals['salary_primary']    += $s1;
            $totals['salary_secondary']  += $s2;
            $totals['overtime_pay']      += $ot;
            $totals['extra_income']      += $ext;
            $totals['interest_income']   += $intr;
            $totals['investment_amount'] += $inv;
            $totals['card_expenses']     += $card;
            $totals['loan_payment']      += $loan;
            $totals['dues_amount']       += $dues;
            $totals['cash_expenses']     += $cash;
            $totals['bills_amount']      += $bill;
            $totals['net_savings']       += $netSavings;
            $totals['net_tasarruf']      += $netSavings;

            $totals['maas_o']            += $s1;
            $totals['maas_a']            += $s2;
            $totals['maktu_mesai']       += $ot;
            $totals['ek_gelir']          += $ext;
            $totals['faiz_gelir']        += $intr;
            $totals['yatirim_tutari']    += $inv;
            $totals['kredi_karti_o']     += $kkO;
            $totals['kredi_karti_a']     += $kkA;
            $totals['ev_kredisi']        += $loan;
            $totals['aidat']             += $dues;
            $totals['harcama_nakit']     += $cash;
            $totals['fatura_nakit']      += $bill;
            $totals['elektrik']          += $elk;
            $totals['su']                += $su;
            $totals['dogalgaz']          += $gaz;
            $totals['telefon']           += $tel;
            $totals['internet']          += $net;
        }

        $totals['butun_gelir']    = $totals['maas_o'] + $totals['maas_a'] + $totals['maktu_mesai'] + $totals['ek_gelir'] + $totals['faiz_gelir'];
        $totals['butun_gider']    = $totals['kredi_karti_o'] + $totals['kredi_karti_a'] + $totals['ev_kredisi'] + $totals['aidat'] + $totals['harcama_nakit'] + $totals['fatura_nakit'];
        $totals['butun_yatirim']  = $totals['yatirim_tutari'];
        $totals['butun_tasarruf'] = $totals['butun_gelir'] - $totals['butun_gider'] - $totals['butun_yatirim'];

        return [
            'rows'   => $matrix,
            'totals' => $totals,
        ];
    }

    public function getCumulativeTotals()
    {
        $sql = "SELECT
                    COALESCE(SUM(COALESCE(maas_o, 0) + COALESCE(maas_a, 0) + COALESCE(maktu_mesai, 0) + COALESCE(ek_gelir, 0) + COALESCE(faiz_gelir, 0)), 0) AS total_inc,
                    COALESCE(SUM(COALESCE(kredi_karti_o, 0) + COALESCE(kredi_karti_a, 0) + COALESCE(ev_kredisi, 0) + COALESCE(aidat, 0) + COALESCE(harcama_nakit, 0) + COALESCE(elektrik, 0) + COALESCE(su, 0) + COALESCE(dogalgaz, 0) + COALESCE(telefon, 0) + COALESCE(internet, 0)), 0) AS total_exp,
                    COALESCE(SUM(COALESCE(yatirim_tutari, 0)), 0) AS total_inv
                FROM `monthly_reports`";

        $stmt = $this->db()->query($sql);
        $rows = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : [];

        $inc = (float)($rows['total_inc'] ?? 0);
        $exp = (float)($rows['total_exp'] ?? 0);
        $inv = (float)($rows['total_inv'] ?? 0);

        return [
            'kumulatif_net_tasarruf' => $inc - $exp - $inv,
            'kumulatif_net_yatirim'  => $inv,
        ];
    }
}