<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\ShiftOperator;
use App\Models\ShiftSale;
use App\Models\UserActivityLog;
use App\Services\ChartSvg;
use App\Services\SalesReportService;
use App\Services\ShiftSaleService;
use Core\Controller;
use Core\Security;
use DateTimeImmutable;
use DomainException;
use PDOException;
use RuntimeException;

/**
 * Duty Manager portal: Step 2 shift-sale approval queue, detail review
 * (approve / send back to ASA SUP), and executive sales reports.
 */
class DutyManagerController extends Controller
{
    /** @var array<int, string> */
    private const LEVELS = ['DUTY_MANAGER'];

    public function approvals(): void
    {
        $user = $this->requireAccessLevel(self::LEVELS);
        $svc = new ShiftSaleService();

        $waiting = [];
        $after = [];
        try {
            $waiting = $svc->enrichShifts(ShiftSale::byStatuses([ShiftSale::SUP_APPROVED], 200));
            $after = $svc->enrichShifts(ShiftSale::byStatuses([ShiftSale::MANAGER_APPROVED, ShiftSale::SYNCED], 200));
        } catch (PDOException|RuntimeException $exception) {
            // Render empty queue safely if database is temporarily unreachable.
        }

        $uid = (int) ($user['user_id'] ?? 0);
        $mine = array_values(array_filter(
            $after,
            static fn(array $r): bool => (int) ($r['mgr_approved_by'] ?? 0) === $uid
        ));

        $all = array_merge($waiting, $after);
        usort($all, static function (array $a, array $b): int {
            $cmp = strcmp((string) ($b['shift_date'] ?? ''), (string) ($a['shift_date'] ?? ''));
            return $cmp !== 0 ? $cmp : ((int) ($b['shift_sale_id'] ?? 0) <=> (int) ($a['shift_sale_id'] ?? 0));
        });

        $rawTab = isset($_GET['tab']) && is_string($_GET['tab']) ? strtolower(trim($_GET['tab'])) : 'waiting';
        $tab = in_array($rawTab, ['waiting', 'mine', 'all'], true) ? $rawTab : 'waiting';
        $rows = match ($tab) {
            'mine'  => $mine,
            'all'   => $all,
            default => $waiting,
        };

        $waitingTotal = 0.0;
        foreach ($waiting as $r) {
            $waitingTotal += (float) ($r['total_sales'] ?? 0);
        }
        $waitingTotal = round($waitingTotal, 2);

        $today = date('Y-m-d');
        $approvedToday = 0;
        foreach ($mine as $r) {
            if (substr((string) ($r['mgr_approved_at'] ?? ''), 0, 10) === $today) {
                $approvedToday++;
            }
        }

        $sentToSync = 0;
        foreach ($after as $r) {
            if ((string) ($r['status'] ?? '') === ShiftSale::SYNCED) {
                $sentToSync++;
            }
        }

        $waitingBadge = count($waiting);

        $this->render('duty/approvals', [
            'pageTitle'     => 'Sale Approvals',
            'crumb'         => 'Duty Manager / Sale Approvals',
            'activeNav'     => 'approvals',
            'waitingBadge'  => $waitingBadge,
            'user'          => $user,
            'tab'           => $tab,
            'rows'          => $rows,
            'counts'        => [
                'waiting' => count($waiting),
                'mine'    => count($mine),
                'all'     => count($all),
            ],
            'waiting'       => $waiting,
            'mine'          => $mine,
            'after'         => $after,
            'waitingTotal'  => $waitingTotal,
            'approvedToday' => $approvedToday,
            'sentToSync'    => $sentToSync,
        ], 'duty');
    }

