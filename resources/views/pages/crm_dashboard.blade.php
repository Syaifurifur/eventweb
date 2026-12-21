<?php
$stats = $stats ?? [];
$leads = $leads ?? [];
$agents = $agents ?? [];
$users = $users ?? [];
$batches = $batches ?? [];
$events = $events ?? [];
$campuses = $campuses ?? [];
$filters = $filters ?? [];
$schools = $schools ?? [];
$leadLogsByLeadId = $leadLogsByLeadId ?? [];
$currentUser = $crmUser ?? [];
$availablePmbPeriods = $availablePmbPeriods ?? ['September 2025 - September 2026' => 'September 2025 - September 2026'];
$defaultPmbPeriod = $defaultPmbPeriod ?? 'September 2025 - September 2026';
$selectedPmbPeriod = $selectedPmbPeriod ?? 'September 2025 - September 2026';
$pmbPeriodCounts = $pmbPeriodCounts ?? [];
$isSuperAdmin = $isSuperAdmin ?? false;
$canRebalance = ! empty($canRebalance);
$agentDistribution = $agentDistribution ?? [];
$autoAssignHistoryCount = (int) ($autoAssignHistoryCount ?? 0);
$autoAssignSummary = session('auto_assign_summary');
$rebalanceSummary = session('rebalance_summary');
$selectedCount = 0;
$leadPagination = $leadPagination ?? [
    'current' => 1,
    'perPage' => 25,
    'total' => count($leads),
    'totalPages' => 1,
    'from' => count($leads) > 0 ? 1 : 0,
    'to' => count($leads),
    'query' => [],
];
$leadPageUrl = static function (int $page) use ($leadPagination): string {
    $query = $leadPagination['query'] ?? [];
    $query['page'] = $page;

    return site_url('crm?' . http_build_query($query));
};
$currentQueryForReturn = $leadPagination['query'] ?? [];
if ((int) ($leadPagination['current'] ?? 1) > 1) {
    $currentQueryForReturn['page'] = (int) $leadPagination['current'];
}
$currentListUrl = site_url('crm' . ($currentQueryForReturn !== [] ? '?' . http_build_query($currentQueryForReturn) : ''));

$quickFilterUrl = static function (array $overrides) use ($filters): string {
    $merged = array_merge($filters, ['page' => ''], $overrides);
    $merged = array_filter($merged, static fn ($v): bool => (string) $v !== '');
    return site_url('crm' . ($merged !== [] ? '?' . http_build_query($merged) : ''));
};
$toggleStageUrl = static fn (string $stageName): string =>
    $quickFilterUrl([
        'stage' => ($filters['stage'] ?? '') === $stageName ? '' : $stageName,
        'unassigned' => '',
        'prospect_priority' => '',
    ]);
$toggleLabelUrl = static fn (string $labelName): string =>
    $quickFilterUrl([
        'label' => ($filters['label'] ?? '') === $labelName ? '' : $labelName,
        'unassigned' => '',
        'prospect_priority' => '',
    ]);
$currentSort = (string) ($filters['sort'] ?? '');
$stageSortNext = $currentSort === 'stage_asc' ? 'stage_desc' : ($currentSort === 'stage_desc' ? '' : 'stage_asc');
$labelSortNext = $currentSort === 'label_asc' ? 'label_desc' : ($currentSort === 'label_desc' ? '' : 'label_asc');
$stageSortIcon = $currentSort === 'stage_asc' ? '↑' : ($currentSort === 'stage_desc' ? '↓' : '↕');
$labelSortIcon = $currentSort === 'label_asc' ? '↑' : ($currentSort === 'label_desc' ? '↓' : '↕');
$crmLabels = [
    ['name' => 'Closing', 'class' => 'crm-label-closing', 'stat' => 'closing'],
    ['name' => 'Minat/Tertarik', 'class' => 'crm-label-green', 'stat' => 'interested'],
    ['name' => 'Ragu-ragu', 'class' => 'crm-label-yellow', 'stat' => 'hesitant'],
    ['name' => 'Menolak', 'class' => 'crm-label-red', 'stat' => 'rejected'],
    ['name' => 'Tidak Merespon', 'class' => 'crm-label-gray', 'stat' => 'no_response'],
];
$warmTotal = (int) ($stats['interested'] ?? 0) + (int) ($stats['hesitant'] ?? 0);
$convPct = (int) ($stats['total'] ?? 0) > 0
    ? round(((int) ($stats['closing'] ?? 0) / (int) $stats['total']) * 100, 1)
    : 0.0;