    public function show(): void
    {
        $user = $this->requireAccessLevel(self::LEVELS);
        $id = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
        if ($id <= 0) {
            $this->redirect('/duty/approvals', 'error', 'Invalid shift sale selected.');
        }

        $allowedStatuses = [
            ShiftSale::SUP_APPROVED,
            ShiftSale::MANAGER_APPROVED,
            ShiftSale::SYNCED,
        ];

        $sale = null;
        $operators = [];
        $waitingBadge = 0;

        try {
            $row = ShiftSale::findById($id);
            if ($row === null || !in_array((string) ($row['status'] ?? ''), $allowedStatuses, true)) {
                $this->redirect('/duty/approvals', 'error', 'That shift sale is not available in the Duty Manager approval queue.');
            }

            $enriched = (new ShiftSaleService())->enrichShifts([$row]);
            $sale = $enriched[0] ?? $row;

            $startedAt = (string) ($sale['started_at'] ?? '');
            $endedAt = isset($sale['ended_at']) && $sale['ended_at'] !== null ? (string) $sale['ended_at'] : null;
            $operators = ShiftOperator::forShiftWithStats($id, $startedAt, $endedAt);
            $waitingBadge = ShiftSale::countByStatus(ShiftSale::SUP_APPROVED);
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/duty/approvals', 'error', 'Could not load shift sale: ' . $exception->getMessage());
        }

        $uid = (int) ($user['user_id'] ?? 0);
        $isOwn = $uid > 0 && in_array($uid, [
            (int) ($sale['closed_by'] ?? 0),
            (int) ($sale['entered_by'] ?? 0),
            (int) ($sale['sup_approved_by'] ?? 0),
            (int) ($sale['mgr_approved_by'] ?? 0),
        ], true);
        $canAct = (string) ($sale['status'] ?? '') === ShiftSale::SUP_APPROVED && !$isOwn;

        $this->render('duty/approval_detail', [
            'pageTitle'    => 'Shift #' . $id,
            'crumb'        => 'Duty Manager / Sale Approvals / Shift #' . $id,
            'activeNav'    => 'approvals',
            'waitingBadge' => $waitingBadge,
            'user'         => $user,
            'sale'         => $sale,
            'operators'    => $operators,
            'isOwn'        => $isOwn,
            'canAct'       => $canAct,
        ], 'duty');
    }

    public function approve(): void
    {
        $user = $this->requireAccessLevel(self::LEVELS);
        if (!$this->verifyCsrf($this->postToken())) {
            $this->redirect('/duty/approvals', 'error', 'Session expired. Please try again.');
        }

        $id = $this->postShiftId();
        if ($id <= 0) {
            $this->redirect('/duty/approvals', 'error', 'Invalid shift sale selected.');
        }

        $remark = trim((string) ($_POST['remark'] ?? ''));

        try {
            $res = (new ShiftSaleService())->approve($id, $user, $remark);
            $shift = $res['shift'];
            $label = trim(((string) ($shift['type_code'] ?? '')) . ' ' . ((string) ($shift['type_name'] ?? 'Shift')));

            Security::auditLog('shift_sale_approved', [
                'actor'         => $user['username'] ?? 'duty_manager',
                'access_level'  => $user['access_level'] ?? 'DUTY_MANAGER',
                'shift_sale_id' => $id,
                'from'          => $res['from'],
                'to'            => $res['to'],
            ]);
            UserActivityLog::record([
                'actor_type'       => 'DUTY_MANAGER',
                'actor_user_id'    => isset($user['user_id']) ? (int) $user['user_id'] : null,
                'actor_username'   => (string) ($user['username'] ?? 'duty_manager'),
                'actor_name'       => (string) ($user['name'] ?? 'Duty Manager'),
                'action_type'      => 'APPROVE',
                'module'           => 'sale_approval',
                'target_table'     => 'shift_sale',
                'target_record_id' => $id,
                'description'      => sprintf('Duty Manager approved shift #%d (%s): %s → %s', $id, $label, $res['from'], $res['to']),
                'old_values'       => ['status' => $res['from']],
                'new_values'       => ['status' => $res['to'], 'remark' => $remark !== '' ? $remark : null],
                'action_status'    => 'SUCCESS',
            ]);

            $this->redirect(
                '/duty/approvals',
                'success',
                "Shift #{$id} ({$label}) approved and forwarded to Sync."
            );
        } catch (DomainException $exception) {
            $this->redirect('/duty/approvals/show?id=' . $id, 'error', $exception->getMessage());
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/duty/approvals', 'error', 'Approval failed: ' . $exception->getMessage());
        }
    }

    public function sendBack(): void
    {
        $user = $this->requireAccessLevel(self::LEVELS);
        if (!$this->verifyCsrf($this->postToken())) {
            $this->redirect('/duty/approvals', 'error', 'Session expired. Please try again.');
        }

        $id = $this->postShiftId();
        if ($id <= 0) {
            $this->redirect('/duty/approvals', 'error', 'Invalid shift sale selected.');
        }

        $reason = trim((string) ($_POST['reason'] ?? ''));
        if ($reason === '') {
            $this->redirect('/duty/approvals/show?id=' . $id, 'error', 'Please write a reason before sending the shift back.');
        }

        try {
            $res = (new ShiftSaleService())->sendBack($id, $user, $reason);
            $shift = $res['shift'];
            $label = trim(((string) ($shift['type_code'] ?? '')) . ' ' . ((string) ($shift['type_name'] ?? 'Shift')));

            Security::auditLog('shift_sale_sent_back', [
                'actor'         => $user['username'] ?? 'duty_manager',
                'access_level'  => $user['access_level'] ?? 'DUTY_MANAGER',
                'shift_sale_id' => $id,
                'reason'        => $res['reason'],
            ]);
            UserActivityLog::record([
                'actor_type'       => 'DUTY_MANAGER',
                'actor_user_id'    => isset($user['user_id']) ? (int) $user['user_id'] : null,
                'actor_username'   => (string) ($user['username'] ?? 'duty_manager'),
                'actor_name'       => (string) ($user['name'] ?? 'Duty Manager'),
                'action_type'      => 'REJECT',
                'module'           => 'sale_approval',
                'target_table'     => 'shift_sale',
                'target_record_id' => $id,
                'description'      => sprintf('Duty Manager sent back shift #%d (%s) to ASA SUP: %s', $id, $label, $res['reason']),
                'old_values'       => ['status' => ShiftSale::SUP_APPROVED],
                'new_values'       => ['status' => ShiftSale::CLOSED, 'reason' => $res['reason']],
                'action_status'    => 'SUCCESS',
            ]);

            $this->redirect(
                '/duty/approvals',
                'success',
                "Shift #{$id} ({$label}) was sent back to the ASA Supervisor."
            );
        } catch (DomainException $exception) {
            $this->redirect('/duty/approvals/show?id=' . $id, 'error', $exception->getMessage());
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/duty/approvals/show?id=' . $id, 'error', 'Could not send shift back: ' . $exception->getMessage());
        }
    }

    public function reports(): void
    {
        $user = $this->requireAccessLevel(self::LEVELS);

        $rawPeriod = '';
        if (isset($_GET['p']) && is_string($_GET['p']) && trim($_GET['p']) !== '') {
            $rawPeriod = strtolower(trim($_GET['p']));
        } elseif (isset($_GET['period']) && is_string($_GET['period']) && trim($_GET['period']) !== '') {
            $rawPeriod = strtolower(trim($_GET['period']));
        }
        $period = in_array($rawPeriod, SalesReportService::PERIODS, true) ? $rawPeriod : 'daily';

        $anchor = new DateTimeImmutable('today');
        $rawDate = '';
        if (isset($_GET['d']) && is_string($_GET['d']) && trim($_GET['d']) !== '') {
            $rawDate = trim($_GET['d']);
        } elseif (isset($_GET['date']) && is_string($_GET['date']) && trim($_GET['date']) !== '') {
            $rawDate = trim($_GET['date']);
        }
        if ($rawDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate) === 1) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $rawDate);
            if ($parsed !== false && $parsed->format('Y-m-d') === $rawDate) {
                $anchor = $parsed;
            }
        }

        $waitingBadge = 0;
        $report = [
            'period'     => $period,
            'from'       => $anchor->format('Y-m-d'),
            'to'         => $anchor->format('Y-m-d'),
            'title'      => $anchor->format('j M Y'),
            'prevAnchor' => $anchor->modify('-1 day')->format('Y-m-d'),
            'nextAnchor' => null,
            'kpis'       => ['total' => 0.0, 'bills' => 0, 'cancelled' => 0, 'cash' => 0.0, 'card' => 0.0, 'voucher' => 0.0, 'avg' => 0.0],
            'prev'       => ['total' => 0.0, 'bills' => 0, 'cancelled' => 0, 'cash' => 0.0, 'card' => 0.0, 'voucher' => 0.0, 'avg' => 0.0],
            'labels'     => [],
            'values'     => [],
            'chartTitle' => 'Sales',
            'table'      => [],
            'tableHead'  => ['Period', 'Details'],
        ];

        try {
            $report = (new SalesReportService())->build($period, $anchor);
            $waitingBadge = ShiftSale::countByStatus(ShiftSale::SUP_APPROVED);
        } catch (PDOException|RuntimeException $exception) {
            // Render fallback empty report if DB is temporarily unreachable.
        }

        $chartSvg = ChartSvg::bars(
            $report['labels'],
            $report['values'],
            $report['chartTitle'] . ' — ' . $report['title']
        );

        $this->render('duty/reports', array_merge($report, [
            'pageTitle'    => 'Sales Reports',
            'crumb'        => 'Duty Manager / Sales Reports',
            'activeNav'    => 'reports',
            'waitingBadge' => $waitingBadge,
            'user'         => $user,
            'report'       => $report,
            'anchor'       => $anchor,
            'chart'        => $chartSvg,
            'chartSvg'     => $chartSvg,
        ]), 'duty');
    }

    private function postToken(): ?string
    {
        return isset($_POST['_token']) && is_string($_POST['_token']) ? $_POST['_token'] : null;
    }

    private function postShiftId(): int
    {
        $raw = $_POST['id'] ?? $_POST['shift_sale_id'] ?? '';
        return is_scalar($raw) && ctype_digit((string) $raw) ? (int) $raw : 0;
    }
}