?>
<!DOCTYPE html>
<html lang="id" data-theme="light">
<x-head :title="$title ?? 'CRM Workspace'" />
<body class="crm-page dark:bg-neutral-800 bg-neutral-100 dark:text-white">
    <style>
        /* Upgraded WhatsApp & AI CRM Workspace Styles */
        .crm-ai-copilot-banner {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 55%, #064e3b 100%);
            border-radius: 16px;
            padding: 18px 22px;
            color: #f8fafc;
            margin-bottom: 18px;
            box-shadow: 0 12px 28px -8px rgba(15, 23, 42, 0.25);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        .crm-ai-copilot-top {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
        }
        .crm-ai-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: rgba(16, 185, 129, 0.2);
            border: 1px solid rgba(52, 211, 153, 0.45);
            color: #6ee7b7;
            font-size: 11px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 999px;
            letter-spacing: 0.03em;
            text-transform: uppercase;
        }
        .crm-ai-copilot-title {
            font-size: 16px;
            font-weight: 800;
            color: #ffffff;
            margin: 6px 0 3px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .crm-ai-copilot-sub {
            font-size: 13px;
            color: #cbd5e1;
            margin: 0;
            line-height: 1.5;
        }
        .crm-ai-copilot-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .crm-ai-prompt-input {
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.22);
            color: #fff;
            border-radius: 10px;
            padding: 8px 13px;
            font-size: 12.5px;
            min-width: 250px;
            outline: none;
        }
        .crm-ai-prompt-input::placeholder {
            color: #94a3b8;
        }
        .crm-ai-prompt-input:focus {
            border-color: #34d399;
            background: rgba(255, 255, 255, 0.15);
        }
        .crm-ai-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: #ffffff;
            border: none;
            border-radius: 10px;
            padding: 8px 14px;
            font-size: 12.5px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.18s ease;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }
        .crm-ai-btn:hover {
            transform: translateY(-1px);
            filter: brightness(1.06);
        }
        .crm-ai-insight-panel {
            margin-top: 14px;
            padding-top: 14px;
            border-top: 1px solid rgba(255, 255, 255, 0.12);
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 10px;
        }
        .crm-ai-priority-card {
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            padding: 10px 13px;
            font-size: 12px;
            color: #e2e8f0;
            line-height: 1.45;
        }
        .crm-stage-card a.crm-stage-filter-link,
        .crm-label-strip a.crm-label-filter-link {
            text-decoration: none;
            color: inherit;
            border-radius: 10px;
            padding: 8px 6px;
            transition: background 0.15s ease, box-shadow 0.15s ease, transform 0.12s ease;
            cursor: pointer;
        }
        .crm-label-strip a.crm-label-filter-link {
            display: grid;
            justify-items: center;
            gap: 5px;
        }
        .crm-stage-card a.crm-stage-filter-link:hover,
        .crm-label-strip a.crm-label-filter-link:hover {
            background: rgba(15, 23, 42, 0.05);
            transform: translateY(-1px);
        }
        .crm-stage-card a.crm-stage-filter-link.is-filter-active,
        .crm-label-strip a.crm-label-filter-link.is-filter-active {
            background: #eff6ff;
            box-shadow: inset 0 0 0 2px #2563eb;
        }
        html.dark .crm-stage-card a.crm-stage-filter-link.is-filter-active,
        html.dark .crm-label-strip a.crm-label-filter-link.is-filter-active {
            background: rgba(37, 99, 235, 0.22);
            box-shadow: inset 0 0 0 2px #60a5fa;
        }
        .crm-quick-filter-groups {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 14px;
        }
        .crm-quick-pills {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .crm-quick-group-label {
            font-size: 11.5px;
            font-weight: 800;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            margin-right: 2px;
        }
        html.dark .crm-quick-group-label {
            color: #94a3b8;
        }
        .crm-quick-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            background: var(--surface, #ffffff);
            color: var(--ink, #334155);
            border: 1px solid var(--border-color, #cbd5e1);
            transition: all 0.15s ease;
        }
        .crm-quick-pill:hover, .crm-quick-pill.is-active {
            background: #0f172a;
            color: #ffffff;
            border-color: #0f172a;
        }
        html.dark .crm-quick-pill:hover, html.dark .crm-quick-pill.is-active {
            background: #3b82f6;
            color: #ffffff;
            border-color: #3b82f6;
        }
        .crm-th-sort {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            color: inherit;
            text-decoration: none;
            font-weight: 700;
            white-space: nowrap;
        }
        .crm-th-sort:hover {
            color: #2563eb;
            text-decoration: underline;
        }
        .crm-th-sort.is-sorted {
            color: #1d4ed8;
        }
        .crm-row-save-status {
            display: block;
            margin-top: 4px;
            font-size: 10.5px;
            font-weight: 700;
            line-height: 1.2;
            min-height: 12px;
        }
        .crm-row-save-status.is-saved {
            color: #059669;
        }
        .crm-row-save-status.is-draft {
            color: #d97706;
        }
        .crm-row-save-status.is-error {
            color: #dc2626;
        }
        .crm-wa-action-group {
            display: flex;
            flex-direction: column;
            gap: 5px;
            min-width: 150px;
        }
        .crm-wa-workspace-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            background: #ffffff;
            color: #334155 !important;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            padding: 4px 8px;
            font-size: 11.5px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            box-shadow: none;
            transition: all 0.15s ease;
        }
        .crm-wa-workspace-btn:hover {
            background: #f1f5f9;
            border-color: #94a3b8;
        }
        .crm-wa-direct-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            font-size: 12px;
            color: #ffffff !important;
            text-decoration: none;
            font-weight: 700;
            padding: 6px 10px;
            border-radius: 8px;
            background: linear-gradient(135deg, #25d366 0%, #128c7e 100%);
            border: none;
            box-shadow: 0 3px 8px rgba(37, 211, 102, 0.25);
            transition: all 0.15s ease;
        }
        .crm-wa-direct-link:hover {
            transform: translateY(-1px);
            box-shadow: 0 5px 12px rgba(18, 140, 126, 0.35);
        }
        .crm-wa-mode-switcher {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 3px;
        }
        .crm-wa-mode-switcher[hidden] {
            display: none !important;
        }
        .crm-wa-mode-label {
            font-size: 11.5px;
            font-weight: 700;
            color: #475569;
            padding: 0 6px;
            white-space: nowrap;
        }
        .crm-wa-mode-btn {
            border: 1px solid transparent;
            background: transparent;
            color: #334155;
            font-size: 11.5px;
            font-weight: 700;
            padding: 5px 10px;
            border-radius: 7px;
            cursor: pointer;
            transition: all 0.15s ease;
            white-space: nowrap;
        }
        .crm-wa-mode-btn:hover {
            background: #e2e8f0;
        }
        .crm-wa-mode-btn.is-active {
            background: #0f766e;
            border-color: #0d9488;
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(15, 118, 110, 0.25);
        }
        [data-theme="dark"] .crm-wa-mode-switcher {
            background: #1e293b;
            border-color: #334155;
        }
        [data-theme="dark"] .crm-wa-mode-label {
            color: #cbd5e1;
        }
        [data-theme="dark"] .crm-wa-mode-btn {
            color: #e2e8f0;
        }
        [data-theme="dark"] .crm-wa-mode-btn:hover {
            background: #334155;
        }
        [data-theme="dark"] .crm-wa-mode-btn.is-active {
            background: #10b981;
            border-color: #059669;
            color: #052e16;
        }
        .crm-wa-mode-tip {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0 0 12px;
            padding: 8px 12px;
            border-radius: 9px;
            background: #f0fdfa;
            border: 1px solid #99f6e4;
            color: #115e59;
            font-size: 12px;
            line-height: 1.45;
        }
        .crm-wa-mode-tip[hidden] {
            display: none !important;
        }
        .crm-wa-mode-tip strong {
            color: #0f766e;
        }
        [data-theme="dark"] .crm-wa-mode-tip {
            background: rgba(16, 185, 129, 0.12);
            border-color: rgba(52, 211, 153, 0.35);
            color: #d1fae5;
        }
        [data-theme="dark"] .crm-wa-mode-tip strong {
            color: #6ee7b7;
        }
        .crm-wa-tip-content {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex: 1;
        }
        .crm-wa-tip-actions {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
        }
        .crm-wa-ext-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 8px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }
        .crm-wa-ext-badge.is-active {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
        }
        .crm-wa-ext-badge.is-missing {
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #fcd34d;
        }
        .crm-wa-tip-btn {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 10px;
            border-radius: 7px;
            font-size: 11.5px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid #0f766e;
            background: #0f766e;
            color: #ffffff !important;
            white-space: nowrap;
        }
        .crm-wa-tip-btn.is-outline {
            background: #ffffff;
            color: #0f766e !important;
            border-color: #5eead4;
        }
        .crm-wa-tip-btn:hover {
            filter: brightness(1.06);
        }
        .crm-global-toast {
            position: fixed;
            right: 20px;
            bottom: 20px;
            z-index: 10050;
            max-width: min(420px, calc(100vw - 32px));
            padding: 11px 16px;
            border-radius: 10px;
            background: #0f766e;
            color: #ffffff;
            font-size: 13px;
            font-weight: 700;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.28);
            border: 1px solid rgba(255, 255, 255, 0.18);
        }
        .crm-global-toast.is-error {
            background: #dc2626;
        }
        .crm-global-toast[hidden] {
            display: none !important;
        }
        .crm-wa-ext-steps {
            margin: 10px 0 14px;
            padding-left: 20px;
            font-size: 13px;
            line-height: 1.65;
            color: #334155;
        }
        .crm-wa-ext-steps li {
            margin-bottom: 6px;
        }
        .crm-wa-code-copy {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 2px 7px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background: #f1f5f9;
            font-family: monospace;
            font-size: 12px;
            color: #0f172a;
            cursor: pointer;
        }
        .crm-wa-code-copy:hover {
            background: #e2e8f0;
        }
        .crm-proof-cell {
            display: flex;
            flex-direction: column;
            gap: 6px;
            min-width: 135px;
        }
        .crm-proof-thumb-row {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }
        .crm-proof-thumb {
            width: 42px;
            height: 42px;
            border-radius: 8px;
            object-fit: cover;
            border: 2px solid #10b981;
            cursor: pointer;
            transition: transform 0.15s ease;
            background: #f1f5f9;
        }
        .crm-proof-thumb:hover {
            transform: scale(1.08);
        }
        .crm-proof-capture-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            font-size: 11px;
            font-weight: 700;
            color: #1e40af;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 7px;
            padding: 4px 8px;
            cursor: pointer;
        }
        .crm-proof-capture-btn:hover {
            background: #dbeafe;
        }

        /* Slide-over In-App WhatsApp & AI CRM Workspace Modal */
        .crm-wa-drawer {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: flex;
            align-items: stretch;
            justify-content: flex-end;
            background: rgba(15, 23, 42, 0.62);
            backdrop-filter: blur(3px);
        }
        .crm-wa-drawer[hidden] {
            display: none !important;
        }
        .crm-wa-drawer-panel {
            width: min(1160px, 96vw);
            height: 100vh;
            background: #f8fafc;
            display: flex;
            flex-direction: column;
            box-shadow: -16px 0 45px rgba(15, 23, 42, 0.35);
            overflow: hidden;
        }
        .crm-wa-drawer-header {
            background: #075e54;
            color: #ffffff;
            padding: 13px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            border-bottom: 1px solid rgba(255,255,255,0.12);
        }
        .crm-wa-user-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .crm-wa-avatar {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: #25d366;
            color: #052e16;
            font-weight: 800;
            font-size: 17px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .crm-wa-user-meta h3 {
            margin: 0;
            font-size: 15.5px;
            font-weight: 800;
            color: #ffffff;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .crm-wa-user-meta p {
            margin: 2px 0 0;
            font-size: 12px;
            color: #d1fae5;
        }
        .crm-wa-header-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .crm-wa-close-btn {
            background: rgba(255,255,255,0.15);
            color: #ffffff;
            border: 1px solid rgba(255,255,255,0.25);
            border-radius: 8px;
            padding: 6px 12px;
            font-size: 12.5px;
            font-weight: 700;
            cursor: pointer;
        }
        .crm-wa-close-btn:hover {
            background: rgba(255,255,255,0.25);
        }
        .crm-wa-body {
            flex: 1;
            display: grid;
            grid-template-columns: 1.08fr 0.92fr;
            overflow: hidden;
        }
        @media (max-width: 960px) {
            .crm-wa-body {
                grid-template-columns: 1fr;
                overflow-y: auto;
            }
        }
        /* Left Column: AI Chat Suggestions, Draft & Reply Analyzer */
        .crm-wa-suggest-col {
            display: flex;
            flex-direction: column;
            background: #f8fafc;
            border-right: 1px solid #cbd5e1;
            overflow-y: auto;
            padding: 16px;
            gap: 14px;
        }
        .crm-wa-chat-subbar {
            background: #ecfdf5;
            padding: 8px 12px;
            border: 1px solid #a7f3d0;
            border-radius: 10px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-size: 12px;
            color: #065f46;
        }
        .crm-wa-textarea {
            width: 100%;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 9px 12px;
            font-size: 13px;
            font-family: inherit;
            resize: vertical;
            min-height: 90px;
            max-height: 200px;
            background: #ffffff;
            color: #0f172a;
        }
        .crm-wa-btn-send-wa {
            background: #128c7e;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            padding: 8px 14px;
            font-size: 12.5px;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .crm-wa-btn-send-wa:hover {
            background: #075e54;
        }
        .crm-wa-secondary-btn {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: #ffffff;
            color: #334155;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 7px 12px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }
        .crm-wa-secondary-btn:hover {
            background: #f1f5f9;
        }

        /* Right Column: AI Assistant & CRM Status Updater */
        .crm-wa-ai-col {
            display: flex;
            flex-direction: column;
            background: #ffffff;
            overflow-y: auto;
            padding: 16px;
            gap: 14px;
        }
        .crm-wa-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 13px 14px;
        }
        .crm-wa-card-title {
            font-size: 13px;
            font-weight: 800;
            color: #0f172a;
            margin: 0 0 8px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .crm-ai-intent-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 6px;
            margin-bottom: 8px;
        }
        .crm-ai-intent-btn {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 6px 8px;
            font-size: 11.5px;
            font-weight: 600;
            color: #1e293b;
            text-align: left;
            cursor: pointer;
            transition: all 0.14s ease;
        }
        .crm-ai-intent-btn:hover, .crm-ai-intent-btn.is-active {
            background: #ecfdf5;
            border-color: #10b981;
            color: #065f46;
        }
        .crm-ai-variants-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-top: 8px;
        }
        .crm-ai-variant-item {
            background: #ffffff;
            border: 1px solid #dbeafe;
            border-radius: 9px;
            padding: 9px 11px;
            font-size: 12px;
        }
        .crm-ai-variant-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 4px;
            font-weight: 700;
            color: #1e40af;
        }
        .crm-ai-variant-text {
            color: #334155;
            white-space: pre-wrap;
            line-height: 1.4;
            max-height: 95px;
            overflow-y: auto;
            font-size: 11.5px;
        }
        .crm-ai-use-btn {
            background: #2563eb;
            color: #ffffff;
            border: none;
            border-radius: 6px;
            padding: 3px 8px;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
        }
        .crm-image-preview-box {
            border: 2px dashed #94a3b8;
            border-radius: 10px;
            padding: 10px;
            text-align: center;
            background: #ffffff;
        }
        .crm-image-preview-box img {
            max-width: 100%;
            max-height: 190px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            margin-top: 6px;
        }
        .crm-saved-gallery {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(90px, 1fr));
            gap: 8px;
            margin-top: 8px;
        }
        .crm-saved-gallery-item {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 4px;
            background: #ffffff;
            text-align: center;
            font-size: 10px;
            color: #64748b;
        }
        .crm-saved-gallery-item img {
            width: 100%;
            height: 68px;
            object-fit: cover;
            border-radius: 6px;
            cursor: pointer;
        }
    </style>

    @include('components.crm_topbar', ['crmActivePage' => 'crm', 'currentUser' => $currentUser, 'isAdmin' => $isAdmin])

    <main class="crm-content">
        <?php if (session('success')): ?>
            <div class="alert success"><?= esc(session('success')) ?></div>
        <?php endif; ?>
        <?php if (session('error')): ?>
            <div class="alert error"><?= esc(session('error')) ?></div>
        <?php endif; ?>

        <?php if ($isAdmin && is_array($autoAssignSummary) && ! empty($autoAssignSummary['items'])): ?>
            <section style="background:linear-gradient(135deg, #ecfdf5 0%, #f0fdfa 100%); border:1px solid #6ee7b7; border-radius:14px; padding:16px 18px; margin-bottom:16px; box-shadow:0 4px 14px rgba(5,150,105,0.08);" aria-label="Ringkasan Hasil Auto Assign">
                <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
                    <div>
                        <strong style="display:block; font-size:15px; color:#065f46;">
                            ✅ Hasil Pembagian Auto Assign Rata: <?= esc((string) ($autoAssignSummary['total_assigned'] ?? 0)) ?> Data ke <?= esc((string) ($autoAssignSummary['agent_count'] ?? 0)) ?> Agent
                        </strong>
                        <span style="font-size:12px; color:#047857;">
                            Waktu: <?= esc(date('d M Y, H.i', strtotime((string) ($autoAssignSummary['assigned_at'] ?? 'now')))) ?>
                            <?php if (! empty($autoAssignSummary['skipped_no_agent'])): ?>
                                • <?= esc((string) $autoAssignSummary['skipped_no_agent']) ?> data belum ada agent aktif di kampusnya
                            <?php endif; ?>
                        </span>
                    </div>
                    <a href="<?= site_url('crm/monitoring?pmb_period=' . urlencode($selectedPmbPeriod) . '#riwayat-auto-assign') ?>" class="ghost-button compact-button" style="border-color:#10b981; color:#065f46; background:#ffffff; font-weight:700;">
                        📊 Buka Monitoring &amp; Riwayat &rarr;
                    </a>
                </div>
                <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(220px, 1fr)); gap:10px;">
                    <?php foreach ($autoAssignSummary['items'] as $distItem): ?>
                        <div style="background:#ffffff; border:1px solid #a7f3d0; border-radius:10px; padding:10px 12px; display:flex; align-items:center; justify-content:space-between; gap:8px;">
                            <div style="min-width:0;">
                                <strong style="display:block; font-size:13px; color:#0f172a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= esc($distItem['agent_name'] ?? 'Agent') ?></strong>
                                <small style="display:block; font-size:11px; color:#64748b;"><?= esc($distItem['campus_name'] ?? '-') ?></small>
                                <span style="display:inline-block; margin-top:4px; padding:2px 8px; border-radius:999px; background:#dcfce7; color:#166534; font-size:11px; font-weight:800;">
                                    +<?= esc((string) ($distItem['shared_now'] ?? 0)) ?> dibagikan
                                </span>
                                <small style="display:inline-block; margin-left:4px; font-size:11px; color:#475569;">(Total: <?= esc((string) ($distItem['total_after'] ?? 0)) ?>)</small>
                            </div>
                            <a href="<?= esc($quickFilterUrl(['agent_id' => (string) ($distItem['agent_id'] ?? ''), 'unassigned' => ''])) ?>" class="ghost-button compact-button" style="font-size:11px; padding:5px 9px; white-space:nowrap;">Lihat</a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($canRebalance && is_array($rebalanceSummary) && ! empty($rebalanceSummary['items'])): ?>
            <section style="background:linear-gradient(135deg, #eef2ff 0%, #f0f9ff 100%); border:1px solid #93c5fd; border-radius:14px; padding:16px 18px; margin-bottom:16px; box-shadow:0 4px 14px rgba(37,99,235,0.08);" aria-label="Ringkasan Hasil Bagi Rata Ulang">
                <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
                    <div>
                        <strong style="display:block; font-size:15px; color:#1e3a8a;">
                            🔄 Hasil Bagi Rata Ulang (Rebalance): <?= esc((string) ($rebalanceSummary['total_moved'] ?? 0)) ?> Data Fresh Dipindahkan
                        </strong>
                        <span style="font-size:12px; color:#1d4ed8;">
                            Waktu: <?= esc(date('d M Y, H.i', strtotime((string) ($rebalanceSummary['rebalanced_at'] ?? 'now')))) ?>
                            • <?= esc((string) ($rebalanceSummary['locked_protected'] ?? 0)) ?> data yang sudah di-follow-up tetap aman dipertahankan
                        </span>
                    </div>
                    <a href="<?= site_url('crm/monitoring?pmb_period=' . urlencode($selectedPmbPeriod) . '#riwayat-auto-assign') ?>" class="ghost-button compact-button" style="border-color:#3b82f6; color:#1d4ed8; background:#ffffff; font-weight:700;">
                        📊 Buka Monitoring &amp; Riwayat &rarr;
                    </a>
                </div>
                <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(235px, 1fr)); gap:10px;">
                    <?php foreach ($rebalanceSummary['items'] as $rebItem): ?>
                        <div style="background:#ffffff; border:1px solid #bfdbfe; border-radius:10px; padding:10px 12px; display:flex; align-items:center; justify-content:space-between; gap:8px;">
                            <div style="min-width:0;">
                                <strong style="display:block; font-size:13px; color:#0f172a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= esc($rebItem['agent_name'] ?? 'Agent') ?></strong>
                                <small style="display:block; font-size:11px; color:#64748b;"><?= esc($rebItem['campus_name'] ?? '-') ?></small>
                                <div style="margin-top:4px; font-size:11.5px; color:#1e293b; font-weight:700;">
                                    <?= esc((string) ($rebItem['before'] ?? 0)) ?> &rarr; <strong><?= esc((string) ($rebItem['after'] ?? 0)) ?> data</strong>
                                </div>
                                <?php if (! empty($rebItem['moved_in'])): ?>
                                    <span style="display:inline-block; margin-top:3px; padding:1px 7px; border-radius:999px; background:#dcfce7; color:#166534; font-size:10.5px; font-weight:800;">
                                        +<?= esc((string) $rebItem['moved_in']) ?> masuk
                                    </span>
                                <?php endif; ?>
                                <?php if (! empty($rebItem['moved_out'])): ?>
                                    <span style="display:inline-block; margin-top:3px; padding:1px 7px; border-radius:999px; background:#fef3c7; color:#92400e; font-size:10.5px; font-weight:800;">
                                        -<?= esc((string) $rebItem['moved_out']) ?> dipindah
                                    </span>
                                <?php endif; ?>
                            </div>
                            <a href="<?= esc($quickFilterUrl(['agent_id' => (string) ($rebItem['agent_id'] ?? ''), 'unassigned' => ''])) ?>" class="ghost-button compact-button" style="font-size:11px; padding:5px 9px; white-space:nowrap;">Lihat</a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <!-- AI CRM Copilot & Smart Prioritizer Banner -->
        <section class="crm-ai-copilot-banner" aria-label="AI CRM Copilot">
            <div class="crm-ai-copilot-top">
                <div>
                    <span class="crm-ai-badge">✨ Gemini AI CRM Copilot &amp; Saran Chat WhatsApp Aktif</span>
                    <h2 class="crm-ai-copilot-title" id="crm-ai-headline">
                        Total <?= esc((string) ($stats['total'] ?? 0)) ?> Leads (Konversi Closing <?= esc((string) $convPct) ?>%) —
                        <?= esc((string) $warmTotal) ?> Prospek Hangat Siap Follow-Up WhatsApp Hari Ini
                    </h2>
                    <p class="crm-ai-copilot-sub" id="crm-ai-subtext">
                        Klik tombol <strong>"✨ Saran Chat &amp; WA"</strong> pada baris siswa untuk membuat saran pesan WhatsApp otomatis dengan AI, menganalisis balasan siswa, mengirim langsung ke WhatsApp, dan mengunggah bukti screenshot follow-up.
                    </p>
                </div>
                <div class="crm-ai-copilot-controls">
                    <input
                        type="text"
                        id="crm-ai-workspace-question"
                        class="crm-ai-prompt-input"
                        placeholder="Tanya AI (cth: Strategi atasi siswa ragu biaya)..."
                    >
                    <button type="button" class="crm-ai-btn" id="crm-ai-workspace-btn">
                        ✨ Analisis Strategi AI
                    </button>
                </div>
            </div>
            <div class="crm-ai-insight-panel" id="crm-ai-insight-cards">
                <div class="crm-ai-priority-card">
                    <strong>🔥 Quick Wins (Prospek Hangat):</strong> Terdapat <strong><?= esc((string) ($stats['interested'] ?? 0)) ?> Minat/Tertarik</strong> &amp; <strong><?= esc((string) ($stats['hesitant'] ?? 0)) ?> Ragu-ragu</strong>. Gunakan generator Saran Chat AI "Info Beasiswa &amp; Promo".
                </div>
                <div class="crm-ai-priority-card">
                    <strong>⚡ Eksekusi Tahap 1 (Fresh Leads):</strong> Terdapat <strong><?= esc((string) ($stats['stage1'] ?? 0)) ?> data Fresh</strong> dan <strong><?= esc((string) ($stats['no_response'] ?? 0)) ?> Tidak Merespon</strong>. Lakukan sapaan personal menyebutkan nama sekolah &amp; event.
                </div>
                <div class="crm-ai-priority-card">
                    <strong>📸 Upload Bukti Screenshot Cepat:</strong> Di panel <strong>Saran Chat &amp; WA</strong>, cukup tekan <strong>Ctrl+V</strong> atau pilih file JPG/PNG untuk langsung menyimpan bukti follow-up WhatsApp.
                </div>
            </div>
        </section>

        <!-- Klasterisasi Berdasarkan Data Masa PMB CRM -->
        <div class="pmb-cluster-container" style="background: var(--surface, #ffffff); border: 1px solid var(--line, #e2e8f0); border-radius: 12px; padding: 14px 18px; margin-bottom: 18px; box-shadow: 0 2px 6px rgba(0,0,0,0.03);">
            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px;">
                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px;">
                    <span style="font-size: 0.86rem; font-weight: 700; color: var(--ink, #1e293b); margin-right: 6px; display: inline-flex; align-items: center; gap: 5px;">
                        🎯 <span>Klaster Masa PMB CRM:</span>
                    </span>
                    <?php foreach ($availablePmbPeriods as $pKey => $pLabel): ?>
                        <?php $isActive = ($selectedPmbPeriod === $pKey); ?>
                        <a href="<?= $quickFilterUrl(['pmb_period' => $pKey]) ?>"
                           class="<?= $isActive ? 'primary-button compact-button' : 'ghost-button compact-button' ?>"
                           style="<?= $isActive ? 'background: #0d9488; border-color: #0d9488; color: #ffffff; font-weight: 700;' : '' ?>">
                            <?= esc($pLabel) ?>
                            <span style="display: inline-block; padding: 1px 7px; margin-left: 6px; border-radius: 999px; font-size: 0.76rem; background: <?= $isActive ? 'rgba(255,255,255,0.28)' : 'var(--line, #cbd5e1)' ?>; color: <?= $isActive ? '#ffffff' : 'inherit' ?>;">
                                <?= esc((string) ($pmbPeriodCounts[$pKey] ?? 0)) ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                    <?php $isAllActive = ($selectedPmbPeriod === 'all'); ?>
                    <a href="<?= $quickFilterUrl(['pmb_period' => 'all']) ?>"
                       class="<?= $isAllActive ? 'primary-button compact-button' : 'ghost-button compact-button' ?>"
                       style="<?= $isAllActive ? 'background: #0d9488; border-color: #0d9488; color: #ffffff; font-weight: 700;' : '' ?>">
                        Semua Klaster PMB
                        <span style="display: inline-block; padding: 1px 7px; margin-left: 6px; border-radius: 999px; font-size: 0.76rem; background: <?= $isAllActive ? 'rgba(255,255,255,0.28)' : 'var(--line, #cbd5e1)' ?>; color: <?= $isAllActive ? '#ffffff' : 'inherit' ?>;">
                            <?= esc((string) ($pmbPeriodCounts['all'] ?? 0)) ?>
                        </span>
                    </a>

                    <?php if (! empty($isSuperAdmin)): ?>
                        <button type="button" class="ghost-button compact-button" onclick="document.getElementById('dialog-add-crm-pmb-cluster').showModal()" style="border-color: #f59e0b; color: #d97706; font-weight: 700; display: inline-flex; align-items: center; gap: 4px; background: rgba(245, 158, 11, 0.12);" title="Khusus Superadmin: Tambah Klasterisasi Masa PMB CRM Baru">
                            &#10010; Buat Klasterisasi PMB Baru (Superadmin)
                        </button>
                    <?php endif; ?>
                </div>
                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px;">
                    <span class="status status-aktif" style="font-size: 0.8rem; background: rgba(16, 185, 129, 0.15); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.35); padding: 4px 10px; border-radius: 999px; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;">
                        ✓ Default Aktif: <?= esc($defaultPmbPeriod) ?>
                    </span>
                    <?php if (! empty($isSuperAdmin) && $selectedPmbPeriod !== 'all' && $selectedPmbPeriod !== $defaultPmbPeriod): ?>
                        <form action="<?= site_url('crm/pmb-clusters/set-default') ?>" method="post" style="display: inline-block;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="pmb_period" value="<?= esc($selectedPmbPeriod, 'attr') ?>">
                            <button type="submit" class="ghost-button compact-button" style="border-color: #f59e0b; color: #b45309; background: #fffbeb; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;" title="Jadikan klaster '<?= esc($selectedPmbPeriod, 'attr') ?>' sebagai default aktif CRM">
                                ⭐ Jadikan Default
                            </button>
                        </form>
                        <button type="button" class="ghost-button compact-button" onclick="openDeleteCrmPmbClusterModal(<?= esc(json_encode($selectedPmbPeriod), 'attr') ?>)" style="border-color: #ef4444; color: #dc2626; background: #fef2f2; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;" title="Hapus klaster '<?= esc($selectedPmbPeriod, 'attr') ?>'">
                            🗑️ Hapus Klaster
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <section class="crm-stats-grid">
            <article class="crm-stat-card crm-stat-card-accent">
                <span>Total Data</span>
                <strong><?= esc((string) ($stats['total'] ?? 0)) ?></strong>
                <i>DB</i>
            </article>
            <article class="crm-stat-card crm-stat-card-accent">
                <span>Belum Assign</span>
                <strong><?= esc((string) ($stats['unassigned'] ?? 0)) ?></strong>
                <i>AG</i>
            </article>
            <article class="crm-stage-card">
                <a href="<?= esc($toggleStageUrl('Tahap 1')) ?>" class="crm-stage-filter-link <?= ($filters['stage'] ?? '') === 'Tahap 1' ? 'is-filter-active' : '' ?>" title="Filter Tahap 1">
                    <span>Tahap 1</span>
                    <strong class="crm-blue"><?= esc((string) ($stats['stage1'] ?? 0)) ?></strong>
                    <small>Fresh Data</small>
                </a>
                <a href="<?= esc($toggleStageUrl('Tahap 2')) ?>" class="crm-stage-filter-link <?= ($filters['stage'] ?? '') === 'Tahap 2' ? 'is-filter-active' : '' ?>" title="Filter Tahap 2">
                    <span>Tahap 2</span>
                    <strong class="crm-amber"><?= esc((string) ($stats['stage2'] ?? 0)) ?></strong>
                    <small>Sudah Respon</small>
                </a>
                <a href="<?= esc($toggleStageUrl('Tahap 3')) ?>" class="crm-stage-filter-link <?= ($filters['stage'] ?? '') === 'Tahap 3' ? 'is-filter-active' : '' ?>" title="Filter Tahap 3">
                    <span>Tahap 3</span>
                    <strong class="crm-green"><?= esc((string) ($stats['stage3'] ?? 0)) ?></strong>
                    <small>Tahap Lanjut</small>
                </a>
            </article>
        </section>

        <section class="crm-label-strip">
            <?php foreach ($crmLabels as $label): ?>
                <a href="<?= esc($toggleLabelUrl($label['name'])) ?>" class="crm-label-filter-link <?= ($filters['label'] ?? '') === $label['name'] ? 'is-filter-active' : '' ?>" title="Filter Label <?= esc($label['name'], 'attr') ?>">
                    <span class="crm-label-badge <?= esc($label['class']) ?>"><?= esc($label['name']) ?></span>
                    <strong><?= esc((string) ($stats[$label['stat']] ?? 0)) ?></strong>
                </a>
            <?php endforeach; ?>
        </section>

        <!-- Short Filter Bar: Prioritas, Tahapan & Label (bisa dikombinasikan) -->
        <div class="crm-quick-filter-groups">
            <nav class="crm-quick-pills" aria-label="Filter Cepat Prioritas & Tahapan CRM">
                <a class="crm-quick-pill <?= ($filters['stage'] ?? '') === '' && ($filters['label'] ?? '') === '' && ($filters['unassigned'] ?? '') === '' && ($filters['prospect_priority'] ?? '') === '' ? 'is-active' : '' ?>" href="<?= esc($quickFilterUrl(['stage' => '', 'label' => '', 'unassigned' => '', 'prospect_priority' => ''])) ?>">
                    📋 Semua Data (<?= esc((string) ($stats['total'] ?? 0)) ?>)
                </a>
                <a class="crm-quick-pill <?= ($filters['prospect_priority'] ?? '') === 'priority' ? 'is-active' : '' ?>" href="<?= esc($quickFilterUrl(['prospect_priority' => ($filters['prospect_priority'] ?? '') === 'priority' ? '' : 'priority', 'unassigned' => ''])) ?>" style="<?= ($filters['prospect_priority'] ?? '') === 'priority' ? 'background:#d97706; color:#ffffff; border-color:#b45309;' : 'background:#fffbeb; color:#b45309; border-color:#f59e0b;' ?> font-weight:800;">
                    ⭐ Prospek Prioritas (<?= esc((string) ($stats['prospect_priority'] ?? 0)) ?>)
                </a>
                <a class="crm-quick-pill <?= ($filters['prospect_priority'] ?? '') === 'nurture' ? 'is-active' : '' ?>" href="<?= esc($quickFilterUrl(['prospect_priority' => ($filters['prospect_priority'] ?? '') === 'nurture' ? '' : 'nurture', 'unassigned' => ''])) ?>" style="<?= ($filters['prospect_priority'] ?? '') === 'nurture' ? 'background:#475569; color:#ffffff; border-color:#334155;' : 'background:#f8fafc; color:#475569; border-color:#cbd5e1;' ?> font-weight:700;">
                    🕒 Follow-up Lanjutan (<?= esc((string) ($stats['prospect_nurture'] ?? 0)) ?>)
                </a>
                <span class="crm-quick-group-label">| Tahapan:</span>
                <a class="crm-quick-pill <?= ($filters['stage'] ?? '') === 'Tahap 1' ? 'is-active' : '' ?>" href="<?= esc($toggleStageUrl('Tahap 1')) ?>">
                    ⚡ Tahap 1 (<?= esc((string) ($stats['stage1'] ?? 0)) ?>)
                </a>
                <a class="crm-quick-pill <?= ($filters['stage'] ?? '') === 'Tahap 2' ? 'is-active' : '' ?>" href="<?= esc($toggleStageUrl('Tahap 2')) ?>">
                    💬 Tahap 2 (<?= esc((string) ($stats['stage2'] ?? 0)) ?>)
                </a>
                <a class="crm-quick-pill <?= ($filters['stage'] ?? '') === 'Tahap 3' ? 'is-active' : '' ?>" href="<?= esc($toggleStageUrl('Tahap 3')) ?>">
                    🎯 Tahap 3 (<?= esc((string) ($stats['stage3'] ?? 0)) ?>)
                </a>
                <?php if ($isAdmin): ?>
                    <a class="crm-quick-pill <?= ($filters['unassigned'] ?? '') === '1' ? 'is-active' : '' ?>" href="<?= esc($quickFilterUrl(['unassigned' => ($filters['unassigned'] ?? '') === '1' ? '' : '1'])) ?>">
                        ⏳ Belum Assign (<?= esc((string) ($stats['unassigned'] ?? 0)) ?>)
                    </a>
                <?php endif; ?>
            </nav>

            <nav class="crm-quick-pills" aria-label="Filter Cepat Label CRM">
                <span class="crm-quick-group-label">🏷️ Short Filter Label:</span>
                <a class="crm-quick-pill <?= ($filters['label'] ?? '') === 'Closing' ? 'is-active' : '' ?>" href="<?= esc($toggleLabelUrl('Closing')) ?>">
                    ✅ Closing (<?= esc((string) ($stats['closing'] ?? 0)) ?>)
                </a>
                <a class="crm-quick-pill <?= ($filters['label'] ?? '') === 'Minat/Tertarik' ? 'is-active' : '' ?>" href="<?= esc($toggleLabelUrl('Minat/Tertarik')) ?>">
                    🔥 Minat/Tertarik (<?= esc((string) ($stats['interested'] ?? 0)) ?>)
                </a>
                <a class="crm-quick-pill <?= ($filters['label'] ?? '') === 'Ragu-ragu' ? 'is-active' : '' ?>" href="<?= esc($toggleLabelUrl('Ragu-ragu')) ?>">
                    🤔 Ragu-ragu (<?= esc((string) ($stats['hesitant'] ?? 0)) ?>)
                </a>
                <a class="crm-quick-pill <?= ($filters['label'] ?? '') === 'Menolak' ? 'is-active' : '' ?>" href="<?= esc($toggleLabelUrl('Menolak')) ?>">
                    ❌ Menolak (<?= esc((string) ($stats['rejected'] ?? 0)) ?>)
                </a>
                <a class="crm-quick-pill <?= ($filters['label'] ?? '') === 'Tidak Merespon' ? 'is-active' : '' ?>" href="<?= esc($toggleLabelUrl('Tidak Merespon')) ?>">
                    🔕 Tidak Merespon (<?= esc((string) ($stats['no_response'] ?? 0)) ?>)
                </a>
                <a class="crm-quick-pill <?= ($filters['label'] ?? '') === '__empty__' ? 'is-active' : '' ?>" href="<?= esc($toggleLabelUrl('__empty__')) ?>">
                    ⚪ Belum Ada Label (<?= esc((string) ($stats['unlabeled'] ?? 0)) ?>)
                </a>
                <?php if (($filters['stage'] ?? '') !== '' || ($filters['label'] ?? '') !== ''): ?>
                    <a class="crm-quick-pill" href="<?= esc($quickFilterUrl(['stage' => '', 'label' => ''])) ?>" style="background:#fef2f2; color:#b91c1c; border-color:#fecaca;">
                        ✕ Reset Tahap &amp; Label
                    </a>
                <?php endif; ?>
            </nav>
        </div>

        <?php if ($isAdmin): ?>
            <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; background:var(--surface, #ffffff); border:1px solid var(--line, #e2e8f0); border-radius:12px; padding:12px 16px; margin-bottom:16px; box-shadow:0 2px 6px rgba(15,23,42,0.04);">
                <div style="font-size:13px; font-weight:700; color:var(--ink, #1e293b); display:flex; align-items:center; gap:6px;">
                    <span>🛠️ Menu Pengelolaan Data &amp; User CRM:</span>
                    <span style="font-size:12px; font-weight:500; color:#64748b;">Klik tombol untuk membuka halaman khusus modifikasi</span>
                </div>
                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                    <a href="<?= site_url('crm/upload' . ($selectedPmbPeriod !== 'all' ? '?pmb_period=' . urlencode($selectedPmbPeriod) : '')) ?>" class="primary-button compact-button" style="background:#188a53; border-color:#188a53; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        📤 Upload Data Excel
                    </a>
                    <a href="<?= site_url('crm/upload-history') ?>" class="ghost-button compact-button" style="font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        📜 Riwayat Upload (<?= esc((string) ($batchCount ?? count($batches))) ?>)
                    </a>
                    <a href="<?= site_url('crm/users') ?>" class="ghost-button compact-button" style="font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        👥 Manajemen User (<?= esc((string) ($userCount ?? count($users))) ?>)
                    </a>
                </div>
            </div>

            <?php if ($agentDistribution !== []): ?>
                <?php
                    $totalAutoSharedScope = array_sum(array_map(static fn (array $r): int => (int) ($r['auto_assigned'] ?? 0), $agentDistribution));
                    $totalAssignedScope = array_sum(array_map(static fn (array $r): int => (int) ($r['assigned'] ?? 0), $agentDistribution));
                ?>
                <details style="background:var(--surface, #ffffff); border:1px solid var(--line, #e2e8f0); border-radius:12px; padding:12px 16px; margin-bottom:16px; box-shadow:0 2px 6px rgba(15,23,42,0.04);" <?= (! empty($autoAssignSummary) || ! empty($rebalanceSummary)) ? 'open' : '' ?>>
                    <summary style="cursor:pointer; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; font-size:13.5px; font-weight:800; color:var(--ink, #0f172a); list-style:none;">
                        <span>
                            ⚖️ Distribusi Data Agent &amp; Auto Assign (<?= esc((string) count($agentDistribution)) ?> Agent Aktif •
                            <span style="color:#059669;"><?= esc(number_format($totalAutoSharedScope, 0, ',', '.')) ?> dari Auto Assign</span> •
                            <?= esc(number_format($totalAssignedScope, 0, ',', '.')) ?> Total Ter-share)
                        </span>
                        <span style="font-size:12px; font-weight:600; color:#2563eb;">
                            Klik untuk buka/tutup rincian • Riwayat Auto Assign: <?= esc((string) $autoAssignHistoryCount) ?> sesi
                        </span>
                    </summary>
                    <div style="margin-top:12px; overflow-x:auto;">
                        <table style="width:100%; border-collapse:collapse; font-size:12.5px;">
                            <thead>
                                <tr style="background:#f8fafc; border-bottom:1px solid #e2e8f0; text-align:left; color:#475569;">
                                    <th style="padding:8px 10px;">Nama Agent</th>
                                    <th style="padding:8px 10px;">Kampus</th>
                                    <th style="padding:8px 10px;">Hasil Auto Assign</th>
                                    <th style="padding:8px 10px;">Assign Manual</th>
                                    <th style="padding:8px 10px;">Total Ter-share</th>
                                    <th style="padding:8px 10px;">Sudah Follow Up</th>
                                    <th style="padding:8px 10px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($agentDistribution as $distRow): ?>
                                    <tr style="border-bottom:1px solid #f1f5f9;">
                                        <td style="padding:8px 10px;"><strong><?= esc($distRow['name']) ?></strong></td>
                                        <td style="padding:8px 10px; color:#64748b;"><?= esc($distRow['campus'] !== '' ? $distRow['campus'] : '-') ?></td>
                                        <td style="padding:8px 10px;">
                                            <span style="display:inline-block; padding:2px 8px; border-radius:999px; background:#ecfdf5; color:#047857; font-weight:800; border:1px solid #a7f3d0;">
                                                <?= esc((string) ($distRow['auto_assigned'] ?? 0)) ?>
                                            </span>
                                        </td>
                                        <td style="padding:8px 10px; color:#475569;"><?= esc((string) ($distRow['manual_assigned'] ?? 0)) ?></td>
                                        <td style="padding:8px 10px;"><strong><?= esc((string) ($distRow['assigned'] ?? 0)) ?></strong></td>
                                        <td style="padding:8px 10px;"><?= esc((string) ($distRow['followed_up'] ?? 0)) ?> (<?= esc((string) ($distRow['follow_up_rate'] ?? 0)) ?>%)</td>
                                        <td style="padding:8px 10px;">
                                            <a href="<?= esc($quickFilterUrl(['agent_id' => (string) ($distRow['id'] ?? ''), 'unassigned' => ''])) ?>" class="ghost-button compact-button" style="font-size:11.5px; padding:4px 9px;">
                                                Lihat Data &rarr;
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <div style="margin-top:10px; display:flex; justify-content:flex-end;">
                            <a href="<?= site_url('crm/monitoring?pmb_period=' . urlencode($selectedPmbPeriod) . '#riwayat-auto-assign') ?>" class="text-link" style="font-size:12px; font-weight:700;">
                                Lihat Performa Lengkap &amp; Riwayat Auto Assign per Sesi &rarr;
                            </a>
                        </div>
                    </div>
                </details>
            <?php endif; ?>
        <?php endif; ?>

        <div class="crm-main-grid">
            <section class="crm-board">
                <div class="crm-board-header">
                    <h2>Data Siswa CRM &amp; Follow-Up WhatsApp</h2>
                    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                        <div id="crm-wa-mode-switcher" class="crm-wa-mode-switcher" hidden title="Pilih cara membuka WhatsApp saat klik nomor di PC/Laptop">
                            <span class="crm-wa-mode-label">Mode WA:</span>
                            <button type="button" class="crm-wa-mode-btn" data-wa-mode="app" title="Langsung arahkan ke WhatsApp Desktop App yang sedang terbuka tanpa tab baru">
                                🖥️ WA Desktop App
                            </button>
                            <button type="button" class="crm-wa-mode-btn" data-wa-mode="web" title="Buka WhatsApp Web pada 1 tab yang sama (otomatis bila Ekstensi WA Web terpasang)">
                                🌐 WA Web (1 Tab)
                            </button>
                            <button type="button" class="crm-wa-mode-btn" data-wa-mode="copy" title="Salin nomor WA ke clipboard tanpa membuka tab baru (siap paste di WA Web)">
                                📋 Salin Nomor
                            </button>
                        </div>
                        <a href="<?= site_url('crm/export-excel?' . http_build_query($leadPagination['query'] ?? [])) ?>" class="primary-button compact-button" style="background:linear-gradient(135deg, #10b981, #059669); border-color:#059669; font-weight:700; text-decoration:none; display:inline-flex; align-items:center; gap:6px;">
                            📥 Download Excel CRM (<?= esc((string) $leadPagination['total']) ?>)
                        </a>
                        <?php if ($isAdmin): ?>
                            <div class="crm-board-actions">
                                <span data-crm-selected-count>0 dipilih</span>
                                <form id="crm-assign-form" action="<?= site_url('crm/leads/assign') ?>" method="post">
                                    <?= csrf_field() ?>
                                    <select class="control compact" name="agent_id" required>
                                        <option value="">Pilih Agent</option>
                                        <?php foreach ($agents as $agent): ?>
                                            <option value="<?= esc($agent['id']) ?>"><?= esc($agent['full_name'] . (! empty($agent['campus_name']) ? ' - ' . $agent['campus_name'] : '')) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
                                <button class="ghost-button compact-button" type="submit" form="crm-assign-form">Assign</button>
                                <form action="<?= site_url('crm/leads/auto-assign') ?>" method="post" class="inline-form" onsubmit="return confirm('Bagikan seluruh data unassigned secara rata ke setiap agent aktif sesuai kampus?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="pmb_period" value="<?= esc($selectedPmbPeriod, 'attr') ?>">
                                    <input type="hidden" name="event_id" value="<?= esc($filters['event_id'] ?? '', 'attr') ?>">
                                    <input type="hidden" name="campus_id" value="<?= esc($filters['campus_id'] ?? '', 'attr') ?>">
                                    <input type="hidden" name="return_url" value="<?= esc($currentListUrl, 'attr') ?>">
                                    <button class="crm-warning-button compact-button" type="submit" title="Bagikan data yang belum di-assign secara rata ke seluruh agent aktif sesuai kampus">⚖️ Auto Assign Rata</button>
                                </form>
                                <?php if ($canRebalance): ?>
                                    <form action="<?= site_url('crm/leads/rebalance') ?>" method="post" class="inline-form" onsubmit="return confirm('Khusus Superadmin &amp; Kepala Kampus: Bagi rata ulang beban data antar agent aktif?\n\nHanya data FRESH (Tahap 1 &amp; belum ada label/respon/chat) dari agent berlebih yang akan dipindahkan. Data yang sudah di-follow-up TIDAK akan dipindahkan.');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="pmb_period" value="<?= esc($selectedPmbPeriod, 'attr') ?>">
                                        <input type="hidden" name="event_id" value="<?= esc($filters['event_id'] ?? '', 'attr') ?>">
                                        <input type="hidden" name="campus_id" value="<?= esc($filters['campus_id'] ?? '', 'attr') ?>">
                                        <input type="hidden" name="return_url" value="<?= esc($currentListUrl, 'attr') ?>">
                                        <button class="primary-button compact-button" type="submit" style="background:#4f46e5; border-color:#4f46e5; font-weight:700;" title="Khusus Superadmin &amp; Kepala Kampus: Bagi rata ulang data fresh yang sudah terlanjur timpang antar agent">🔄 Bagi Rata Ulang</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div id="crm-wa-mode-tip" class="crm-wa-mode-tip" hidden></div>

                <form class="crm-filter-bar" action="<?= site_url('crm') ?>" method="get">
                    <select class="control" name="pmb_period">
                        <option value="all" <?= ($selectedPmbPeriod === 'all') ? 'selected' : '' ?>>Semua Klaster PMB</option>
                        <?php foreach ($availablePmbPeriods as $pKey => $pLabel): ?>
                            <option value="<?= esc($pKey, 'attr') ?>" <?= ($selectedPmbPeriod === $pKey) ? 'selected' : '' ?>><?= esc($pLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input class="control" type="search" name="q" placeholder="Cari nama/sekolah/WA..." value="<?= esc($filters['q'] ?? '') ?>">
                    <select class="control" name="campus_id">
                        <option value="">Semua Kampus</option>
                        <?php foreach ($campuses as $campus): ?>
                            <option value="<?= esc($campus['id']) ?>" <?= (string) ($filters['campus_id'] ?? '') === (string) $campus['id'] ? 'selected' : '' ?>><?= esc($campus['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select class="control" name="event_id">
                        <option value="">Semua Event</option>
                        <?php foreach ($events as $event): ?>
                            <option value="<?= esc($event['id']) ?>" <?= (string) ($filters['event_id'] ?? '') === (string) $event['id'] ? 'selected' : '' ?>>
                                <?= esc(($event['campus_name'] ?: 'Tanpa kampus') . ' - ' . $event['code'] . ' - ' . $event['title']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <select class="control" name="prospect_priority">
                        <option value="">Semua Prioritas Prospek</option>
                        <option value="priority" <?= ($filters['prospect_priority'] ?? '') === 'priority' ? 'selected' : '' ?>>⭐ Prospek Prioritas (Chat di Awal)</option>
                        <option value="nurture" <?= ($filters['prospect_priority'] ?? '') === 'nurture' ? 'selected' : '' ?>>🕒 Follow-up Lanjutan (Setelah Prospek)</option>
                    </select>
                    <select class="control" name="stage">
                        <option value="">Semua Tahap</option>
                        <?php foreach (['Tahap 1', 'Tahap 2', 'Tahap 3'] as $stage): ?>
                            <option value="<?= esc($stage) ?>" <?= ($filters['stage'] ?? '') === $stage ? 'selected' : '' ?>><?= esc($stage) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select class="control" name="label">
                        <option value="">Semua Label</option>
                        <option value="__empty__" <?= ($filters['label'] ?? '') === '__empty__' ? 'selected' : '' ?>>Belum Ada Label</option>
                        <?php foreach ($crmLabels as $label): ?>
                            <option value="<?= esc($label['name']) ?>" <?= ($filters['label'] ?? '') === $label['name'] ? 'selected' : '' ?>><?= esc($label['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select class="control" name="sort" aria-label="Urutkan Data">
                        <option value="">Urutkan: Terbaru</option>
                        <option value="oldest" <?= ($filters['sort'] ?? '') === 'oldest' ? 'selected' : '' ?>>Urutkan: Terlama</option>
                        <option value="stage_asc" <?= ($filters['sort'] ?? '') === 'stage_asc' ? 'selected' : '' ?>>Tahapan: 1 → 3</option>
                        <option value="stage_desc" <?= ($filters['sort'] ?? '') === 'stage_desc' ? 'selected' : '' ?>>Tahapan: 3 → 1</option>
                        <option value="label_asc" <?= ($filters['sort'] ?? '') === 'label_asc' ? 'selected' : '' ?>>Label: Closing → Kosong</option>
                        <option value="label_desc" <?= ($filters['sort'] ?? '') === 'label_desc' ? 'selected' : '' ?>>Label: Kosong → Closing</option>
                    </select>
                    <?php if ($isAdmin): ?>
                        <select class="control" name="agent_id">
                            <option value="">Semua Agent</option>
                            <?php foreach ($agents as $agent): ?>
                                <option value="<?= esc($agent['id']) ?>" <?= (string) ($filters['agent_id'] ?? '') === (string) $agent['id'] ? 'selected' : '' ?>><?= esc($agent['full_name'] . (! empty($agent['campus_name']) ? ' - ' . $agent['campus_name'] : '')) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <select class="control" name="school">
                        <option value="">Semua Sekolah</option>
                        <?php foreach ($schools as $school): ?>
                            <option value="<?= esc($school) ?>" <?= ($filters['school'] ?? '') === $school ? 'selected' : '' ?>><?= esc($school) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input class="control" type="date" name="from" value="<?= esc($filters['from'] ?? '') ?>">
                    <input class="control" type="date" name="to" value="<?= esc($filters['to'] ?? '') ?>">
                    <select class="control" name="batch_id">
                        <option value="">Semua Batch</option>
                        <?php foreach ($batches as $batch): ?>
                            <option value="<?= esc($batch['id']) ?>" <?= (string) ($filters['batch_id'] ?? '') === (string) $batch['id'] ? 'selected' : '' ?>><?= esc($batch['batch_code']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($isAdmin): ?>
                        <label class="crm-check-filter">
                            <input type="checkbox" name="unassigned" value="1" <?= ($filters['unassigned'] ?? '') === '1' ? 'checked' : '' ?>>
                            Unassigned
                        </label>
                    <?php endif; ?>
                    <div class="crm-filter-actions">
                        <button class="primary-button compact-button" type="submit">Filter</button>
                        <a class="ghost-button compact-button" href="<?= site_url('crm') ?>">Reset</a>
                    </div>
                </form>

                <div class="report-table-summary crm-table-summary">
                    <span><?= esc((string) $leadPagination['from']) ?>-<?= esc((string) $leadPagination['to']) ?> dari <?= esc((string) $leadPagination['total']) ?> data siswa CRM</span>
                    <span>Klik nomor WA untuk chat atau <strong>"✨ Saran Chat AI"</strong> untuk menyalin pesan</span>
                </div>

                <div class="crm-table-wrap">
                    <table class="crm-table">
                        <thead>
                            <tr>
                                <?php if ($isAdmin): ?>
                                    <th><input type="checkbox" data-crm-check-all aria-label="Pilih semua"></th>
                                <?php endif; ?>
                                <th>Nama Siswa</th>
                                <th>Asal Sekolah</th>
                                <th>WhatsApp &amp; Saran Chat</th>
                                <th>Event</th>
                                <th>Kampus</th>
                                <th>
                                    <a class="crm-th-sort <?= str_starts_with($currentSort, 'stage_') ? 'is-sorted' : '' ?>" href="<?= esc($quickFilterUrl(['sort' => $stageSortNext])) ?>" title="Urutkan berdasarkan Tahapan">
                                        <span>Tahap</span>
                                        <span><?= esc($stageSortIcon) ?></span>
                                    </a>
                                </th>
                                <th>
                                    <a class="crm-th-sort <?= str_starts_with($currentSort, 'label_') ? 'is-sorted' : '' ?>" href="<?= esc($quickFilterUrl(['sort' => $labelSortNext])) ?>" title="Urutkan berdasarkan Label">
                                        <span>Label</span>
                                        <span><?= esc($labelSortIcon) ?></span>
                                    </a>
                                </th>
                                <th>Alasan/Keterangan</th>
                                <th>Agent</th>
                                <th>Bukti Follow Up (Gambar)</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($leads as $lead): ?>
                                <?php
                                    $leadFormId = 'crm-lead-' . $lead['id'];
                                    $rowLogs = $leadLogsByLeadId[(int) $lead['id']] ?? [];
                                    $latestImageLog = null;
                                    foreach ($rowLogs as $rLog) {
                                        if (! empty($rLog['follow_up_image'])) {
                                            $latestImageLog = $rLog;
                                            break;
                                        }
                                    }
                                ?>
                                <tr id="crm-lead-row-<?= esc((string) $lead['id'], 'attr') ?>">
                                    <?php if ($isAdmin): ?>
                                        <td>
                                            <input form="crm-assign-form" type="checkbox" name="lead_ids[]" value="<?= esc($lead['id']) ?>" data-crm-row-check aria-label="Pilih <?= esc($lead['student_name'], 'attr') ?>">
                                        </td>
                                    <?php endif; ?>
                                    <td>
                                        <strong><?= esc($lead['student_name']) ?></strong>
                                        <?php if (! empty($lead['email'])): ?>
                                            <div style="font-size:11px; color:#64748b; margin-top:2px;">✉ <?= esc($lead['email']) ?></div>
                                        <?php endif; ?>
                                        <?php
                                            $isLeadPriority = ($lead['prospect_status'] ?? '') === 'priority'
                                                || str_contains((string) ($lead['notes'] ?? ''), 'PROSPEK PRIORITAS');
                                            $isLeadNurture = ($lead['prospect_status'] ?? '') === 'nurture'
                                                || str_contains((string) ($lead['notes'] ?? ''), 'FOLLOW UP LANJUTAN');
                                        ?>
                                        <?php if ($isLeadPriority): ?>
                                            <div style="margin-top:4px;">
                                                <span style="display:inline-flex; align-items:center; gap:4px; padding:2px 8px; border-radius:999px; background:#fef3c7; border:1px solid #f59e0b; color:#92400e; font-size:10.5px; font-weight:800; white-space:nowrap;">
                                                    ⭐ Prospek Prioritas (Chat Diawal)
                                                </span>
                                            </div>
                                        <?php elseif ($isLeadNurture): ?>
                                            <div style="margin-top:4px;">
                                                <span style="display:inline-flex; align-items:center; gap:4px; padding:2px 8px; border-radius:999px; background:#f1f5f9; border:1px solid #cbd5e1; color:#475569; font-size:10.5px; font-weight:700; white-space:nowrap;">
                                                    🕒 Follow-up Lanjutan (Setelah Prospek)
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div><?= esc($lead['school_origin'] ?: '-') ?></div>
                                        <?php if (! empty($lead['participant_status'])): ?>
                                            <div style="margin-top:3px;">
                                                <span style="display:inline-block; padding:1px 6px; border-radius:6px; background:#eff6ff; color:#1d4ed8; font-size:10px; font-weight:700; border:1px solid #bfdbfe;">
                                                    <?= esc($lead['participant_status']) ?><?= ($lead['participant_status'] === 'Siswa' && ! empty($lead['student_class'])) ? ' (Kelas ' . esc($lead['student_class']) . ')' : '' ?>
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                        <div style="margin-top:3px;">
                                            <span style="display:inline-flex; align-items:center; gap:3px; padding:1px 6px; border-radius:6px; background:#f0fdf4; color:#15803d; font-size:10px; font-weight:700; border:1px solid #bbf7d0;" title="Klaster Masa PMB">
                                                🎯 <?= esc($lead['pmb_period'] ?? 'September 2025 - September 2026') ?>
                                            </span>
                                        </div>
                                    </td>
                                    <?php
                                        $rawWhatsapp = preg_replace('/\D+/', '', (string) ($lead['whatsapp'] ?? '')) ?? '';
                                        $whatsappLinkNumber = str_starts_with($rawWhatsapp, '0')
                                            ? '62' . substr($rawWhatsapp, 1)
                                            : (str_starts_with($rawWhatsapp, '8') ? '62' . $rawWhatsapp : $rawWhatsapp);
                                    ?>
                                    <td>
                                        <div class="crm-wa-action-group">
                                            <?php if ($whatsappLinkNumber !== ''): ?>
                                                <a
                                                    class="crm-wa-direct-link"
                                                    href="https://wa.me/<?= esc($whatsappLinkNumber) ?>"
                                                    data-wa-phone="<?= esc($whatsappLinkNumber, 'attr') ?>"
                                                    target="_blank"
                                                    rel="noopener"
                                                    title="Buka WhatsApp"
                                                >
                                                    <span>📱 <?= esc($lead['whatsapp']) ?> ↗</span>
                                                </a>
                                            <?php else: ?>
                                                <small style="color:#94a3b8;text-align:center;">No WA belum diisi</small>
                                            <?php endif; ?>
                                            <button
                                                type="button"
                                                class="crm-wa-workspace-btn"
                                                data-open-wa-workspace="<?= esc((string) $lead['id'], 'attr') ?>"
                                                title="Buka Saran Chat AI (Salin Pesan)"
                                            >
                                                <span>✨ Saran Chat AI</span>
                                            </button>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if (! empty($lead['event_code'])): ?>
                                            <a class="text-link" href="<?= site_url('events/' . $lead['event_code']) ?>"><?= esc($lead['event_code']) ?></a>
                                            <small><?= esc($lead['event_title'] ?? '') ?></small>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td><?= esc($lead['campus_name'] ?: '-') ?></td>
                                    <td>
                                        <select class="crm-inline-select crm-stage-select" id="crm-row-stage-<?= esc((string) $lead['id'], 'attr') ?>" form="<?= esc($leadFormId) ?>" name="stage" data-crm-stage-select data-crm-lead-form="<?= esc($leadFormId, 'attr') ?>">
                                            <?php foreach (['Tahap 1', 'Tahap 2', 'Tahap 3'] as $stage): ?>
                                                <option <?= ($lead['stage'] ?? '') === $stage ? 'selected' : '' ?>><?= esc($stage) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <select class="crm-inline-select" id="crm-row-label-<?= esc((string) $lead['id'], 'attr') ?>" form="<?= esc($leadFormId) ?>" name="label" data-crm-label-select data-crm-lead-form="<?= esc($leadFormId, 'attr') ?>">
                                            <option value="">-</option>
                                            <?php foreach ($crmLabels as $label): ?>
                                                <option value="<?= esc($label['name']) ?>" <?= ($lead['label'] ?? '') === $label['name'] ? 'selected' : '' ?>><?= esc($label['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <?php
                                            $labelReasonActive = in_array(($lead['stage'] ?? ''), ['Tahap 2', 'Tahap 3'], true)
                                                && in_array(($lead['label'] ?? ''), ['Minat/Tertarik', 'Ragu-ragu', 'Menolak'], true);
                                        ?>
                                        <textarea
                                            class="crm-label-reason"
                                            id="crm-row-reason-<?= esc((string) $lead['id'], 'attr') ?>"
                                            form="<?= esc($leadFormId) ?>"
                                            name="rejection_reason"
                                            rows="2"
                                            placeholder="Alasan atau keterangan"
                                            aria-label="Alasan atau keterangan label"
                                            data-crm-label-reason
                                            data-crm-lead-form="<?= esc($leadFormId, 'attr') ?>"
                                            <?= $labelReasonActive ? '' : 'disabled' ?>
                                        ><?= esc($lead['rejection_reason'] ?? '') ?></textarea>
                                    </td>
                                    <td>
                                        <?php if ($isAdmin): ?>
                                            <select class="crm-inline-select" form="<?= esc($leadFormId) ?>" name="agent_id">
                                                <option value="">Belum assign</option>
                                                <?php foreach ($agents as $agent): ?>
                                                    <option value="<?= esc($agent['id']) ?>" <?= (string) ($lead['agent_id'] ?? '') === (string) $agent['id'] ? 'selected' : '' ?>><?= esc($agent['full_name'] . (! empty($agent['campus_name']) ? ' - ' . $agent['campus_name'] : '')) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php else: ?>
                                            <?= esc($lead['agent_name'] ?: '-') ?>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="crm-proof-cell" id="crm-proof-cell-<?= esc((string) $lead['id'], 'attr') ?>">
                                            <div class="crm-proof-thumb-row" id="crm-proof-thumbs-<?= esc((string) $lead['id'], 'attr') ?>">
                                                <?php if ($latestImageLog !== null): ?>
                                                    <a href="<?= site_url('crm/logs/' . $latestImageLog['id'] . '/image') ?>" target="_blank" rel="noopener" title="Klik untuk melihat gambar bukti chat penuh">
                                                        <img class="crm-proof-thumb" src="<?= site_url('crm/logs/' . $latestImageLog['id'] . '/image') ?>" alt="Bukti Chat">
                                                    </a>
                                                    <span style="font-size:11px;color:#059669;font-weight:700;">✔ Tersimpan</span>
                                                <?php else: ?>
                                                    <span style="font-size:11px;color:#94a3b8;">Belum ada bukti</span>
                                                <?php endif; ?>
                                            </div>
                                            <button
                                                type="button"
                                                class="crm-proof-capture-btn"
                                                data-open-wa-workspace="<?= esc((string) $lead['id'], 'attr') ?>"
                                            >
                                                📎 Bukti / Update
                                            </button>
                                            <label class="crm-follow-up-upload" style="margin-top:2px;">
                                                <span>Upload File JPG/PNG</span>
                                                <input
                                                    form="<?= esc($leadFormId, 'attr') ?>"
                                                    type="file"
                                                    name="follow_up_image"
                                                    accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                                                    aria-label="Upload bukti follow-up <?= esc($lead['student_name'], 'attr') ?>"
                                                >
                                            </label>
                                        </div>
                                    </td>
                                    <td>
                                        <form id="<?= esc($leadFormId) ?>" action="<?= site_url('crm/leads/' . $lead['id'] . '/update') ?>" method="post" enctype="multipart/form-data" class="crm-row-action">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="return_url" value="<?= esc($currentListUrl, 'attr') ?>">
                                            <input type="hidden" name="notes" id="crm-row-notes-<?= esc((string) $lead['id'], 'attr') ?>" value="<?= esc($lead['notes'] ?? '', 'attr') ?>">
                                            <button class="crm-icon-action crm-save" type="submit" aria-label="Simpan">OK</button>
                                            <span class="crm-row-save-status" id="crm-row-save-status-<?= esc((string) $lead['id'], 'attr') ?>"></span>
                                        </form>
                                        <?php if ($isAdmin): ?>
                                            <form action="<?= site_url('crm/leads/' . $lead['id'] . '/delete') ?>" method="post" class="crm-row-action">
                                                <?= csrf_field() ?>
                                                <button class="crm-icon-action crm-delete" type="submit" aria-label="Hapus">DEL</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr class="crm-lead-row-log">
                                    <td colspan="<?= $isAdmin ? '12' : '11' ?>">
                                        <details class="crm-row-log-details" id="crm-row-details-<?= esc((string) $lead['id'], 'attr') ?>">
                                            <summary>Riwayat follow-up & bukti chat baris ini (<span id="crm-row-log-count-<?= esc((string) $lead['id'], 'attr') ?>"><?= esc((string) count($rowLogs)) ?></span> terbaru)</summary>
                                            <div class="crm-row-log-list" id="crm-row-log-list-<?= esc((string) $lead['id'], 'attr') ?>">
                                                <?php foreach ($rowLogs as $log): ?>
                                                    <article class="crm-row-log-item">
                                                        <div>
                                                            <strong><?= esc($log['summary'] ?: 'Data CRM diperbarui.') ?></strong>
                                                            <?php if (! empty($log['new_rejection_reason'])): ?>
                                                                <small>Alasan: <?= esc($log['new_rejection_reason']) ?></small>
                                                            <?php endif; ?>
                                                            <small>
                                                                <?= esc($log['actor_name'] ?: 'User CRM') ?> -
                                                                <?= esc(! empty($log['created_at']) ? date('d M Y, H.i', strtotime($log['created_at'])) : '-') ?>
                                                            </small>
                                                        </div>
                                                        <?php if (! empty($log['follow_up_image'])): ?>
                                                            <a class="crm-follow-up-preview" href="<?= site_url('crm/logs/' . $log['id'] . '/image') ?>" target="_blank" rel="noopener">
                                                                <img src="<?= site_url('crm/logs/' . $log['id'] . '/image') ?>" alt="Bukti hasil follow-up">
                                                                <span>Lihat bukti</span>
                                                            </a>
                                                        <?php endif; ?>
                                                    </article>
                                                <?php endforeach; ?>
                                                <?php if ($rowLogs === []): ?>
                                                    <p class="crm-log-empty">Belum ada follow-up pada baris ini.</p>
                                                <?php endif; ?>
                                            </div>
                                        </details>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if ($leads === []): ?>
                                <tr>
                                    <td colspan="<?= $isAdmin ? '12' : '11' ?>" class="crm-empty">Belum ada data calon pendaftar.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (($leadPagination['totalPages'] ?? 1) > 1): ?>
                    <nav class="pagination-bar crm-pagination-bar" aria-label="Navigasi data siswa CRM">
                        <a
                            class="ghost-button compact-button <?= ($leadPagination['current'] ?? 1) <= 1 ? 'is-disabled' : '' ?>"
                            href="<?= ($leadPagination['current'] ?? 1) <= 1 ? '#' : esc($leadPageUrl((int) $leadPagination['current'] - 1)) ?>"
                        >Sebelumnya</a>
                        <div class="pagination-pages">
                            <?php for ($page = 1; $page <= (int) $leadPagination['totalPages']; $page++): ?>
                                <?php if ($page === 1 || $page === (int) $leadPagination['totalPages'] || abs($page - (int) $leadPagination['current']) <= 2): ?>
                                    <a
                                        class="ghost-button compact-button <?= $page === (int) $leadPagination['current'] ? 'is-active' : '' ?>"
                                        href="<?= esc($leadPageUrl($page)) ?>"
                                    ><?= esc((string) $page) ?></a>
                                <?php elseif (abs($page - (int) $leadPagination['current']) === 3): ?>
                                    <span class="pagination-ellipsis">...</span>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                        <a
                            class="ghost-button compact-button <?= ($leadPagination['current'] ?? 1) >= ($leadPagination['totalPages'] ?? 1) ? 'is-disabled' : '' ?>"
                            href="<?= ($leadPagination['current'] ?? 1) >= ($leadPagination['totalPages'] ?? 1) ? '#' : esc($leadPageUrl((int) $leadPagination['current'] + 1)) ?>"
                        >Berikutnya</a>
                    </nav>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <!-- In-App Saran Chat AI & CRM Follow-Up Slide-Over Drawer (Tanpa Bubble Chat) -->
    <div class="crm-wa-drawer" id="crm-wa-drawer" hidden>
        <div class="crm-wa-drawer-panel" role="dialog" aria-modal="true" aria-labelledby="crm-wa-student-name">
            <header class="crm-wa-drawer-header">
                <div class="crm-wa-user-info">
                    <div class="crm-wa-avatar" id="crm-wa-avatar">S</div>
                    <div class="crm-wa-user-meta">
                        <h3>
                            <span id="crm-wa-student-name">Nama Siswa</span>
                            <span id="crm-wa-stage-badge" style="background:rgba(255,255,255,0.2);font-size:11px;padding:2px 8px;border-radius:999px;">Tahap 1</span>
                            <span id="crm-wa-prospect-badge" style="display:none;font-size:11px;padding:2px 8px;border-radius:999px;font-weight:700;"></span>
                        </h3>
                        <p id="crm-wa-student-sub">Sekolah • No WA • Event • Kampus</p>
                    </div>
                </div>
                <div class="crm-wa-header-actions">
                    <button type="button" class="crm-wa-close-btn" id="crm-wa-close-btn">✕ Tutup</button>
                </div>
            </header>

            <div class="crm-wa-body">
                <!-- Left Column: Saran Chat AI + Draft Pesan WhatsApp + Analisis Balasan -->
                <section class="crm-wa-suggest-col">
                    <div class="crm-wa-chat-subbar">
                        <span>✨ <strong>Saran Chat AI &amp; Draft Pesan</strong> (Salin saran pesan lalu tempel di WhatsApp)</span>
                        <span id="crm-wa-status-toast" style="color:#059669;font-weight:700;"></span>
                    </div>

                    <!-- 1. AI Smart Script Generator -->
                    <div class="crm-wa-card">
                        <div class="crm-wa-card-title">
                            <span>🤖 Saran Chat AI (Gemini AI)</span>
                            <small id="crm-ai-source-label" style="color:#059669;font-weight:700;font-size:11px;">Siap</small>
                        </div>
                        <div class="crm-ai-intent-grid">
                            <button type="button" class="crm-ai-intent-btn is-active" data-ai-intent="sapaan_awal">👋 Sapaan Awal Tahap 1</button>
                            <button type="button" class="crm-ai-intent-btn" data-ai-intent="follow_up_minat">🔥 Follow-Up Siswa Minat</button>
                            <button type="button" class="crm-ai-intent-btn" data-ai-intent="atasi_ragu">🤝 Atasi Siswa Ragu-ragu</button>
                            <button type="button" class="crm-ai-intent-btn" data-ai-intent="info_beasiswa">🎓 Info Beasiswa &amp; Promo</button>
                            <button type="button" class="crm-ai-intent-btn" data-ai-intent="reengage">🔔 Sapa Ulang (Belum Respon)</button>
                            <button type="button" class="crm-ai-intent-btn" data-ai-intent="closing_daftar">🏆 Panduan Daftar / Closing</button>
                        </div>
                        <div style="display:flex;gap:6px;">
                            <input
                                type="text"
                                id="crm-ai-custom-prompt"
                                class="control"
                                style="flex:1;font-size:12px;padding:6px 10px;"
                                placeholder="Instruksi tambahan ke AI (opsional, cth: tawarkan kelas sore)..."
                            >
                            <button type="button" class="crm-ai-btn" id="crm-ai-generate-msg-btn" style="padding:6px 12px;font-size:12px;">
                                ✨ Buat Saran Chat AI
                            </button>
                        </div>
                        <div id="crm-ai-strategy-tip" style="margin-top:7px;font-size:11.5px;color:#065f46;background:#ecfdf5;padding:6px 9px;border-radius:7px;border:1px solid #a7f3d0;">Tips AI: Pilih skenario di atas untuk menyusun saran pesan WhatsApp yang dipersonalisasi bagi siswa ini.</div>
                        <div class="crm-ai-variants-list" id="crm-ai-variants-list"></div>
                    </div>

                    <!-- 2. Draft Pesan WhatsApp Siap Salin -->
                    <div class="crm-wa-card" style="background:#ffffff;">
                        <div class="crm-wa-card-title">
                            <span>✍️ Draft Saran Pesan</span>
                            <small style="color:#64748b;font-size:11px;">Edit seperlunya lalu salin pesan ke WhatsApp</small>
                        </div>
                        <textarea
                            id="crm-wa-message-input"
                            class="crm-wa-textarea"
                            placeholder="Pilih salah satu Saran Chat AI di atas atau ketik draft pesan di sini lalu salin..."
                        ></textarea>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px;">
                            <button type="button" class="crm-wa-btn-send-wa" id="crm-wa-copy-msg-btn" title="Salin pesan ke clipboard">
                                📋 Salin Pesan
                            </button>
                            <button type="button" class="crm-wa-direct-link" id="crm-wa-open-chat-btn" style="cursor:pointer;padding:8px 14px;font-size:12.5px;" title="Buka chat WhatsApp siswa dengan isi draft pesan sesuai Mode WA aktif">
                                💬 Kirim ke WhatsApp
                            </button>
                        </div>
                    </div>

                    <!-- 3. AI Reply Analyzer & Status Recommender -->
                    <div class="crm-wa-card">
                        <div class="crm-wa-card-title">
                            <span>🧠 AI Analisis Balasan Siswa</span>
                            <button type="button" class="crm-ai-use-btn" id="crm-ai-analyze-btn" style="background:#0f766e;padding:5px 10px;">
                                🔍 Analisis Balasan
                            </button>
                        </div>
                        <textarea
                            id="crm-ai-reply-input"
                            class="control"
                            rows="2"
                            style="font-size:12px;margin-bottom:8px;"
                            placeholder="Tempel (paste) balasan WhatsApp siswa di sini jika ingin AI menyarankan Tahap, Label, Alasan &amp; balasan lanjutannya..."
                        ></textarea>
                        <div id="crm-ai-analysis-box" style="font-size:12px;color:#475569;">
                            Tempel balasan WhatsApp dari siswa di atas lalu klik <strong>"🔍 Analisis Balasan"</strong> agar AI merekomendasikan Tahap, Label, Alasan, dan Saran Balasan secara otomatis.
                        </div>
                    </div>
                </section>

                <!-- Right Column: Status CRM & Upload Bukti Screenshot -->
                <section class="crm-wa-ai-col">
                    <div class="crm-wa-card" style="border-color:#93c5fd;background:#eff6ff;">
                        <div class="crm-wa-card-title">
                            <span>💾 Simpan Status CRM &amp; Bukti Screenshot</span>
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:8px;">
                            <label style="font-size:12px;font-weight:700;color:#1e293b;">
                                Tahap Follow-Up
                                <select id="crm-wa-form-stage" class="control" style="margin-top:3px;font-size:12.5px;">
                                    <option value="Tahap 1">Tahap 1</option>
                                    <option value="Tahap 2">Tahap 2</option>
                                    <option value="Tahap 3">Tahap 3</option>
                                </select>
                            </label>
                            <label style="font-size:12px;font-weight:700;color:#1e293b;">
                                Label Hasil
                                <select id="crm-wa-form-label" class="control" style="margin-top:3px;font-size:12.5px;">
                                    <option value="">- Pilih Label -</option>
                                    <option value="Closing">Closing</option>
                                    <option value="Minat/Tertarik">Minat/Tertarik</option>
                                    <option value="Ragu-ragu">Ragu-ragu</option>
                                    <option value="Menolak">Menolak</option>
                                    <option value="Tidak Merespon">Tidak Merespon</option>
                                </select>
                            </label>
                        </div>
                        <label style="font-size:12px;font-weight:700;color:#1e293b;display:block;margin-bottom:8px;">
                            Alasan / Keterangan Hasil Follow-Up
                            <textarea id="crm-wa-form-reason" class="control" rows="2" style="margin-top:3px;font-size:12px;" placeholder="Alasan minat, ragu-ragu, menolak, atau keterangan hasil chat..."></textarea>
                        </label>
                        <label style="font-size:12px;font-weight:700;color:#1e293b;display:block;margin-bottom:8px;">
                            Catatan Internal Agent
                            <input type="text" id="crm-wa-form-notes" class="control" style="margin-top:3px;font-size:12px;" placeholder="Catatan tambahan...">
                        </label>

                        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
                            <label class="crm-wa-secondary-btn" style="margin:0;">
                                📁 Upload Screenshot (JPG/PNG)
                                <input type="file" id="crm-wa-file-input" accept=".jpg,.jpeg,.png,image/jpeg,image/png" hidden>
                            </label>
                            <small style="color:#475569;font-size:11px;">Atau tekan <strong>Ctrl+V</strong> untuk tempel screenshot</small>
                        </div>

                        <div class="crm-image-preview-box" id="crm-wa-image-preview-box">
                            <div style="font-size:11.5px;color:#475569;font-weight:600;" id="crm-wa-preview-caption">
                                Belum ada gambar bukti dipilih. Pilih file JPG/PNG atau tekan <strong>Ctrl+V</strong> untuk menempel screenshot WA (opsional).
                            </div>
                            <img id="crm-wa-preview-img" src="" alt="Preview Bukti Chat" hidden>
                        </div>

                        <div style="display:flex;gap:8px;margin-top:10px;">
                            <button type="button" class="crm-ai-btn" id="crm-wa-save-all-btn" style="flex:1;justify-content:center;padding:10px;">
                                ✅ Simpan Status &amp; Bukti ke CRM
                            </button>
                        </div>

                        <!-- Galeri Bukti Tersimpan -->
                        <div style="margin-top:12px;">
                            <strong style="font-size:11.5px;color:#1e293b;">📂 Galeri Bukti Follow-Up Siswa Ini:</strong>
                            <div class="crm-saved-gallery" id="crm-wa-saved-gallery"></div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>

    <div id="crm-global-toast" class="crm-global-toast" hidden role="status" aria-live="polite"></div>

    <dialog id="dialog-crm-wa-ext-guide" class="panel" style="max-width: 580px; width: 94%; border-radius: 14px; background: var(--surface, #ffffff); color: var(--ink, #1e293b); border: 1px solid var(--line, #cbd5e1); box-shadow: 0 18px 42px rgba(15, 23, 42, 0.32); padding: 20px 22px;">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; padding-bottom:10px; border-bottom:1px solid #e2e8f0;">
            <h3 style="margin:0; font-size:1.05rem; font-weight:800; color:#0f766e;">
                🧩 Cara Pasang Ekstensi WA Web (Chrome / Edge / Firefox)
            </h3>
            <button type="button" class="ghost-button compact-button" onclick="document.getElementById('dialog-crm-wa-ext-guide').close()">✕</button>
        </div>
        <p style="font-size:12.5px; color:#475569; margin:12px 0 6px; line-height:1.5;">
            Setelah aktif, setiap klik nomor WA di CRM akan <strong>langsung fokus &amp; pindah chat di tab WhatsApp Web yang sudah terbuka</strong> tanpa membuka tab baru.
        </p>
        <div style="font-size:12.5px; font-weight:800; color:#0f172a; margin-top:10px;">
            Google Chrome / Microsoft Edge (Permanen, cukup 1x per PC)
        </div>
        <ol class="crm-wa-ext-steps" style="margin-top:6px;">
            <li>Klik <strong>Download Chrome/Edge (.zip)</strong> lalu <strong>ekstrak (Extract All)</strong> ke folder tetap (misalnya <code>Documents\eventhub-crm-wa-helper</code>).</li>
            <li>
                Buka halaman ekstensi browser (klik untuk menyalin):
                <div style="display:flex; flex-wrap:wrap; gap:6px; margin-top:4px;">
                    <button type="button" class="crm-wa-code-copy" data-copy-text="chrome://extensions">chrome://extensions 📋</button>
                    <button type="button" class="crm-wa-code-copy" data-copy-text="edge://extensions">edge://extensions 📋</button>
                </div>
            </li>
            <li>Aktifkan sakelar <strong>Developer mode / Mode pengembang</strong> di pojok kanan atas.</li>
            <li>Klik <strong>Load unpacked / Muat yang dibongkar</strong>, lalu pilih folder <strong>eventhub-crm-wa-helper</strong> (yang berisi file <code>manifest.json</code>).</li>
        </ol>
        <div style="font-size:12.5px; font-weight:800; color:#9a3412; margin-top:10px;">
            🦊 Mozilla Firefox
        </div>
        <ol class="crm-wa-ext-steps" style="margin-top:6px;">
            <li>Klik <strong>Download Firefox (.zip)</strong> di bawah.</li>
            <li>
                <strong>Uji cepat (sementara):</strong> ekstrak ZIP, buka alamat di bawah, klik <strong>Load Temporary Add-on...</strong> lalu pilih <code>manifest.json</code>.
                <div style="display:flex; flex-wrap:wrap; gap:6px; margin-top:4px;">
                    <button type="button" class="crm-wa-code-copy" data-copy-text="about:debugging#/runtime/this-firefox">about:debugging#/runtime/this-firefox 📋</button>
                </div>
            </li>
            <li><strong>Pemasangan permanen di Firefox:</strong> unggah file <code>eventhub-crm-wa-helper-firefox.zip</code> (tanpa diekstrak) ke <strong>addons.mozilla.org/developers</strong> (gratis, mode <em>On your own / Unlisted</em>) untuk mendapatkan file <code>.xpi</code> resmi yang tetap aktif setelah Firefox ditutup.</li>
        </ol>
        <div style="background:#f0fdfa; border:1px solid #99f6e4; border-radius:8px; padding:9px 12px; font-size:12px; color:#115e59; margin-bottom:14px;">
            Setelah terpasang, <strong>refresh halaman CRM ini</strong>. Status otomatis berubah menjadi <strong>✅ Ekstensi WA Web Aktif</strong>.
        </div>
        <div style="display:flex; flex-wrap:wrap; justify-content:flex-end; gap:8px;">
            <a class="crm-wa-tip-btn" href="<?= site_url('crm/wa-extension/download') ?>" style="padding:8px 14px; font-size:12.5px;">
                ⬇️ Download Chrome/Edge (.zip)
            </a>
            <a class="crm-wa-tip-btn" href="<?= site_url('crm/wa-extension/download?browser=firefox') ?>" style="padding:8px 14px; font-size:12.5px; background:#ea580c; border-color:#c2410c;">
                🦊 Download Firefox (.zip)
            </a>
            <button type="button" class="ghost-button compact-button" onclick="document.getElementById('dialog-crm-wa-ext-guide').close()">Tutup</button>
        </div>
    </dialog>

    <script>
    (function () {
        const BASE_CRM_URL = <?= json_encode(rtrim(site_url('crm'), '/')) ?>;
        const WA_EXT_DOWNLOAD_URL = <?= json_encode(site_url('crm/wa-extension/download')) ?>;
        const CSRF_TOKEN = <?= json_encode(function_exists('csrf_hash') ? csrf_hash() : csrf_token()) ?>;
        const CSRF_NAME = <?= json_encode('_token') ?>;
        const WORKSPACE_STATS = <?= json_encode($stats) ?>;

        let activeLead = null;
        let activeIntent = 'sapaan_awal';
        let pendingBase64Image = '';

        const drawer = document.getElementById('crm-wa-drawer');
        const closeBtn = document.getElementById('crm-wa-close-btn');
        const avatarEl = document.getElementById('crm-wa-avatar');
        const studentNameEl = document.getElementById('crm-wa-student-name');
        const stageBadgeEl = document.getElementById('crm-wa-stage-badge');
        const prospectBadgeEl = document.getElementById('crm-wa-prospect-badge');
        const studentSubEl = document.getElementById('crm-wa-student-sub');
        const msgInput = document.getElementById('crm-wa-message-input');
        const copyMsgBtn = document.getElementById('crm-wa-copy-msg-btn');
        const fileInput = document.getElementById('crm-wa-file-input');
        const statusToast = document.getElementById('crm-wa-status-toast');
        const globalToast = document.getElementById('crm-global-toast');
        let globalToastTimer = null;

        const aiSourceLabel = document.getElementById('crm-ai-source-label');
        const aiCustomPrompt = document.getElementById('crm-ai-custom-prompt');
        const aiGenerateMsgBtn = document.getElementById('crm-ai-generate-msg-btn');
        const aiStrategyTip = document.getElementById('crm-ai-strategy-tip');
        const aiVariantsList = document.getElementById('crm-ai-variants-list');
        const aiReplyInput = document.getElementById('crm-ai-reply-input');
        const aiAnalyzeBtn = document.getElementById('crm-ai-analyze-btn');
        const aiAnalysisBox = document.getElementById('crm-ai-analysis-box');

        const formStage = document.getElementById('crm-wa-form-stage');
        const formLabel = document.getElementById('crm-wa-form-label');
        const formReason = document.getElementById('crm-wa-form-reason');
        const formNotes = document.getElementById('crm-wa-form-notes');
        const previewCaption = document.getElementById('crm-wa-preview-caption');
        const previewImg = document.getElementById('crm-wa-preview-img');
        const saveAllBtn = document.getElementById('crm-wa-save-all-btn');
        const savedGallery = document.getElementById('crm-wa-saved-gallery');

        function showToast(text, isError) {
            if (statusToast) {
                statusToast.textContent = text;
                statusToast.style.color = isError ? '#dc2626' : '#059669';
                setTimeout(() => {
                    if (statusToast.textContent === text) statusToast.textContent = '';
                }, 4500);
            }
            if (globalToast) {
                globalToast.textContent = text;
                globalToast.classList.toggle('is-error', Boolean(isError));
                globalToast.hidden = false;
                if (globalToastTimer) clearTimeout(globalToastTimer);
                globalToastTimer = setTimeout(() => {
                    globalToast.hidden = true;
                }, 3200);
            }
        }

        function postForm(url, dataObj) {
            const formData = new FormData();
            formData.append(CSRF_NAME, CSRF_TOKEN);
            formData.append('_token', CSRF_TOKEN);
            Object.keys(dataObj).forEach(k => {
                if (dataObj[k] !== undefined && dataObj[k] !== null) {
                    formData.append(k, dataObj[k]);
                }
            });
            return fetch(url, {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            }).then(r => r.json());
        }

        function escapeHtml(str) {
            const div = document.createElement('div');
            div.textContent = str == null ? '' : String(str);
            return div.innerHTML;
        }

        function copyTextToClipboard(text, successMsg) {
            if (!text) return;
            const notify = () => showToast(successMsg || '✓ Saran chat AI berhasil disalin!');
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(notify).catch(() => {
                    msgInput.value = text;
                    msgInput.select();
                    document.execCommand('copy');
                    notify();
                });
            } else {
                msgInput.value = text;
                msgInput.select();
                document.execCommand('copy');
                notify();
            }
        }

        function renderAiVariants(aiData) {
            if (!aiData) return;
            aiSourceLabel.textContent = aiData.ai_source || 'AI Ready';
            if (aiData.strategy_tip) {
                var cleanTip = (aiData.strategy_tip || '').replace(/^[^a-zA-Z0-9]+/, '').trim();
                aiStrategyTip.textContent = 'Tips AI: ' + cleanTip;
            }
            aiVariantsList.innerHTML = '';
            const variants = aiData.variants || [];
            variants.forEach((v, idx) => {
                const card = document.createElement('div');
                card.className = 'crm-ai-variant-item';
                const cleanText = (v.text || '').replace(/\*+([^*]+)\*+/g, '$1').replace(/\*/g, '').trim();
                card.innerHTML =
                    '<div class="crm-ai-variant-head">' +
                        '<span>' + escapeHtml(v.title || ('Variasi ' + (idx + 1))) + '</span>' +
                        '<div style="display:flex;gap:5px;">' +
                            '<button type="button" class="crm-ai-use-btn" data-copy-variant="' + idx + '">📋 Salin</button>' +
                        '</div>' +
                    '</div>' +
                    '<div class="crm-ai-variant-text">' + escapeHtml(cleanText) + '</div>';
                card.querySelector('[data-copy-variant]').addEventListener('click', () => {
                    msgInput.value = cleanText;
                    copyTextToClipboard(cleanText, '✓ Saran chat AI berhasil disalin ke clipboard!');
                });
                aiVariantsList.appendChild(card);
            });

            if (aiData.primary_message && msgInput.value.trim() === '') {
                msgInput.value = (aiData.primary_message || '').replace(/\*+([^*]+)\*+/g, '$1').replace(/\*/g, '').trim();
            }
        }

        function renderSavedGallery(logs) {
            savedGallery.innerHTML = '';
            const withImages = (logs || []).filter(l => l.image_url);
            if (withImages.length === 0) {
                savedGallery.innerHTML = '<small style="color:#64748b;grid-column:1/-1;">Belum ada gambar tersimpan.</small>';
                return;
            }
            withImages.forEach(log => {
                const item = document.createElement('div');
                item.className = 'crm-saved-gallery-item';
                item.innerHTML =
                    '<a href="' + escapeHtml(log.image_url) + '" target="_blank" rel="noopener">' +
                        '<img src="' + escapeHtml(log.image_url) + '" alt="Bukti Follow-Up">' +
                    '</a>' +
                    '<div style="margin-top:3px;">' + escapeHtml(log.formatted_time || '') + '</div>';
                savedGallery.appendChild(item);
            });
        }

        function updateTableRowDom(leadId, leadData, logs) {
            const stageSel = document.getElementById('crm-row-stage-' + leadId);
            const labelSel = document.getElementById('crm-row-label-' + leadId);
            const reasonTxt = document.getElementById('crm-row-reason-' + leadId);
            const notesInp = document.getElementById('crm-row-notes-' + leadId);
            if (stageSel && leadData.stage) stageSel.value = leadData.stage;
            if (labelSel && leadData.label !== undefined) labelSel.value = leadData.label || '';
            if (reasonTxt) {
                const active = ['Tahap 2', 'Tahap 3'].includes(leadData.stage) && ['Minat/Tertarik', 'Ragu-ragu', 'Menolak'].includes(leadData.label);
                reasonTxt.disabled = !active;
                reasonTxt.value = leadData.rejection_reason || '';
            }
            if (notesInp && leadData.notes !== undefined) notesInp.value = leadData.notes || '';

            if (logs && logs.length > 0) {
                const thumbsBox = document.getElementById('crm-proof-thumbs-' + leadId);
                const latestWithImg = logs.find(l => l.image_url);
                if (thumbsBox && latestWithImg) {
                    thumbsBox.innerHTML =
                        '<a href="' + escapeHtml(latestWithImg.image_url) + '" target="_blank" rel="noopener" title="Klik untuk melihat gambar bukti follow-up penuh">' +
                            '<img class="crm-proof-thumb" src="' + escapeHtml(latestWithImg.image_url) + '" alt="Bukti Follow-Up">' +
                        '</a>' +
                        '<span style="font-size:11px;color:#059669;font-weight:700;">✔ Tersimpan</span>';
                }
                const countEl = document.getElementById('crm-row-log-count-' + leadId);
                if (countEl) countEl.textContent = String(logs.length);
                const logListEl = document.getElementById('crm-row-log-list-' + leadId);
                if (logListEl) {
                    logListEl.innerHTML = logs.map(log =>
                        '<article class="crm-row-log-item">' +
                            '<div>' +
                                '<strong>' + escapeHtml(log.summary || 'Data CRM diperbarui.') + '</strong>' +
                                (log.new_rejection_reason ? '<small>Alasan: ' + escapeHtml(log.new_rejection_reason) + '</small>' : '') +
                                '<small>' + escapeHtml(log.actor_name || 'User CRM') + ' - ' + escapeHtml(log.formatted_time || '') + '</small>' +
                            '</div>' +
                            (log.image_url
                                ? '<a class="crm-follow-up-preview" href="' + escapeHtml(log.image_url) + '" target="_blank" rel="noopener"><img src="' + escapeHtml(log.image_url) + '" alt="Bukti hasil follow-up"><span>Lihat bukti</span></a>'
                                : '') +
                        '</article>'
                    ).join('');
                }
            }
        }

        function openWorkspace(leadId) {
            drawer.hidden = false;
            studentNameEl.textContent = 'Memuat data siswa...';
            pendingBase64Image = '';
            previewImg.hidden = true;
            previewCaption.innerHTML = 'Belum ada gambar bukti dipilih. Pilih file JPG/PNG atau tekan <strong>Ctrl+V</strong> untuk menempel screenshot WA (opsional).';
            if (aiReplyInput) aiReplyInput.value = '';
            if (aiVariantsList) aiVariantsList.innerHTML = '';

            fetch(BASE_CRM_URL + '/leads/' + leadId + '/chat', {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(r => r.json())
                .then(res => {
                    if (!res || !res.ok) {
                        showToast((res && res.message) || 'Gagal memuat data siswa.', true);
                        return;
                    }
                    activeLead = res.lead;

                    avatarEl.textContent = (activeLead.student_name || 'S').trim().charAt(0).toUpperCase();
                    studentNameEl.textContent = activeLead.student_name || 'Siswa';
                    stageBadgeEl.textContent = (activeLead.stage || 'Tahap 1') + (activeLead.label ? ' • ' + activeLead.label : '');
                    if (prospectBadgeEl) {
                        if (activeLead.prospect_status === 'priority') {
                            prospectBadgeEl.style.display = 'inline-block';
                            prospectBadgeEl.style.background = '#fef3c7';
                            prospectBadgeEl.style.color = '#92400e';
                            prospectBadgeEl.style.border = '1px solid #fde68a';
                            prospectBadgeEl.textContent = '⭐ Prospek Prioritas (Chat di Awal)';
                        } else if (activeLead.prospect_status === 'nurture') {
                            prospectBadgeEl.style.display = 'inline-block';
                            prospectBadgeEl.style.background = '#f1f5f9';
                            prospectBadgeEl.style.color = '#334155';
                            prospectBadgeEl.style.border = '1px solid #cbd5e1';
                            prospectBadgeEl.textContent = '🕒 Follow-up Lanjutan (Setelah Prospek)';
                        } else {
                            prospectBadgeEl.style.display = 'none';
                        }
                    }
                    let statusDesc = activeLead.participant_status || '';
                    if (statusDesc === 'Siswa' && activeLead.student_class) {
                        statusDesc += ' (Kelas ' + activeLead.student_class + ')';
                    }
                    studentSubEl.textContent = [
                        statusDesc,
                        activeLead.school_origin || 'Sekolah -',
                        activeLead.whatsapp || 'Tanpa No WA',
                        activeLead.email ? ('✉ ' + activeLead.email) : '',
                        activeLead.event_code ? (activeLead.event_code + ' - ' + activeLead.event_title) : '',
                        activeLead.campus_name || ''
                    ].filter(Boolean).join(' • ');

                    formStage.value = activeLead.stage || 'Tahap 1';
                    formLabel.value = activeLead.label || '';
                    formReason.value = activeLead.rejection_reason || '';
                    formNotes.value = activeLead.notes || '';

                    msgInput.value = '';
                    renderAiVariants(res.ai_quick);
                    renderSavedGallery(res.logs || []);
                })
                .catch(() => showToast('Gagal menghubungi server CRM.', true));
        }

        document.querySelectorAll('[data-open-wa-workspace]').forEach(btn => {
            btn.addEventListener('click', () => {
                const leadId = btn.getAttribute('data-open-wa-workspace');
                if (leadId) openWorkspace(leadId);
            });
        });

        closeBtn.addEventListener('click', () => { drawer.hidden = true; });
        drawer.addEventListener('click', e => {
            if (e.target === drawer) drawer.hidden = true;
        });

        if (copyMsgBtn) {
            copyMsgBtn.addEventListener('click', () => {
                const text = msgInput.value.trim();
                if (!text) {
                    showToast('Draft pesan masih kosong.', true);
                    return;
                }
                copyTextToClipboard(text, '✓ Draft pesan disalin ke clipboard!');
            });
        }

        function setPreviewImage(dataUrl, captionText) {
            pendingBase64Image = dataUrl;
            previewImg.src = dataUrl;
            previewImg.hidden = false;
            previewCaption.innerHTML = '<span style="color:#059669;font-weight:700;">✔ ' + escapeHtml(captionText) + '</span>';
        }

        function saveWorkspaceToCrm() {
            if (!activeLead) return;

            saveAllBtn.disabled = true;
            saveAllBtn.textContent = '⏳ Menyimpan ke CRM...';

            postForm(BASE_CRM_URL + '/leads/' + activeLead.id + '/save-chat-image', {
                stage: formStage.value,
                label: formLabel.value,
                rejection_reason: formReason.value,
                notes: formNotes.value,
                image_base64: pendingBase64Image,
                summary: pendingBase64Image
                    ? 'Bukti screenshot WhatsApp & status CRM disimpan'
                    : 'Status CRM diperbarui melalui panel Saran Chat & WA'
            })
                .then(res => {
                    saveAllBtn.disabled = false;
                    saveAllBtn.textContent = '✅ Simpan Status & Bukti ke CRM';
                    if (!res || !res.ok) {
                        showToast((res && res.message) || 'Gagal menyimpan ke CRM.', true);
                        return;
                    }
                    activeLead.stage = res.lead.stage;
                    activeLead.label = res.lead.label;
                    activeLead.rejection_reason = res.lead.rejection_reason;
                    activeLead.notes = res.lead.notes;
                    stageBadgeEl.textContent = res.lead.stage + (res.lead.label ? ' • ' + res.lead.label : '');
                    renderSavedGallery(res.logs || []);
                    updateTableRowDom(activeLead.id, res.lead, res.logs || []);
                    if (typeof window.__crmClearLeadDraft === 'function') {
                        window.__crmClearLeadDraft(activeLead.id);
                    }
                    showToast('✔ ' + (res.message || 'Tersimpan!'));
                })
                .catch(() => {
                    saveAllBtn.disabled = false;
                    saveAllBtn.textContent = '✅ Simpan Status & Bukti ke CRM';
                    showToast('Gagal menyimpan ke server.', true);
                });
        }

        saveAllBtn.addEventListener('click', saveWorkspaceToCrm);

        // File upload & Clipboard Paste (Ctrl+V) support for screenshots
        function handleImageFile(file) {
            if (!file) return;
            const reader = new FileReader();
            reader.onload = e => {
                if (e.target && typeof e.target.result === 'string') {
                    setPreviewImage(e.target.result, 'Screenshot berhasil dimuat! Klik Simpan untuk mengunggah ke Bukti CRM.');
                    showToast('✓ Gambar screenshot siap disimpan ke Bukti Follow-Up!');
                }
            };
            reader.readAsDataURL(file);
        }

        if (fileInput) {
            fileInput.addEventListener('change', () => {
                if (fileInput.files && fileInput.files[0]) {
                    handleImageFile(fileInput.files[0]);
                }
            });
        }

        window.addEventListener('paste', e => {
            if (drawer.hidden) return;
            const items = (e.clipboardData || e.originalEvent.clipboardData || {}).items || [];
            for (let i = 0; i < items.length; i++) {
                if (items[i].type && items[i].type.indexOf('image/') === 0) {
                    const blob = items[i].getAsFile();
                    handleImageFile(blob);
                    e.preventDefault();
                    break;
                }
            }
        });

        // AI Intent Buttons & Generate Message
        document.querySelectorAll('[data-ai-intent]').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('[data-ai-intent]').forEach(b => b.classList.remove('is-active'));
                btn.classList.add('is-active');
                activeIntent = btn.getAttribute('data-ai-intent') || 'sapaan_awal';
                triggerAiMessageGeneration();
            });
        });

        function triggerAiMessageGeneration() {
            if (!activeLead) return;
            aiGenerateMsgBtn.disabled = true;
            aiGenerateMsgBtn.textContent = '⏳ Menyusun...';
            postForm(BASE_CRM_URL + '/ai/assist', {
                mode: 'generate_message',
                lead_id: activeLead.id,
                intent: activeIntent,
                custom_prompt: aiCustomPrompt.value.trim()
            })
                .then(res => {
                    aiGenerateMsgBtn.disabled = false;
                    aiGenerateMsgBtn.textContent = '✨ Buat Saran Chat AI';
                    if (res && res.ok) {
                        renderAiVariants(res);
                        if (res.primary_message) {
                            msgInput.value = res.primary_message.replace(/\*+([^*]+)\*+/g, '$1').replace(/\*/g, '').trim();
                        }
                        showToast('✨ Saran pesan WhatsApp berhasil dibuat oleh AI!');
                    }
                })
                .catch(() => {
                    aiGenerateMsgBtn.disabled = false;
                    aiGenerateMsgBtn.textContent = '✨ Buat Saran Chat AI';
                });
        }

        aiGenerateMsgBtn.addEventListener('click', triggerAiMessageGeneration);

        // AI Analyze Reply & Auto-fill CRM Status
        aiAnalyzeBtn.addEventListener('click', () => {
            if (!activeLead) return;
            aiAnalyzeBtn.disabled = true;
            aiAnalyzeBtn.textContent = '⏳ Menganalisis...';
            const latestReply = aiReplyInput ? aiReplyInput.value.trim() : '';

            postForm(BASE_CRM_URL + '/ai/assist', {
                mode: 'analyze_reply',
                lead_id: activeLead.id,
                latest_reply: latestReply
            })
                .then(res => {
                    aiAnalyzeBtn.disabled = false;
                    aiAnalyzeBtn.textContent = '🔍 Analisis Balasan';
                    if (!res || !res.ok) return;

                    aiAnalysisBox.innerHTML =
                        '<div style="background:#ffffff;border:1px solid #a7f3d0;border-radius:8px;padding:10px;">' +
                            '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:5px;">' +
                                '<strong style="color:#065f46;">Sentimen: ' + escapeHtml(res.sentiment || '-') + '</strong>' +
                                '<span style="font-size:11px;background:#dcfce7;color:#166534;padding:2px 8px;border-radius:999px;font-weight:700;">' +
                                    escapeHtml(res.recommended_stage) + ' • ' + escapeHtml(res.recommended_label) +
                                '</span>' +
                            '</div>' +
                            '<p style="margin:0 0 6px;color:#334155;">' + escapeHtml(res.analysis_summary || '') + '</p>' +
                            '<p style="margin:0 0 8px;font-size:11.5px;color:#0f172a;"><strong>Alasan Direkomendasikan:</strong> ' + escapeHtml(res.recommended_reason || '-') + '</p>' +
                            '<div style="display:flex;gap:6px;flex-wrap:wrap;">' +
                                '<button type="button" class="crm-ai-use-btn" id="crm-ai-apply-status-btn" style="background:#059669;">✅ Terapkan Status & Alasan ke Form CRM</button>' +
                                '<button type="button" class="crm-ai-use-btn" id="crm-ai-apply-reply-btn">💬 Gunakan Saran Balasan AI</button>' +
                            '</div>' +
                        '</div>';

                    const applyStatusBtn = document.getElementById('crm-ai-apply-status-btn');
                    if (applyStatusBtn) {
                        applyStatusBtn.addEventListener('click', () => {
                            if (res.recommended_stage) formStage.value = res.recommended_stage;
                            if (res.recommended_label) formLabel.value = res.recommended_label;
                            if (res.recommended_reason) formReason.value = res.recommended_reason;
                            showToast('✓ Rekomendasi Tahap, Label & Alasan diterapkan ke form CRM!');
                        });
                    }
                    const applyReplyBtn = document.getElementById('crm-ai-apply-reply-btn');
                    if (applyReplyBtn && res.suggested_reply) {
                        applyReplyBtn.addEventListener('click', () => {
                            msgInput.value = res.suggested_reply;
                            msgInput.focus();
                            showToast('✓ Saran balasan AI dimasukkan ke Draft Pesan!');
                        });
                    }
                })
                .catch(() => {
                    aiAnalyzeBtn.disabled = false;
                    aiAnalyzeBtn.textContent = '🔍 Analisis Balasan';
                });
        });

        // Top Banner AI Workspace Strategy Insight
        const workspaceBtn = document.getElementById('crm-ai-workspace-btn');
        const workspaceQuestion = document.getElementById('crm-ai-workspace-question');
        if (workspaceBtn) {
            workspaceBtn.addEventListener('click', () => {
                workspaceBtn.disabled = true;
                workspaceBtn.textContent = '⏳ Menganalisis...';
                postForm(BASE_CRM_URL + '/ai/assist', {
                    mode: 'workspace_insight',
                    stats_json: JSON.stringify(WORKSPACE_STATS),
                    custom_prompt: workspaceQuestion ? workspaceQuestion.value.trim() : ''
                })
                    .then(res => {
                        workspaceBtn.disabled = false;
                        workspaceBtn.textContent = '✨ Analisis Strategi AI';
                        if (!res || !res.ok) return;
                        const headlineEl = document.getElementById('crm-ai-headline');
                        const subEl = document.getElementById('crm-ai-subtext');
                        const cardsEl = document.getElementById('crm-ai-insight-cards');
                        if (headlineEl && res.headline) {
                            headlineEl.textContent = '🤖 [' + (res.ai_source || 'AI') + '] ' + res.headline;
                        }
                        if (subEl && res.custom_answer) {
                            subEl.innerHTML = '<strong>Jawaban AI:</strong> ' + escapeHtml(res.custom_answer);
                        }
                        if (cardsEl && Array.isArray(res.priorities) && res.priorities.length > 0) {
                            cardsEl.innerHTML = res.priorities.map((p, idx) =>
                                '<div class="crm-ai-priority-card"><strong>Langkah ' + (idx + 1) + ':</strong> ' + escapeHtml(p) + '</div>'
                            ).join('');
                        }
                    })
                    .catch(() => {
                        workspaceBtn.disabled = false;
                        workspaceBtn.textContent = '✨ Analisis Strategi AI';
                    });
            });
        }

        // Inline Row AJAX Save + localStorage Draft Persistence across refreshes
        const DRAFT_PREFIX = 'crm_lead_draft_';
        function setRowStatus(leadId, text, statusClass) {
            const el = document.getElementById('crm-row-save-status-' + leadId);
            if (!el) return;
            el.className = 'crm-row-save-status' + (statusClass ? ' ' + statusClass : '');
            el.textContent = text || '';
        }

        function getRowControls(leadId) {
            return {
                form: document.getElementById('crm-lead-' + leadId),
                stage: document.getElementById('crm-row-stage-' + leadId),
                label: document.getElementById('crm-row-label-' + leadId),
                reason: document.getElementById('crm-row-reason-' + leadId),
            };
        }

        function clearLeadDraft(leadId) {
            try {
                window.localStorage.removeItem(DRAFT_PREFIX + leadId);
            } catch (_) {}
            const controls = getRowControls(leadId);
            if (controls.stage) controls.stage.dataset.serverValue = controls.stage.value;
            if (controls.label) controls.label.dataset.serverValue = controls.label.value;
            if (controls.reason) controls.reason.dataset.serverValue = controls.reason.value;
        }
        window.__crmClearLeadDraft = clearLeadDraft;

        function saveLeadDraft(leadId) {
            const controls = getRowControls(leadId);
            if (!controls.stage || !controls.label) return;
            const currentStage = controls.stage.value;
            const currentLabel = controls.label.value;
            const currentReason = controls.reason ? controls.reason.value : '';
            const serverStage = controls.stage.dataset.serverValue ?? currentStage;
            const serverLabel = controls.label.dataset.serverValue ?? currentLabel;
            const serverReason = controls.reason ? (controls.reason.dataset.serverValue ?? currentReason) : '';

            if (currentStage === serverStage && currentLabel === serverLabel && currentReason === serverReason) {
                try {
                    window.localStorage.removeItem(DRAFT_PREFIX + leadId);
                } catch (_) {}
                setRowStatus(leadId, '', '');
                return;
            }

            try {
                window.localStorage.setItem(DRAFT_PREFIX + leadId, JSON.stringify({
                    stage: currentStage,
                    label: currentLabel,
                    rejection_reason: currentReason,
                    baseStage: serverStage,
                    baseLabel: serverLabel,
                    baseReason: serverReason,
                    ts: Date.now()
                }));
                setRowStatus(leadId, 'Draft (klik OK)', 'is-draft');
            } catch (_) {}
        }

        document.querySelectorAll('form[id^="crm-lead-"]').forEach((form) => {
            const leadId = form.id.replace('crm-lead-', '');
            const controls = getRowControls(leadId);
            if (!controls.stage || !controls.label) return;

            controls.stage.dataset.serverValue = controls.stage.value;
            controls.label.dataset.serverValue = controls.label.value;
            if (controls.reason) {
                controls.reason.dataset.serverValue = controls.reason.value;
            }

            // Restore unsaved draft if the page refreshed while agent was still working on the row
            try {
                const rawDraft = window.localStorage.getItem(DRAFT_PREFIX + leadId);
                if (rawDraft) {
                    const draft = JSON.parse(rawDraft);
                    const sameAsServer = draft
                        && draft.stage === controls.stage.dataset.serverValue
                        && (draft.label || '') === controls.label.dataset.serverValue
                        && (draft.rejection_reason || '') === (controls.reason ? controls.reason.dataset.serverValue : '');

                    if (sameAsServer) {
                        window.localStorage.removeItem(DRAFT_PREFIX + leadId);
                    } else if (draft && draft.stage) {
                        controls.stage.value = draft.stage;
                        controls.label.value = draft.label || '';
                        controls.stage.dispatchEvent(new Event('change', { bubbles: true }));
                        if (controls.reason && typeof draft.rejection_reason === 'string') {
                            controls.reason.value = draft.rejection_reason;
                        }
                        setRowStatus(leadId, 'Draft dipulihkan • klik OK', 'is-draft');
                    }
                }
            } catch (_) {}

            controls.stage.addEventListener('change', () => saveLeadDraft(leadId));
            controls.label.addEventListener('change', () => saveLeadDraft(leadId));
            if (controls.reason) {
                controls.reason.addEventListener('input', () => saveLeadDraft(leadId));
            }

            form.addEventListener('submit', (e) => {
                e.preventDefault();
                const submitBtn = form.querySelector('.crm-save');
                const originalLabel = submitBtn ? submitBtn.textContent : 'OK';
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.textContent = '...';
                }
                setRowStatus(leadId, 'Menyimpan...', 'is-draft');

                const formData = new FormData(form);
                fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    body: formData
                })
                    .then((r) => r.json().catch(() => ({ ok: false, message: 'Respon server tidak valid.' })))
                    .then((res) => {
                        if (submitBtn) {
                            submitBtn.disabled = false;
                            submitBtn.textContent = originalLabel;
                        }
                        if (!res || !res.ok) {
                            const msg = (res && res.message) || 'Gagal menyimpan follow-up baris ini.';
                            setRowStatus(leadId, 'Gagal simpan', 'is-error');
                            showToast(msg, true);
                            return;
                        }

                        if (res.lead) {
                            updateTableRowDom(leadId, res.lead, res.logs || []);
                        }
                        const fileInputRow = document.querySelector('input[type="file"][name="follow_up_image"][form="crm-lead-' + leadId + '"]');
                        if (fileInputRow) {
                            fileInputRow.value = '';
                        }
                        clearLeadDraft(leadId);
                        setRowStatus(leadId, '✔ Tersimpan', 'is-saved');
                        showToast('✔ ' + (res.message || 'Hasil follow-up tersimpan tanpa refresh!'));
                    })
                    .catch(() => {
                        if (submitBtn) {
                            submitBtn.disabled = false;
                            submitBtn.textContent = originalLabel;
                        }
                        setRowStatus(leadId, 'Gagal koneksi', 'is-error');
                        showToast('Gagal menyimpan ke server CRM.', true);
                    });
            });
        });

        // === Mode Pembuka WhatsApp (PC/Laptop: WA Desktop App vs WA Web 1 Tab vs Salin Nomor) ===
        const CRM_WA_MODE_KEY = 'eventhub_crm_wa_mode';
        const isMobileDevice = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent || '');
        const isFirefoxBrowser = /Firefox\//i.test(navigator.userAgent || '');
        const waModeSwitcher = document.getElementById('crm-wa-mode-switcher');
        const waModeTipEl = document.getElementById('crm-wa-mode-tip');
        const waModeButtons = document.querySelectorAll('[data-wa-mode]');
        const waOpenChatBtn = document.getElementById('crm-wa-open-chat-btn');
        let crmWaWebWindow = null;
        let waExtensionReady = Boolean(document.documentElement && document.documentElement.dataset && document.documentElement.dataset.eventhubWaExt);
        const pendingWaExtRequests = new Map();

        function getSavedWaMode() {
            try {
                const stored = window.localStorage.getItem(CRM_WA_MODE_KEY);
                if (stored === 'web' || stored === 'copy' || stored === 'app') {
                    return stored;
                }
                return 'app';
            } catch (e) {
                return 'app';
            }
        }

        function setSavedWaMode(mode) {
            const safeMode = (mode === 'web' || mode === 'copy') ? mode : 'app';
            try {
                window.localStorage.setItem(CRM_WA_MODE_KEY, safeMode);
            } catch (e) {}
            applyWaModeUI(safeMode);
        }

        function normalizeWaPhone(raw) {
            const digits = String(raw || '').replace(/\D+/g, '');
            if (!digits) return '';
            if (digits.startsWith('0')) return '62' + digits.slice(1);
            if (digits.startsWith('8')) return '62' + digits;
            return digits;
        }

        function formatLocalWaPhone(raw) {
            const normalized = normalizeWaPhone(raw);
            if (normalized.startsWith('628')) {
                return '0' + normalized.slice(2);
            }
            return normalized;
        }

        function applyWaModeUI(mode) {
            waModeButtons.forEach(btn => {
                const isActive = btn.getAttribute('data-wa-mode') === mode;
                btn.classList.toggle('is-active', isActive);
                btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
            });
            const tip = isMobileDevice
                ? 'Buka chat di aplikasi WhatsApp'
                : (mode === 'copy'
                    ? 'Salin nomor WA ke clipboard (0 tab baru, siap paste di WhatsApp Web)'
                    : (mode === 'web'
                        ? (waExtensionReady
                            ? 'Langsung pindah chat di tab WhatsApp Web yang aktif (Ekstensi Aktif)'
                            : 'Buka di WhatsApp Web (pasang Ekstensi WA Web agar tidak membuka tab baru)')
                        : 'Langsung arahkan ke WhatsApp Desktop App yang sedang terbuka (tanpa tab baru)'));
            document.querySelectorAll('a.crm-wa-direct-link[data-wa-phone]').forEach(link => {
                link.setAttribute('title', tip);
            });
            if (waOpenChatBtn) {
                waOpenChatBtn.setAttribute('title', tip + (mode === 'copy' ? '' : ' dengan draft pesan'));
            }
            if (waModeTipEl) {
                if (isMobileDevice) {
                    waModeTipEl.hidden = true;
                } else {
                    waModeTipEl.hidden = false;
                    const extBadge = waExtensionReady
                        ? '<span class="crm-wa-ext-badge is-active">✅ Ekstensi WA Web Aktif</span>'
                        : '<span class="crm-wa-ext-badge is-missing">⚠️ Ekstensi Belum Terpasang</span>';
                    const extDownloadHref = isFirefoxBrowser
                        ? (WA_EXT_DOWNLOAD_URL + '?browser=firefox')
                        : WA_EXT_DOWNLOAD_URL;
                    const extDownloadLabel = isFirefoxBrowser
                        ? '🦊 Download Ekstensi Firefox (.zip)'
                        : '⬇️ Download Ekstensi (.zip)';
                    const extActions = '<span class="crm-wa-tip-actions">'
                        + extBadge
                        + (!waExtensionReady
                            ? '<a class="crm-wa-tip-btn" href="' + escapeHtml(extDownloadHref) + '">' + extDownloadLabel + '</a>'
                            : '')
                        + '<button type="button" class="crm-wa-tip-btn is-outline" data-open-wa-ext-guide>📖 Cara Pasang</button>'
                        + '</span>';

                    if (mode === 'copy') {
                        waModeTipEl.innerHTML = '<span>📋</span><div class="crm-wa-tip-content"><span><strong>Mode Salin Nomor:</strong> Klik nomor siswa untuk langsung menyalin ke clipboard (<strong>0 tab baru &amp; tanpa reload</strong>). Tinggal pindah ke tab WhatsApp Web Anda lalu tekan <strong>Ctrl+V</strong>.</span></div>';
                    } else if (mode === 'web') {
                        const webText = waExtensionReady
                            ? '<strong>Mode WA Web (1 Tab):</strong> Ekstensi aktif! Klik nomor siswa akan <strong>langsung fokus &amp; pindah chat di tab WhatsApp Web yang sudah terbuka</strong> tanpa membuka tab baru.'
                            : (isFirefoxBrowser
                                ? '<strong>Mode WA Web (1 Tab) — Firefox:</strong> Pasang <strong>Ekstensi Firefox WA Web</strong> (klik <em>Cara Pasang</em> untuk opsi permanen gratis) atau gunakan mode <strong>📋 Salin Nomor</strong> agar tidak membuka tab baru.'
                                : '<strong>Mode WA Web (1 Tab):</strong> Agar klik nomor tidak membuka tab baru (karena kebijakan keamanan <em>COOP</em> WhatsApp Web), pasang <strong>Ekstensi Chrome/Edge WA Web</strong> sekali saja atau gunakan mode <strong>📋 Salin Nomor</strong>.');
                        waModeTipEl.innerHTML = '<span>🌐</span><div class="crm-wa-tip-content"><span>' + webText + '</span>' + extActions + '</div>';
                    } else {
                        waModeTipEl.innerHTML = '<span>💡</span><div class="crm-wa-tip-content"><span><strong>Tips WA Desktop App:</strong> Pada klik pertama di Chrome/Edge, centang <strong>"Always allow / Selalu izinkan"</strong> agar klik berikutnya langsung berpindah chat di aplikasi WA Desktop yang sedang terbuka (tanpa tab baru). Pakai WhatsApp Web? Pilih <strong>WA Web (1 Tab)</strong> atau <strong>Salin Nomor</strong>.</span></div>';
                    }
                }
            }
        }

        function openWaWebFallback(phone, text) {
            const webUrl = 'https://web.whatsapp.com/send?phone=' + phone + (text ? '&text=' + encodeURIComponent(text) : '');
            crmWaWebWindow = window.open(webUrl, 'eventhub_crm_wa_tab');
            if (crmWaWebWindow && typeof crmWaWebWindow.focus === 'function') {
                crmWaWebWindow.focus();
            }
        }

        function openCrmWhatsApp(rawPhone, draftText) {
            const phone = normalizeWaPhone(rawPhone);
            if (!phone) {
                showToast('Nomor WhatsApp siswa belum tersedia.', true);
                return;
            }
            const text = String(draftText || '').trim();
            if (isMobileDevice) {
                const mobileUrl = 'https://wa.me/' + phone + (text ? '?text=' + encodeURIComponent(text) : '');
                window.open(mobileUrl, '_blank', 'noopener');
                return;
            }

            const mode = getSavedWaMode();
            if (mode === 'copy') {
                const localNum = formatLocalWaPhone(phone);
                if (text) {
                    copyTextToClipboard(text, '📋 Draft pesan untuk ' + localNum + ' disalin! Tekan Ctrl+V di tab WA Web Anda.');
                } else {
                    copyTextToClipboard(localNum, '📋 Nomor ' + localNum + ' disalin! Tekan Ctrl+V di tab WA Web Anda.');
                }
                return;
            }

            if (mode === 'app') {
                const appUrl = 'whatsapp://send?phone=' + phone + (text ? '&text=' + encodeURIComponent(text) : '');
                const tempLink = document.createElement('a');
                tempLink.href = appUrl;
                tempLink.style.display = 'none';
                document.body.appendChild(tempLink);
                tempLink.click();
                tempLink.remove();
                return;
            }

            // Mode 'web'
            if (waExtensionReady) {
                const reqId = 'wa_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
                const fallbackTimer = setTimeout(() => {
                    if (pendingWaExtRequests.has(reqId)) {
                        pendingWaExtRequests.delete(reqId);
                        openWaWebFallback(phone, text);
                    }
                }, 900);
                pendingWaExtRequests.set(reqId, fallbackTimer);
                window.postMessage(
                    {
                        type: 'EVENTHUB_WA_OPEN_CHAT',
                        requestId: reqId,
                        phone,
                        text,
                    },
                    window.location.origin
                );
                return;
            }

            openWaWebFallback(phone, text);
            showToast('💡 Pasang Ekstensi WA Web (.zip) di atas atau pilih Salin Nomor agar tidak membuka tab baru.');
        }

        // Listen for extension handshake & chat switch results
        window.addEventListener('message', event => {
            if (event.source !== window || event.origin !== window.location.origin) return;
            const data = event.data;
            if (!data || typeof data !== 'object') return;

            if (data.type === 'EVENTHUB_WA_EXT_READY') {
                if (!waExtensionReady) {
                    waExtensionReady = true;
                    applyWaModeUI(getSavedWaMode());
                }
                return;
            }

            if (data.type === 'EVENTHUB_WA_OPEN_CHAT_RESULT') {
                const reqId = data.requestId || '';
                const timer = pendingWaExtRequests.get(reqId);
                if (timer) {
                    clearTimeout(timer);
                    pendingWaExtRequests.delete(reqId);
                }
                if (data.ok) {
                    showToast(
                        data.reused
                            ? (data.instant
                                ? '🌐 Langsung beralih ke chat di tab WhatsApp Web aktif!'
                                : '🌐 Membuka chat di tab WhatsApp Web yang sama (0 tab baru)!')
                            : '🌐 Membuka 1 tab WhatsApp Web (dipakai ulang untuk klik berikutnya).'
                    );
                } else {
                    showToast(data.error || 'Gagal mengarahkan ke tab WhatsApp Web.', true);
                }
            }
        });

        // Probe extension if already injected before this script ran
        if (!isMobileDevice && !waExtensionReady) {
            window.postMessage({ type: 'EVENTHUB_WA_EXT_PING' }, window.location.origin);
            setTimeout(() => {
                if (!waExtensionReady) {
                    window.postMessage({ type: 'EVENTHUB_WA_EXT_PING' }, window.location.origin);
                }
            }, 600);
        }

        document.addEventListener('click', e => {
            const guideBtn = e.target.closest('[data-open-wa-ext-guide]');
            if (guideBtn) {
                const dlg = document.getElementById('dialog-crm-wa-ext-guide');
                if (dlg && typeof dlg.showModal === 'function') dlg.showModal();
                return;
            }
            const copyCodeBtn = e.target.closest('[data-copy-text]');
            if (copyCodeBtn) {
                const txt = copyCodeBtn.getAttribute('data-copy-text') || '';
                if (txt) copyTextToClipboard(txt, '📋 ' + txt + ' disalin ke clipboard!');
            }
        });

        if (waModeSwitcher && !isMobileDevice) {
            waModeSwitcher.hidden = false;
            waModeButtons.forEach(btn => {
                btn.addEventListener('click', () => {
                    const selected = btn.getAttribute('data-wa-mode') || 'app';
                    setSavedWaMode(selected);
                    const msg = selected === 'copy'
                        ? '📋 Mode WA diatur ke Salin Nomor (0 tab baru)'
                        : (selected === 'web'
                            ? '🌐 Mode WA diatur ke WhatsApp Web (1 Tab)'
                            : '🖥️ Mode WA diatur ke WhatsApp Desktop App');
                    showToast(msg);
                });
            });
        }

        applyWaModeUI(getSavedWaMode());

        document.addEventListener('click', e => {
            const link = e.target.closest('a.crm-wa-direct-link[data-wa-phone]');
            if (!link) return;
            if (isMobileDevice) return;
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;

            const phone = link.getAttribute('data-wa-phone') || '';
            if (!phone) return;
            e.preventDefault();
            openCrmWhatsApp(phone, '');
        });

        if (waOpenChatBtn) {
            waOpenChatBtn.addEventListener('click', () => {
                if (!activeLead) {
                    showToast('Pilih data siswa terlebih dahulu.', true);
                    return;
                }
                openCrmWhatsApp(activeLead.whatsapp || '', msgInput ? msgInput.value.trim() : '');
            });
        }
    })();
    </script>

    <?php if (! empty($isSuperAdmin)): ?>
    <!-- ==================== MODAL: TAMBAH KLASTERISASI MASA PMB CRM BARU (SUPERADMIN) ==================== -->
    <dialog id="dialog-add-crm-pmb-cluster" class="panel" style="max-width: 480px; width: 92%; border-radius: 12px; background: var(--surface, #ffffff); color: var(--ink, #1e293b); border: 1px solid var(--line, #cbd5e1); box-shadow: 0 10px 30px rgba(0,0,0,0.3); padding: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; padding-bottom: 8px; border-bottom: 1px solid var(--line, #e2e8f0);">
            <h3 style="margin: 0; font-size: 1.05rem; font-weight: 700; color: #d97706; display: flex; align-items: center; gap: 6px;">
                <span>✨</span> Buat Klasterisasi Masa PMB CRM Baru
            </h3>
            <button type="button" class="ghost-button compact-button" onclick="document.getElementById('dialog-add-crm-pmb-cluster').close()">✕</button>
        </div>
        <form action="<?= site_url('crm/pmb-clusters') ?>" method="post">
            <?= csrf_field() ?>
            <p style="font-size: 0.82rem; color: var(--muted, #64748b); margin-top: 0; margin-bottom: 14px;">
                Khusus Superadmin: Tambahkan klaster periode PMB mendatang atau tahun akademik terbaru untuk pengelolaan data prospek CRM.
            </p>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 12px;">
                <label>
                    <span style="display: block; font-size: 0.8rem; font-weight: 600; color: var(--ink, #1e293b); margin-bottom: 4px;">Tahun Mulai</span>
                    <input class="control" type="number" name="start_year" min="2020" max="2040" value="<?= date('Y') + 1 ?>" required>
                </label>
                <label>
                    <span style="display: block; font-size: 0.8rem; font-weight: 600; color: var(--ink, #1e293b); margin-bottom: 4px;">Tahun Selesai</span>
                    <input class="control" type="number" name="end_year" min="2021" max="2041" value="<?= date('Y') + 2 ?>" required>
                </label>
            </div>
            <label style="display: block; margin-bottom: 14px;">
                <span style="display: block; font-size: 0.8rem; font-weight: 600; color: var(--ink, #1e293b); margin-bottom: 4px;">Nama Klaster (Otomatis / Custom)</span>
                <input class="control" type="text" name="pmb_period_name" placeholder="Contoh: September 2026 - September 2027">
                <span style="font-size: 0.74rem; color: var(--muted, #64748b); margin-top: 3px; display: block;">Kosongkan untuk otomatis menggunakan format bulan September.</span>
            </label>
            <label style="display: flex; align-items: center; gap: 8px; margin-bottom: 16px; cursor: pointer;">
                <input type="checkbox" name="set_as_default" value="1" checked>
                <span style="font-size: 0.82rem; font-weight: 600; color: var(--ink, #1e293b);">Langsung jadikan sebagai klaster default aktif CRM</span>
            </label>
            <div style="display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="ghost-button" onclick="document.getElementById('dialog-add-crm-pmb-cluster').close()">Batal</button>
                <button type="submit" class="primary-button" style="background: #f59e0b; border-color: #f59e0b; color: #ffffff; font-weight: 700;">Simpan Klaster Baru</button>
            </div>
        </form>

        <div style="margin-top: 18px; padding-top: 14px; border-top: 1px dashed var(--line, #e2e8f0);">
            <span style="display: block; font-size: 0.82rem; font-weight: 700; color: var(--ink, #1e293b); margin-bottom: 6px;">
                ⭐ Ganti Klaster Default Aktif CRM:
            </span>
            <form action="<?= site_url('crm/pmb-clusters/set-default') ?>" method="post" style="display: flex; gap: 8px; align-items: center;">
                <?= csrf_field() ?>
                <select name="pmb_period" class="control" style="flex: 1; padding: 6px 10px; font-size: 0.85rem;">
                    <?php foreach ($availablePmbPeriods as $pKey => $pLabel): ?>
                        <option value="<?= esc($pKey, 'attr') ?>" <?= ($defaultPmbPeriod === $pKey) ? 'selected' : '' ?>>
                            <?= esc($pKey) ?><?= ($defaultPmbPeriod === $pKey) ? ' (Default Aktif)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="primary-button compact-button" style="background: #0d9488; border-color: #0d9488; color: #ffffff; font-weight: 700;">
                    Simpan Default
                </button>
            </form>
        </div>

        <div style="margin-top: 14px; padding-top: 14px; border-top: 1px dashed var(--line, #e2e8f0);">
            <span style="display: block; font-size: 0.82rem; font-weight: 700; color: #dc2626; margin-bottom: 6px;">
                🗑️ Hapus Klaster Masa PMB CRM:
            </span>
            <div style="display: flex; gap: 8px; align-items: center;">
                <select id="crm-delete-cluster-picker" class="control" style="flex: 1; padding: 6px 10px; font-size: 0.85rem;">
                    <option value="">Pilih klaster PMB yang ingin dihapus...</option>
                    <?php foreach ($availablePmbPeriods as $pKey => $pLabel): ?>
                        <?php if ($defaultPmbPeriod === $pKey) continue; ?>
                        <option value="<?= esc($pKey, 'attr') ?>">
                            <?= esc($pKey) ?> (<?= esc((string) ($pmbPeriodCounts[$pKey] ?? 0)) ?> data)
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="primary-button compact-button" style="background: #dc2626; border-color: #dc2626; color: #ffffff; font-weight: 700;" onclick="const sel = document.getElementById('crm-delete-cluster-picker'); if (!sel || !sel.value) { alert('Pilih klaster PMB yang ingin dihapus terlebih dahulu.'); return; } openDeleteCrmPmbClusterModal(sel.value);">
                    Hapus Klaster
                </button>
            </div>
            <span style="display: block; font-size: 0.74rem; color: var(--muted, #64748b); margin-top: 4px;">
                * Klaster default aktif tidak dapat dihapus sebelum Anda mengganti klaster default ke periode lain.
            </span>
        </div>
    </dialog>

    <!-- ==================== MODAL: KONFIRMASI HAPUS & PINDAH DATA KLASTER PMB CRM ==================== -->
    <dialog id="dialog-delete-crm-pmb-cluster" class="panel" style="max-width: 480px; width: 92%; border-radius: 12px; background: var(--surface, #ffffff); color: var(--ink, #1e293b); border: 1px solid var(--line, #cbd5e1); box-shadow: 0 10px 30px rgba(0,0,0,0.3); padding: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; padding-bottom: 8px; border-bottom: 1px solid var(--line, #e2e8f0);">
            <h3 style="margin: 0; font-size: 1.02rem; font-weight: 700; color: #dc2626; display: flex; align-items: center; gap: 6px;">
                <span>🗑️</span> Konfirmasi Hapus Klaster PMB
            </h3>
            <button type="button" class="ghost-button compact-button" onclick="document.getElementById('dialog-delete-crm-pmb-cluster').close()">✕</button>
        </div>
        <form action="<?= site_url('crm/pmb-clusters/delete') ?>" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="pmb_period" id="deleteCrmPmbPeriodInput" value="">
            <p style="font-size: 0.85rem; margin-top: 0; margin-bottom: 12px;">
                Anda akan menghapus klaster: <strong id="deleteCrmPmbClusterName" style="color: #0f172a;">-</strong>
            </p>

            <div id="deleteCrmPmbHasDataBox" style="display: none; background: #fffbeb; border: 1px solid #fcd34d; border-radius: 8px; padding: 12px; margin-bottom: 14px;">
                <div style="font-size: 0.82rem; font-weight: 700; color: #92400e; margin-bottom: 6px;">
                    ⚠️ Klaster ini masih memiliki <span id="deleteCrmPmbLeadCountText">0</span> data prospek!
                </div>
                <p style="font-size: 0.79rem; color: #78350f; margin: 0 0 10px 0;">
                    Pilih klaster tujuan untuk memindahkan seluruh data prospek tersebut sebelum klaster dihapus:
                </p>
                <label style="display: block;">
                    <span style="display: block; font-size: 0.78rem; font-weight: 700; color: #78350f; margin-bottom: 4px;">Pindahkan Data ke Klaster Tujuan:</span>
                    <select name="target_pmb_period" id="deleteCrmPmbTargetSelect" class="control" style="width: 100%; padding: 7px 10px; font-size: 0.84rem;">
                    </select>
                </label>
            </div>

            <div id="deleteCrmPmbEmptyBox" style="display: none; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 12px; margin-bottom: 14px; font-size: 0.81rem; color: #475569;">
                ✓ Klaster ini tidak memiliki data prospek (0 data) dan dapat langsung dihapus.
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="ghost-button" onclick="document.getElementById('dialog-delete-crm-pmb-cluster').close()">Batal</button>
                <button type="submit" id="deleteCrmPmbSubmitBtn" class="primary-button" style="background: #dc2626; border-color: #dc2626; color: #ffffff; font-weight: 700;">
                    🗑️ Ya, Hapus Klaster
                </button>
            </div>
        </form>
    </dialog>

    <script>
    (function() {
        const CRM_PMB_COUNTS = <?= json_encode($pmbPeriodCounts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const CRM_PMB_PERIODS = <?= json_encode(array_keys($availablePmbPeriods), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const CRM_DEFAULT_PMB = <?= json_encode($defaultPmbPeriod, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

        window.openDeleteCrmPmbClusterModal = function(periodKey) {
            if (!periodKey) return;
            const addDlg = document.getElementById('dialog-add-crm-pmb-cluster');
            if (addDlg && addDlg.open) addDlg.close();

            const dlg = document.getElementById('dialog-delete-crm-pmb-cluster');
            const inputEl = document.getElementById('deleteCrmPmbPeriodInput');
            const nameEl = document.getElementById('deleteCrmPmbClusterName');
            const hasDataBox = document.getElementById('deleteCrmPmbHasDataBox');
            const emptyBox = document.getElementById('deleteCrmPmbEmptyBox');
            const countText = document.getElementById('deleteCrmPmbLeadCountText');
            const targetSel = document.getElementById('deleteCrmPmbTargetSelect');
            const submitBtn = document.getElementById('deleteCrmPmbSubmitBtn');

            const count = Number(CRM_PMB_COUNTS[periodKey] || 0);
            if (inputEl) inputEl.value = periodKey;
            if (nameEl) nameEl.textContent = periodKey;

            if (targetSel) {
                targetSel.innerHTML = '';
                CRM_PMB_PERIODS.filter((p) => p !== periodKey).forEach((p) => {
                    const opt = document.createElement('option');
                    opt.value = p;
                    opt.textContent = p + (p === CRM_DEFAULT_PMB ? ' (Default Aktif)' : '') + ` (${Number(CRM_PMB_COUNTS[p] || 0).toLocaleString('id-ID')} data)`;
                    if (p === CRM_DEFAULT_PMB) opt.selected = true;
                    targetSel.appendChild(opt);
                });
            }

            if (count > 0) {
                if (countText) countText.textContent = count.toLocaleString('id-ID');
                if (hasDataBox) hasDataBox.style.display = 'block';
                if (emptyBox) emptyBox.style.display = 'none';
                if (targetSel) targetSel.required = true;
                if (submitBtn) submitBtn.textContent = '📦 Pindahkan Data & Hapus Klaster';
            } else {
                if (hasDataBox) hasDataBox.style.display = 'none';
                if (emptyBox) emptyBox.style.display = 'block';
                if (targetSel) targetSel.required = false;
                if (submitBtn) submitBtn.textContent = '🗑️ Ya, Hapus Klaster';
            }

            if (dlg) dlg.showModal();
        };
    })();
    </script>
    <?php endif; ?>

    <x-script />
</body>
</html>
