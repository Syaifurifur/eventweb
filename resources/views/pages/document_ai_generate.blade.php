<?php
$event = $event ?? [];
$allEvents = $allEvents ?? [];
$templates = $templates ?? [];
$selectedDocType = $selectedDocType ?? 'proposal';
$selectedTemplateId = (int) ($selectedTemplateId ?? ($templates[0]['id'] ?? 0));
$existingDocument = $existingDocument ?? null;
$initialContent = $initialContent ?? ($existingDocument['content'] ?? '');
$isGenerated = ! empty($initialContent);
$isAdminSystem = session('user.role') === 'Admin Sistem';

$docTitleLabel = $selectedDocType === 'proposal' ? 'Proposal' : 'Laporan';
$eventCode = (string) ($event['id'] ?? $event['code'] ?? 'EVT-000');
$eventDbId = (int) ($event['db_id'] ?? 0);
$eventTitle = (string) ($event['title'] ?? 'Event Universitas BSI');
$eventCampus = trim((string) ($event['campus'] ?? $event['campus_name'] ?? ''));
if ($eventCampus === '' || $eventCampus === 'Belum ditentukan') {
    $cId = (int) ($event['campus_id'] ?? 0);
    if ($cId > 0) {
        $cRow = (new \App\Models\CampusModel())->find($cId);
        if ($cRow && ! empty($cRow['name'])) {
            $eventCampus = (string) $cRow['name'];
        }
    }
}
if ($eventCampus === '' || $eventCampus === 'Belum ditentukan') {
    $eventCampus = 'UBSI Kampus Pelaksana';
}
$eventDate = (string) ($event['date_range_label'] ?? $event['date'] ?? date('d F Y'));
$eventLocation = (string) ($event['location'] ?? 'Auditorium Kampus');
$eventCategory = (string) ($event['category'] ?? 'Akademik');
$eventPic = (string) ($event['pic_name'] ?? 'Panitia Pelaksana');
$eventPicPhone = (string) ($event['pic_phone'] ?? '0812-3456-7890');

$defaultGoals = 'Menjelaskan program PMB, Beasiswa Jalur Undangan (BJU), dan memperkenalkan kampus UBSI kepada siswa kelas XII.';
$defaultTarget = 'Siswa kelas XII, guru BK, dan perwakilan sekolah.';

if ($selectedDocType === 'report') {
    $allSections = [
        'latar_belakang' => ['label' => 'Latar Belakang (5 Paragraf · {{LATAR_BELAKANG_1..5}})', 'checked' => true],
        'tujuan' => ['label' => 'Tujuan Kegiatan (5 Poin · {{TUJUAN_1..5}})', 'checked' => true],
        'manfaat' => ['label' => 'Manfaat Kegiatan (5 Poin · {{MANFAAT_1..5}})', 'checked' => true],
        'indikator' => ['label' => 'Indikator Keberhasilan A & B ({{INDIKATOR_A}}, {{INDIKATOR_B}})', 'checked' => true],
        'proses_pelaksanaan' => ['label' => 'Proses Pelaksanaan ({{PROSES_PELAKSANAAN}})', 'checked' => true],
        'evaluasi' => ['label' => 'Evaluasi & Saran (1–3 Poin · {{EVALUASI_1..3}})', 'checked' => true],
        'press_release' => ['label' => 'Press Release (3–5 Paragraf · {{PRESS_RELEASE}})', 'checked' => true],
        'penutup' => ['label' => 'Penutup & Pengesahan', 'checked' => true],
        'lampiran' => ['label' => 'Lampiran Manual ([Sisipkan ...] Foto, Dana, Daftar Hadir)', 'checked' => false],
    ];
} else {
    $allSections = [
        'latar_belakang' => ['label' => 'Latar Belakang Kegiatan', 'checked' => true],
        'tujuan' => ['label' => 'Tujuan Kegiatan', 'checked' => true],
        'manfaat' => ['label' => 'Manfaat Kegiatan', 'checked' => true],
        'sasaran' => ['label' => 'Sasaran Peserta', 'checked' => true],
        'konsep' => ['label' => 'Konsep Kegiatan', 'checked' => true],
        'panitia' => ['label' => 'Susunan Panitia', 'checked' => true],
        'rundown' => ['label' => 'Rundown Kegiatan', 'checked' => true],
        'indikator' => ['label' => 'Indikator Keberhasilan', 'checked' => true],
        'rab' => ['label' => 'Rencana Anggaran Biaya (RAB)', 'checked' => true],
        'penutup' => ['label' => 'Penutup', 'checked' => true],
        'lampiran' => ['label' => 'Lampiran (opsional)', 'checked' => false],
        'saran' => ['label' => 'Saran (opsional)', 'checked' => false],
    ];
}
?>

<style>
    .ai-gen-page {
        --ai-primary: #2563eb;
        --ai-primary-dark: #1d4ed8;
        --ai-border: #e2e8f0;
        --ai-ink: #0f172a;
        --ai-muted: #64748b;
        display: flex;
        flex-direction: column;
        gap: 18px;
        color: var(--ai-ink);
        font-family: inherit;
    }

    /* Stepper & Header */
    .ai-gen-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 16px;
        flex-wrap: wrap;
    }
    .ai-gen-head-left h1 {
        margin: 0 0 4px;
        font-size: 24px;
        font-weight: 800;
        letter-spacing: -0.02em;
    }
    .ai-gen-head-left p {
        margin: 0;
        color: var(--ai-muted);
        font-size: 13.5px;
    }
    .ai-stepper {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 12.5px;
        font-weight: 700;
    }
    .ai-step-item {
        display: flex;
        align-items: center;
        gap: 6px;
        color: #94a3b8;
    }
    .ai-step-item.is-done { color: #15803d; }
    .ai-step-item.is-active { color: var(--ai-primary); }
    .ai-step-num {
        width: 22px;
        height: 22px;
        border-radius: 999px;
        background: #f1f5f9;
        color: #64748b;
        display: grid;
        place-items: center;
        font-size: 11px;
    }
    .ai-step-item.is-done .ai-step-num { background: #dcfce7; color: #15803d; }
    .ai-step-item.is-active .ai-step-num { background: var(--ai-primary); color: #fff; }
    .ai-step-line { width: 24px; height: 1.5px; background: #e2e8f0; }

    /* 3-Column Grid */
    .ai-gen-layout {
        display: grid;
        grid-template-columns: 270px minmax(380px, 1fr) minmax(360px, 480px);
        gap: 18px;
        align-items: start;
    }

    /* Cards */
    .ai-card {
        background: #fff;
        border: 1px solid var(--ai-border);
        border-radius: 14px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        padding: 18px;
        display: flex;
        flex-direction: column;
        gap: 14px;
    }
    .ai-card-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
    }
    .ai-card-head h2, .ai-card-head h3 {
        margin: 0;
        font-size: 15px;
        font-weight: 800;
        color: var(--ai-ink);
        display: flex;
        align-items: center;
        gap: 8px;
    }

    /* Left Column Details */
    .ai-event-cover {
        width: 100%;
        height: 110px;
        border-radius: 10px;
        background: linear-gradient(135deg, #1e3a8a, #3b82f6);
        position: relative;
        overflow: hidden;
        display: flex;
        align-items: flex-end;
        padding: 12px;
        color: #fff;
    }
    .ai-event-cover-badge {
        position: absolute;
        top: 10px;
        left: 10px;
        padding: 3px 8px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.2);
        backdrop-filter: blur(6px);
        font-size: 10.5px;
        font-weight: 700;
    }
    .ai-event-meta-list {
        display: flex;
        flex-direction: column;
        gap: 10px;
        font-size: 12.5px;
    }
    .ai-event-meta-row {
        display: grid;
        grid-template-columns: 85px 1fr;
        gap: 8px;
        color: #475569;
    }
    .ai-event-meta-row strong {
        color: var(--ai-ink);
        font-weight: 700;
    }

    /* Document Type Selector Cards */
    .ai-doc-type-choice {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 14px;
        border-radius: 12px;
        border: 1.5px solid var(--ai-border);
        background: #f8fafc;
        cursor: pointer;
        transition: all 0.15s ease;
        text-decoration: none;
        color: inherit;
    }
    .ai-doc-type-choice:hover {
        border-color: #93c5fd;
        background: #eff6ff;
    }
    .ai-doc-type-choice.is-active {
        border-color: var(--ai-primary);
        background: #eff6ff;
        box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.15);
    }
    .ai-doc-type-icon {
        width: 38px;
        height: 38px;
        border-radius: 9px;
        display: grid;
        place-items: center;
        background: #fff;
        border: 1px solid #bfdbfe;
        color: var(--ai-primary);
        flex-shrink: 0;
    }
    .ai-doc-type-choice.is-active .ai-doc-type-icon {
        background: var(--ai-primary);
        color: #fff;
        border-color: var(--ai-primary);
    }
    .ai-doc-type-choice strong {
        display: block;
        font-size: 13.5px;
        font-weight: 700;
    }
    .ai-doc-type-choice small {
        font-size: 11.5px;
        color: var(--ai-muted);
        line-height: 1.3;
        display: block;
    }

    /* Center Column: Template Selector Grid */
    .ai-tpl-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(130px, 1fr));
        gap: 12px;
    }
    .ai-tpl-card {
        border: 2px solid var(--ai-border);
        border-radius: 12px;
        padding: 8px;
        background: #fff;
        cursor: pointer;
        transition: all 0.15s ease;
        display: flex;
        flex-direction: column;
        gap: 6px;
        position: relative;
    }
    .ai-tpl-card:hover {
        border-color: #93c5fd;
        transform: translateY(-2px);
    }
    .ai-tpl-card.is-active {
        border-color: var(--ai-primary);
        background: #fafcff;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
    }
    .ai-tpl-radio {
        position: absolute;
        top: 12px;
        right: 12px;
        accent-color: var(--ai-primary);
        width: 16px;
        height: 16px;
    }
    .ai-tpl-thumb {
        width: 100%;
        height: 110px;
        object-fit: cover;
        border-radius: 8px;
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
    }
    .ai-tpl-title {
        font-size: 12px;
        font-weight: 800;
        color: var(--ai-ink);
        line-height: 1.3;
    }
    .ai-tpl-desc {
        font-size: 10.5px;
        color: var(--ai-muted);
        line-height: 1.3;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    /* Brief Tabs & Inputs */
    .ai-brief-tabs {
        display: flex;
        gap: 6px;
        border-bottom: 1px solid var(--ai-border);
        margin-bottom: 12px;
    }
    .ai-brief-tab {
        padding: 6px 12px;
        font-size: 12.5px;
        font-weight: 700;
        border: none;
        background: transparent;
        color: var(--ai-muted);
        cursor: pointer;
        border-bottom: 2px solid transparent;
        transition: all 0.15s ease;
    }
    .ai-brief-tab.is-active {
        color: var(--ai-primary);
        border-bottom-color: var(--ai-primary);
    }
    .ai-brief-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
    }
    .ai-field {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }
    .ai-field label {
        font-size: 12px;
        font-weight: 700;
        color: #334155;
        display: flex;
        justify-content: space-between;
    }
    .ai-input, .ai-textarea {
        border: 1px solid var(--ai-border);
        border-radius: 9px;
        padding: 8px 10px;
        font-size: 12.5px;
        font-family: inherit;
        background: #fff;
        color: var(--ai-ink);
        outline: none;
        transition: border-color 0.15s ease;
    }
    .ai-input[readonly] {
        background: #f8fafc;
        color: #64748b;
    }
    .ai-input:focus, .ai-textarea:focus {
        border-color: #93c5fd;
        box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.12);
    }
    .ai-char-count {
        font-size: 11px;
        color: #94a3b8;
    }

    /* Section Checkboxes */
    .ai-sec-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 8px 12px;
    }
    .ai-sec-item {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 12px;
        font-weight: 600;
        color: #334155;
        cursor: pointer;
        user-select: none;
    }
    .ai-sec-item input {
        width: 15px;
        height: 15px;
        accent-color: var(--ai-primary);
        margin: 0;
    }

    /* Action buttons */
    .ai-actions-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        padding-top: 10px;
        border-top: 1px solid #f1f5f9;
    }
    .ai-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 10px 18px;
        border-radius: 10px;
        font-size: 13.5px;
        font-weight: 700;
        border: 1px solid var(--ai-border);
        background: #fff;
        color: var(--ai-ink);
        cursor: pointer;
        text-decoration: none;
        transition: all 0.15s ease;
    }
    .ai-btn-primary {
        background: linear-gradient(135deg, #2563eb, #1d4ed8);
        border: none;
        color: #fff;
        box-shadow: 0 6px 18px -4px rgba(37, 99, 235, 0.5);
    }
    .ai-btn-primary:hover {
        transform: translateY(-1px);
        box-shadow: 0 8px 24px -4px rgba(37, 99, 235, 0.6);
        color: #fff;
    }
    .ai-btn-ai-gen {
        background: linear-gradient(135deg, #2563eb 0%, #7c3aed 100%);
        border: none;
        color: #fff !important;
        font-weight: 800;
        padding: 11px 22px;
        box-shadow: 0 6px 20px -4px rgba(124, 58, 237, 0.45);
    }
    .ai-btn-ai-gen:hover {
        transform: translateY(-1px);
        box-shadow: 0 8px 26px -4px rgba(124, 58, 237, 0.55);
    }
    .ai-btn-success {
        background: #15803d;
        color: #fff;
        border-color: #15803d;
    }

    /* Right Column: Preview Pane */
    .ai-preview-card {
        padding: 0;
        overflow: hidden;
        display: flex;
        flex-direction: column;
    }
    .ai-preview-bar {
        padding: 10px 14px;
        background: #f8fafc;
        border-bottom: 1px solid var(--ai-border);
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
    }
    .ai-preview-tools {
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .ai-preview-tool-btn {
        padding: 4px 10px;
        border-radius: 6px;
        border: 1px solid var(--ai-border);
        background: #fff;
        font-size: 11.5px;
        font-weight: 700;
        cursor: pointer;
        color: #475569;
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }
    .ai-preview-tool-btn.is-active {
        background: var(--ai-primary);
        color: #fff;
        border-color: var(--ai-primary);
    }

    /* Document Sheet (Per-Page A4 Stack) */
    .ai-doc-canvas {
        background: #475569;
        padding: 18px 14px;
        max-height: 600px;
        overflow-y: auto;
        display: flex;
        justify-content: center;
    }
    .ai-doc-sheet {
        width: 100%;
        max-width: 440px;
        background: transparent;
        box-shadow: none;
        padding: 0;
        font-size: 11px;
        line-height: 1.5;
        color: #1e293b;
        position: relative;
    }
    #sheetContent {
        display: flex;
        flex-direction: column;
        gap: 18px;
    }
    #sheetCoverBox {
        background: #ffffff;
        box-shadow: 0 10px 25px rgba(15, 23, 42, 0.28);
        border-radius: 6px;
        padding: 18px 22px 16px;
        position: relative;
    }
    .ai-doc-body {
        display: flex;
        flex-direction: column;
        gap: 18px;
    }
    .ai-a4-page {
        background: #ffffff;
        box-shadow: 0 10px 25px rgba(15, 23, 42, 0.28);
        border-radius: 6px;
        padding: 18px 22px 16px;
        min-height: 480px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        position: relative;
        box-sizing: border-box;
    }
    .ai-page-meta-top {
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-size: 9.5px;
        font-weight: 700;
        color: #64748b;
        border-bottom: 1px dashed #e2e8f0;
        padding-bottom: 6px;
        margin-bottom: 12px;
    }
    .ai-page-meta-badge {
        background: #eff6ff;
        color: #1d4ed8;
        border: 1px solid #bfdbfe;
        padding: 1px 7px;
        border-radius: 999px;
        font-size: 9px;
        font-weight: 800;
    }
    .ai-page-meta-foot {
        margin-top: 16px;
        padding-top: 8px;
        border-top: 1px solid #cbd5e1;
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-size: 9.5px;
        color: #64748b;
        font-weight: 600;
    }
    .ai-doc-cover {
        border-bottom: none !important;
        padding-bottom: 6px !important;
        margin-bottom: 4px !important;
        text-align: center;
    }
    .ai-doc-cover-brand {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 14px;
        border-bottom: 1px solid #e2e8f0;
        padding-bottom: 8px;
    }
    .ai-doc-cover-brand strong {
        font-size: 12px;
        color: #1e3a8a;
        font-weight: 900;
    }
    .ai-doc-cover-title {
        font-size: 16px;
        font-weight: 900;
        color: #0f172a;
        margin: 0 0 6px;
        text-transform: uppercase;
        letter-spacing: -0.01em;
    }
    .ai-doc-cover-event {
        font-size: 13px;
        font-weight: 800;
        color: #2563eb;
        margin: 0 0 14px;
    }
    .ai-doc-cover-meta {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 8px 12px;
        display: inline-block;
        text-align: left;
        font-size: 10.5px;
    }
    .ai-doc-cover-meta table td {
        padding: 2px 4px;
    }
    .ai-doc-body h4 {
        margin: 14px 0 6px;
        font-size: 11.5px;
        font-weight: 800;
        color: #1e3a8a;
        border-bottom: 1px solid #e2e8f0;
        padding-bottom: 3px;
        text-transform: uppercase;
    }
    .ai-doc-body p {
        margin: 0 0 8px;
        text-align: justify;
    }
    .ai-doc-body table {
        width: 100%;
        border-collapse: collapse;
        margin: 8px 0;
        font-size: 10px;
    }
    .ai-doc-body table th {
        background: #f1f5f9;
        font-weight: 700;
        border: 1px solid #cbd5e1;
        padding: 4px 6px;
        text-align: left;
    }
    .ai-doc-body table td {
        border: 1px solid #e2e8f0;
        padding: 4px 6px;
    }

    /* Result summary card */
    .ai-result-box {
        padding: 16px;
        background: #fff;
        border-top: 1px solid var(--ai-border);
        display: flex;
        flex-direction: column;
        gap: 12px;
    }
    .ai-result-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 9px;
        border-radius: 999px;
        background: #dcfce7;
        color: #15803d;
        font-size: 11.5px;
        font-weight: 800;
        align-self: flex-start;
    }
    .ai-result-buttons {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    /* Modal Event Picker */
    .ai-modal-overlay {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.6);
        backdrop-filter: blur(4px);
        z-index: 9999;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 20px;
    }
    .ai-modal-overlay[hidden] { display: none; }
    .ai-modal {
        background: #fff;
        border-radius: 16px;
        width: 100%;
        max-width: 600px;
        max-height: 80vh;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        box-shadow: 0 24px 60px rgba(15, 23, 42, 0.25);
    }
    .ai-modal-head {
        padding: 16px 20px;
        border-bottom: 1px solid var(--ai-border);
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .ai-modal-body {
        padding: 16px 20px;
        overflow-y: auto;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .ai-event-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 10px 14px;
        border: 1px solid var(--ai-border);
        border-radius: 10px;
        cursor: pointer;
        text-decoration: none;
        color: inherit;
        transition: all 0.15s ease;
    }
    .ai-event-item:hover {
        border-color: #93c5fd;
        background: #eff6ff;
    }
    .ai-event-item.is-selected {
        border-color: var(--ai-primary);
        background: #eff6ff;
    }

    @media (max-width: 1200px) {
        .ai-gen-layout { grid-template-columns: 260px 1fr; }
        .ai-preview-card { grid-column: 1 / -1; }
    }
    @media (max-width: 800px) {
        .ai-gen-layout { grid-template-columns: 1fr; }
    }

    /* Dark Mode Overrides for AI Document Generator */
    html.dark .ai-gen-page {
        --ai-border: var(--line, #374151);
        --ai-ink: var(--ink, #f3f4f6);
        --ai-muted: var(--muted, #9ca3af);
    }
    html.dark .ai-card {
        background: var(--surface, #273142);
        border-color: var(--line, #374151);
        color: var(--ink, #f3f4f6);
    }
    html.dark .ai-card-head h2,
    html.dark .ai-card-head h3 {
        color: var(--ink, #f3f4f6);
    }
    html.dark .ai-event-meta-row {
        color: var(--muted, #9ca3af);
    }
    html.dark .ai-event-meta-row strong {
        color: var(--ink, #f3f4f6);
    }
    html.dark .ai-doc-type-choice,
    html.dark .ai-tmpl-card,
    html.dark .ai-preview-card,
    html.dark .ai-system-info-grid,
    html.dark .ai-config-section,
    html.dark .ai-brief-tab-panel {
        background: var(--surface-soft, #1f2937);
        border-color: var(--line, #374151);
        color: var(--ink, #f3f4f6);
    }
    html.dark .ai-form-input,
    html.dark .ai-form-textarea,
    html.dark .ai-form-select {
        background: #111827;
        color: #f3f4f6;
        border-color: #374151;
    }
    html.dark .ai-form-input:disabled,
    html.dark .ai-form-textarea:disabled {
        background: #1f2937;
        color: #9ca3af;
    }
    html.dark .ai-preview-frame {
        background: #111827;
        border-color: var(--line, #374151);
    }
    html.dark .ai-step-num {
        background: #374151;
        color: #cbd5e1;
    }
    html.dark .ai-step-line {
        background: #374151;
    }
    html.dark .ai-step-item {
        color: #64748b;
    }
    html.dark .ai-step-item.is-active {
        color: var(--ai-primary);
    }
    html.dark .ai-step-item.is-active .ai-step-num {
        background: var(--ai-primary);
        color: #fff;
    }
    html.dark .ai-section-label,
    html.dark .ai-check-label span,
    html.dark .ai-doc-type-info h4 {
        color: var(--ink, #f3f4f6);
    }
    html.dark .ai-tmpl-info h4 {
        color: var(--ink, #f3f4f6);
    }
    html.dark .ai-tmpl-info p,
    html.dark .ai-doc-type-info p {
        color: var(--muted, #9ca3af);
    }
</style>

<div class="ai-gen-page">
    <!-- Header & Stepper -->
    <div class="ai-gen-head">
        <div class="ai-gen-head-left">
            <div style="font-size:12.5px; color:#64748b; margin-bottom:4px; display:flex; align-items:center; gap:6px;">
                <span>Dashboard</span> &rsaquo; <a href="<?= site_url('documents') ?>" style="color:#64748b; text-decoration:none;">Dokumen Event</a> &rsaquo; <strong style="color:#0f172a;">Generate <?= esc($docTitleLabel) ?></strong>
            </div>
            <h1>Generate <?= esc($docTitleLabel) ?> dengan AI</h1>
            <p>Buat dokumen <?= strtolower(esc($docTitleLabel)) ?> menggunakan template resmi dan bantuan AI</p>
        </div>

        <div class="ai-stepper">
            <div class="ai-step-item is-done">
                <span class="ai-step-num">✓</span>
                <span>1 Pilih Event</span>
            </div>
            <div class="ai-step-line"></div>
            <div class="ai-step-item is-active">
                <span class="ai-step-num">2</span>
                <span>2 Konfigurasi &amp; Generate</span>
            </div>
            <div class="ai-step-line"></div>
            <div class="ai-step-item">
                <span class="ai-step-num">3</span>
                <span>3 Preview &amp; Edit</span>
            </div>
            <div class="ai-step-line"></div>
            <div class="ai-step-item">
                <span class="ai-step-num">4</span>
                <span>4 Simpan Dokumen</span>
            </div>
        </div>
    </div>

    <!-- 3-Column Layout -->
    <div class="ai-gen-layout">
        
        <!-- KOLOM 1: Informasi Event & Jenis Dokumen -->
        <div style="display:flex; flex-direction:column; gap:16px;">
            <div class="ai-card">
                <div class="ai-card-head">
                    <h3>
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                        <span>Informasi Event</span>
                    </h3>
                    <button type="button" class="ai-btn" style="padding:4px 8px; font-size:11px;" onclick="openEventPickerModal()">
                        ✏️ Ubah Event
                    </button>
                </div>

                <div class="ai-event-cover">
                    <span class="ai-event-cover-badge"><?= esc($eventCategory) ?></span>
                    <div>
                        <strong style="font-size:13px; line-height:1.3; display:block;"><?= esc($eventTitle) ?></strong>
                        <small style="opacity:0.85; font-size:11px;"><?= esc($eventCampus) ?></small>
                    </div>
                </div>

                <div class="ai-event-meta-list">
                    <div class="ai-event-meta-row">
                        <span>Tanggal</span>
                        <strong>: <?= esc($eventDate) ?></strong>
                    </div>
                    <div class="ai-event-meta-row">
                        <span>Lokasi</span>
                        <strong>: <?= esc($eventLocation) ?></strong>
                    </div>
                    <div class="ai-event-meta-row">
                        <span>Jenis Event</span>
                        <strong>: <?= esc($eventCategory) ?></strong>
                    </div>
                    <div class="ai-event-meta-row">
                        <span>PIC</span>
                        <strong>: <?= esc($eventPic) ?> (<?= esc($eventPicPhone) ?>)</strong>
                    </div>
                </div>
            </div>

            <!-- Pilih Jenis Dokumen -->
            <div class="ai-card">
                <div class="ai-card-head">
                    <h3>
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/></svg>
                        <span>Pilih Jenis Dokumen</span>
                    </h3>
                </div>

                <div style="display:flex; flex-direction:column; gap:10px;">
                    <a
                        class="ai-doc-type-choice <?= $selectedDocType === 'proposal' ? 'is-active' : '' ?>"
                        href="<?= site_url('documents/generate?event_id=' . urlencode((string) $eventDbId) . '&type=proposal') ?>"
                    >
                        <div class="ai-doc-type-icon">📄</div>
                        <div style="flex:1;">
                            <strong>Proposal Event</strong>
                            <small>Dokumen rencana kegiatan sebelum pelaksanaan</small>
                        </div>
                        <input type="radio" name="ui_doc_type" <?= $selectedDocType === 'proposal' ? 'checked' : '' ?> style="accent-color:#2563eb;">
                    </a>

                    <a
                        class="ai-doc-type-choice <?= $selectedDocType === 'report' ? 'is-active' : '' ?>"
                        href="<?= site_url('documents/generate?event_id=' . urlencode((string) $eventDbId) . '&type=report') ?>"
                    >
                        <div class="ai-doc-type-icon" style="color:#16a34a; border-color:#bbf7d0;">📑</div>
                        <div style="flex:1;">
                            <strong>Laporan Event</strong>
                            <small>Dokumen hasil kegiatan setelah pelaksanaan</small>
                        </div>
                        <input type="radio" name="ui_doc_type" <?= $selectedDocType === 'report' ? 'checked' : '' ?> style="accent-color:#16a34a;">
                    </a>
                </div>
            </div>
        </div>

        <!-- KOLOM 2: Konfigurasi Generate Dokumen -->
        <div class="ai-card" style="gap:18px;">
            <div class="ai-card-head">
                <div>
                    <h2>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3z"/></svg>
                        <span>Konfigurasi Generate <?= esc($docTitleLabel) ?></span>
                    </h2>
                    <small style="color:#64748b; font-size:12px;">Lengkapi informasi tambahan dan pilih bagian yang akan dibuat oleh AI.</small>
                </div>
                <button type="button" class="ai-btn" style="padding:5px 11px; font-size:11.5px;" onclick="syncEventData()">
                    🔄 Gunakan Data Event
                </button>
            </div>

            <form id="aiGenerateForm" onsubmit="event.preventDefault(); processGenerateAi();">
                <?= csrf_field() ?>
                <input type="hidden" name="event_id" value="<?= esc((string) $eventDbId) ?>">
                <input type="hidden" name="type" value="<?= esc($selectedDocType) ?>">

                <!-- A. Pilih Template Resmi -->
                <div style="display:flex; flex-direction:column; gap:10px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                        <strong style="font-size:13px; color:#1e293b;">A. Pilih Template Resmi (Terintegrasi File .DOCX &amp; Panduan .MD)</strong>
                        <a href="<?= site_url('document-templates?doc_type=' . urlencode($selectedDocType)) ?>" class="ai-btn" style="padding:4px 10px; font-size:11.5px; color:#2563eb; border-color:#bfdbfe; background:#eff6ff;">
                            📂 Kelola / Upload Template &amp; .MD (<?= count($templates) ?>)
                        </a>
                    </div>

                    <?php if (empty($templates)): ?>
                        <div style="padding:14px; border:1.5px dashed #cbd5e1; border-radius:12px; background:#f8fafc; text-align:center; font-size:12px; color:#475569;">
                            Belum ada template khusus untuk <strong><?= esc($docTitleLabel) ?></strong>. Sistem akan menggunakan Struktur Standar Resmi UBSI, atau
                            <a href="<?= site_url('document-templates?doc_type=' . urlencode($selectedDocType)) ?>" style="color:#2563eb; font-weight:700;">klik di sini untuk upload template &amp; file .md baru</a>.
                        </div>
                    <?php else: ?>
                        <div class="ai-tpl-grid">
                            <?php foreach ($templates as $tIdx => $tpl): ?>
                                <?php
                                $isSelected = (int) $tpl['id'] === $selectedTemplateId || ($selectedTemplateId === 0 && $tIdx === 0);
                                $thumbSrc = ! empty($tpl['thumbnail_path']) ? base_url($tpl['thumbnail_path']) : base_url('assets/img/templates/proposal_sosialisasi.svg');
                                ?>
                                <label class="ai-tpl-card <?= $isSelected ? 'is-active' : '' ?>" data-tpl-id="<?= (int) $tpl['id'] ?>">
                                    <input
                                        type="radio"
                                        name="template_id"
                                        value="<?= esc($tpl['id']) ?>"
                                        class="ai-tpl-radio"
                                        <?= $isSelected ? 'checked' : '' ?>
                                        onchange="selectAiTemplateCard(<?= (int) $tpl['id'] ?>, this)"
                                    >
                                    <img src="<?= esc($thumbSrc) ?>" alt="<?= esc($tpl['name']) ?>" class="ai-tpl-thumb">
                                    <div style="display:flex; flex-wrap:wrap; gap:4px; margin-top:2px;">
                                        <span style="font-size:9.5px; font-weight:800; padding:1px 6px; border-radius:999px; background:#e0e7ff; color:#1e1b4b;"><?= esc($tpl['file_format'] ?? 'DOCX') ?></span>
                                        <span style="font-size:9.5px; font-weight:800; padding:1px 6px; border-radius:999px; background:#ccfbf1; color:#0f766e;">🤖 .MD AI</span>
                                    </div>
                                    <span class="ai-tpl-title"><?= esc($tpl['name']) ?></span>
                                    <span class="ai-tpl-desc"><?= esc($tpl['description'] ?? 'Template resmi institusi') ?></span>
                                    <div style="display:flex; gap:4px; margin-top:auto; padding-top:4px; border-top:1px solid #f1f5f9;" onclick="event.stopPropagation();">
                                        <a href="<?= site_url('document-templates/' . (int) $tpl['id'] . '/preview') ?>" target="_blank" style="flex:1; text-align:center; font-size:10px; font-weight:700; padding:3px 4px; border-radius:6px; background:#eff6ff; color:#1d4ed8; text-decoration:none;" title="Preview Template & .MD">👁 Preview</a>
                                        <a href="<?= site_url('document-templates/' . (int) $tpl['id'] . '/download') ?>" style="flex:1; text-align:center; font-size:10px; font-weight:700; padding:3px 4px; border-radius:6px; background:#f1f5f9; color:#0f172a; text-decoration:none;" title="Download Template">⬇ Unduh</a>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        </div>

                        <?php
                        $activeTplObj = $templates[0];
                        foreach ($templates as $tItem) {
                            if ((int) $tItem['id'] === $selectedTemplateId) {
                                $activeTplObj = $tItem;
                                break;
                            }
                        }
                        ?>
                        <div id="activeTemplateMdBox" style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:10px; padding:10px 12px; font-size:12px;">
                            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px;">
                                <div style="display:flex; align-items:center; gap:6px; color:#065f46; font-weight:800;">
                                    <span>🤖 Panduan AI (.md) Aktif:</span>
                                    <span id="activeTplMdNameBadge" style="background:#dcfce7; border:1px solid #86efac; padding:1px 8px; border-radius:999px; font-size:11px;"><?= esc($activeTplObj['name'] ?? '') ?></span>
                                </div>
                                <div style="display:flex; gap:6px;">
                                    <a id="activeTplPreviewLink" href="<?= site_url('document-templates/' . (int) ($activeTplObj['id'] ?? 0) . '/preview') ?>" target="_blank" style="font-size:11px; font-weight:700; color:#1d4ed8; text-decoration:none;">👁 Preview Template</a>
                                    <span>&bull;</span>
                                    <a id="activeTplDownloadMdLink" href="<?= site_url('document-templates/' . (int) ($activeTplObj['id'] ?? 0) . '/download-md') ?>" style="font-size:11px; font-weight:700; color:#047857; text-decoration:none;">⬇ Unduh .MD</a>
                                </div>
                            </div>
                            <details style="margin-top:6px;">
                                <summary style="cursor:pointer; font-size:11.5px; font-weight:700; color:#047857;">Lihat instruksi pengisian .md yang dibaca AI untuk template ini</summary>
                                <pre id="activeTplMdContentPre" style="margin:6px 0 0; padding:8px 10px; background:#ffffff; border:1px solid #bbf7d0; border-radius:8px; font-family:monospace; font-size:11px; color:#0f172a; white-space:pre-wrap; max-height:150px; overflow-y:auto;"><?= esc($activeTplObj['md_content'] ?? '') ?></pre>
                            </details>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- B. Informasi dan Brief untuk AI -->
                <div style="display:flex; flex-direction:column; gap:10px; margin-top:14px;">
                    <div style="display:flex; justify-content:space-between; align-items:center;">
                        <strong style="font-size:13px; color:#1e293b;">B. Informasi dan Brief untuk AI</strong>
                        <small style="color:#64748b; font-size:11px;">ⓘ Data dasar event terisi otomatis.</small>
                    </div>

                    <div class="ai-brief-tabs">
                        <button type="button" class="ai-brief-tab is-active" onclick="switchBriefTab(this, 'tab-system')">Data dari Sistem</button>
                        <button type="button" class="ai-brief-tab" onclick="switchBriefTab(this, 'tab-brief')">Tambahan Brief untuk AI</button>
                    </div>

                    <div id="tab-system">
                        <div class="ai-brief-grid">
                            <div class="ai-field">
                                <label>Nama Event</label>
                                <input type="text" class="ai-input" name="event_title" value="<?= esc($eventTitle) ?>" readonly>
                            </div>
                            <div class="ai-field">
                                <label>Kampus Pelaksana</label>
                                <input type="text" class="ai-input" name="campus" value="<?= esc($eventCampus) ?>" placeholder="Contoh: UBSI Kampus Dewi Sartika B">
                            </div>
                            <div class="ai-field">
                                <label>Tanggal</label>
                                <input type="text" class="ai-input" name="event_date" value="<?= esc($eventDate) ?>" readonly>
                            </div>
                            <div class="ai-field">
                                <label>Lokasi</label>
                                <input type="text" class="ai-input" name="location" value="<?= esc($eventLocation) ?>" readonly>
                            </div>
                            <div class="ai-field" style="grid-column: 1 / -1;">
                                <label>
                                    <span>Tujuan Kegiatan</span>
                                    <span class="ai-char-count" id="count-goals">104/500</span>
                                </label>
                                <textarea id="input-goals" name="goals" class="ai-textarea" rows="2" oninput="updateCharCount(this, 'count-goals', 500)"><?= esc($defaultGoals) ?></textarea>
                            </div>
                            <div class="ai-field" style="grid-column: 1 / -1;">
                                <label>
                                    <span>Target Peserta</span>
                                    <span class="ai-char-count" id="count-target">56/500</span>
                                </label>
                                <textarea id="input-target" name="target_participants" class="ai-textarea" rows="2" oninput="updateCharCount(this, 'count-target', 500)"><?= esc($defaultTarget) ?></textarea>
                            </div>
                        </div>
                    </div>

                    <div id="tab-brief" style="display:none;">
                        <div class="ai-field">
                            <label>
                                <span>Instruksi Khusus untuk AI</span>
                                <span class="ai-char-count" id="count-brief">0/1000</span>
                            </label>
                            <textarea
                                id="input-custom-brief"
                                name="custom_brief"
                                class="ai-textarea"
                                rows="5"
                                placeholder="Tuliskan poin khusus, narasumber yang ingin dicantumkan, target nominal beasiswa, atau kebutuhan fasilitas khusus yang perlu dirinci oleh AI..."
                                oninput="updateCharCount(this, 'count-brief', 1000)"
                            ></textarea>
                            <small style="color:#64748b; font-size:11px; margin-top:2px;">AI akan menggabungkan instruksi ini ke dalam susunan bab dan tabel.</small>
                        </div>
                    </div>
                </div>

                <!-- C. Pilih Bagian yang Digenerate AI -->
                <div style="display:flex; flex-direction:column; gap:8px; margin-top:14px;">
                    <div>
                        <strong style="font-size:13px; color:#1e293b;">C. Pilih Bagian yang Digenerate AI</strong>
                        <small style="display:block; color:#64748b; font-size:11px;">Centang bagian yang ingin dibuat oleh AI. Anda tetap dapat mengedit hasilnya nanti.</small>
                    </div>

                    <div class="ai-sec-grid">
                        <?php foreach ($allSections as $sKey => $sVal): ?>
                            <label class="ai-sec-item">
                                <input type="checkbox" name="sections[]" value="<?= esc($sKey) ?>" <?= $sVal['checked'] ? 'checked' : '' ?>>
                                <span><?= esc($sVal['label']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="ai-actions-row" style="margin-top:18px;">
                    <button type="button" class="ai-btn" onclick="resetForm()">
                        🔄 Reset Form
                    </button>
                    <button type="submit" id="btnGenerate" class="ai-btn ai-btn-ai-gen">
                        <span>✨ Generate Isi <?= esc($docTitleLabel) ?> dengan AI</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- KOLOM 3: Preview Dokumen -->
        <div class="ai-card ai-preview-card">
            <div class="ai-preview-bar">
                <strong style="font-size:13.5px; display:flex; align-items:center; gap:6px;">
                    <span>📄 Preview Dokumen</span>
                </strong>
                <div class="ai-preview-tools">
                    <button type="button" id="tabBtnPreview" class="ai-preview-tool-btn is-active" onclick="switchPreviewMode('rendered')">👁 Preview</button>
                    <button type="button" id="tabBtnEdit" class="ai-preview-tool-btn" onclick="switchPreviewMode('editor')">✏️ Edit Teks</button>
                    <button type="button" class="ai-preview-tool-btn" onclick="toggleFullscreenCanvas()" title="Layar Penuh">⛶</button>
                </div>
            </div>

<?php
$coverLogoSrc = $coverLogoDataUri ?? ($selectedTemplateId > 0 ? site_url('document-templates/' . $selectedTemplateId . '/logo') : base_url('assets/img/ubsi-logo.png'));
$eventYear = date('Y', strtotime($event['date'] ?? 'now')) ?: date('Y');
$defaultCoverHtml = '<div class="doc-cover-page ai-doc-cover" style="page-break-after:always; border-bottom:2px solid #2563eb; padding:14px 10px 20px; margin-bottom:18px; text-align:center;">'
    . '<div class="ai-doc-cover-brand" style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px; border-bottom:1.5px solid #2563eb; padding-bottom:8px;">'
    . '<strong style="font-size:12px; color:#1e3a8a; font-weight:900;">BSI GROUP</strong>'
    . '<span style="font-size:9.5px; color:#2563eb; font-weight:700;">Kampus Digital Kreatif</span>'
    . '</div>'
    . '<div style="font-size:16px; font-weight:900; color:#0f172a; margin:8px 0 4px; text-transform:uppercase; letter-spacing:0.5px;">' . strtoupper(esc($docTitleLabel)) . ' KEGIATAN</div>'
    . '<div class="ai-doc-cover-event" style="font-size:13.5px; font-weight:800; color:#1d4ed8; margin:0 0 4px; line-height:1.35;">' . esc($eventTitle) . '</div>'
    . '<div style="font-size:11px; font-weight:700; color:#475569; font-style:italic; margin:0 0 8px;">&ldquo;Kegiatan ' . esc($eventCategory) . ' &amp; Pengembangan Kompetensi Kampus&rdquo;</div>'
    . '<div style="font-size:11px; font-weight:700; color:#0f172a; margin:0 0 14px;">' . esc($eventDate) . '</div>'
    . '<div style="margin:14px auto; text-align:center;">'
    . '<img class="doc-cover-logo-img" src="' . esc($coverLogoSrc) . '" alt="Logo Cover" width="115" height="115" style="width:115px; height:115px; object-fit:contain; display:inline-block;">'
    . '</div>'
    . '<div class="ai-doc-cover-meta" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:8px 14px; display:inline-block; text-align:left; font-size:10.5px; margin:8px auto 14px; min-width:240px;">'
    . '<table style="width:100%; border-collapse:collapse; border:none;">'
    . '<tr><td style="border:none; padding:2px 4px; color:#64748b; width:65px;">Tanggal</td><td style="border:none; padding:2px 4px; font-weight:700; color:#0f172a;">: ' . esc($eventDate) . '</td></tr>'
    . '<tr><td style="border:none; padding:2px 4px; color:#64748b;">Lokasi</td><td style="border:none; padding:2px 4px; font-weight:700; color:#0f172a;">: ' . esc($eventLocation) . '</td></tr>'
    . '<tr><td style="border:none; padding:2px 4px; color:#64748b;">Kampus</td><td style="border:none; padding:2px 4px; font-weight:700; color:#0f172a;">: ' . esc($eventCampus) . '</td></tr>'
    . '</table>'
    . '</div>'
    . '<div style="margin-top:10px; padding-top:10px; border-top:1px solid #e2e8f0; text-align:center; line-height:1.4;">'
    . '<div style="font-size:11.5px; font-weight:900; color:#0f172a; text-transform:uppercase;">UNIVERSITAS BINA SARANA INFORMATIKA</div>'
    . '<div style="font-size:11px; font-weight:800; color:#1e40af; text-transform:uppercase;">' . esc($eventCampus) . '</div>'
    . '<div style="font-size:10.5px; font-weight:800; color:#475569;">' . esc((string) $eventYear) . '</div>'
    . '</div>'
    . '</div>';
$renderedCoverHtml = ! empty($coverHtml) ? $coverHtml : $defaultCoverHtml;
$cleanInitialBody = trim((string) ($initialBodyHtml ?? $initialContent ?? ''));
if ($cleanInitialBody === '' || stripos($cleanInitialBody, 'Proposal otomatis dibuat dari data event') !== false || mb_strlen(strip_tags($cleanInitialBody)) < 100) {
    $cleanInitialBody = '';
}
?>
            <!-- Canvas View -->
            <div class="ai-doc-canvas" id="docCanvasWrap">
                <!-- Rendered Visual Sheet -->
                <div class="ai-doc-sheet" id="renderedSheet">
                    <div id="sheetContent">
                        <!-- Cover Page (Preserves format & logo from template) -->
                        <div id="sheetCoverBox"><?= $renderedCoverHtml ?></div>

                        <!-- Content Body -->
                        <div class="ai-doc-body" id="sheetBodyText">
                            <?php if ($cleanInitialBody !== ''): ?>
                                <?= $cleanInitialBody ?>
                            <?php else: ?>
                                <h4 style="text-align:center;">KATA PENGANTAR</h4>
                                <p>Puji syukur kami panjatkan ke hadirat Tuhan Yang Maha Esa karena atas rahmat dan karunia-Nya, <?= strtolower(esc($docTitleLabel)) ?> kegiatan <strong><?= esc($eventTitle) ?></strong> di lingkungan <strong><?= esc($eventCampus) ?></strong> ini dapat disusun dengan baik.</p>
                                <p>Dokumen ini disusun sebagai pedoman pelaksanaan dan acuan resmi dalam menyelenggarakan kegiatan guna memberikan wawasan serta manfaat optimal bagi <?= esc($defaultTarget) ?></p>

                                <h4 style="text-align:center;">BAB I PENDAHULUAN</h4>
                                <p><strong>1.1. Latar Belakang</strong><br>
                                Pendidikan tinggi memegang peranan krusial dalam membentuk generasi profesional yang kompetitif di era transformasi digital. Dalam rangka mendukung peningkatan literasi teknologi, pengembangan potensi generasi muda, serta sosialisasi program unggulan kampus, Universitas Bina Sarana Informatika (<?= esc($eventCampus) ?>) menyelenggarakan kegiatan <strong><?= esc($eventTitle) ?></strong>.</p>
                                
                                <p><strong>1.2. Tujuan Kegiatan</strong><br>
                                <?= esc($defaultGoals) ?></p>

                                <p><strong>1.3. Manfaat Kegiatan</strong><br>
                                Memberikan pemahaman aplikatif kepada peserta, mempererat kemitraan institusi, serta meningkatkan brand awareness Universitas Bina Sarana Informatika sebagai Kampus Digital Kreatif.</p>

                                <h4 style="text-align:center;">BAB II PELAKSANAAN KEGIATAN</h4>
                                <p><strong>2.1. Waktu &amp; Tempat Pelaksanaan</strong><br>
                                Tanggal: <?= esc($eventDate) ?><br>
                                Lokasi: <?= esc($eventLocation) ?><br>
                                Penyelenggara: <?= esc($eventCampus) ?> (PIC: <?= esc($eventPic) ?>)</p>

                                <p><strong>2.2. Susunan Acara (Rundown)</strong></p>
                                <table>
                                    <thead>
                                        <tr><th>No</th><th>Waktu</th><th>Sub Acara / Agenda</th><th>Keterangan / PIC</th></tr>
                                    </thead>
                                    <tbody>
                                        <tr><td>1</td><td>08.30 - 09.00</td><td>Registrasi &amp; Pembukaan Acara</td><td>Panitia Pelaksana</td></tr>
                                        <tr><td>2</td><td>09.00 - 11.00</td><td>Sesi Materi Inti: <?= esc($eventTitle) ?></td><td>Narasumber &amp; Moderator</td></tr>
                                        <tr><td>3</td><td>11.00 - 12.00</td><td>Tanya Jawab, Evaluasi &amp; Penutupan</td><td>Seluruh Peserta</td></tr>
                                    </tbody>
                                </table>

                                <p><strong>2.3. Perencanaan Anggaran Biaya (RAB)</strong></p>
                                <table>
                                    <thead>
                                        <tr><th>No</th><th>Uraian Kebutuhan</th><th>Biaya</th><th>Jumlah</th><th>Total (Rp)</th></tr>
                                    </thead>
                                    <tbody>
                                        <tr><td>1</td><td>Konsumsi Peserta, Narasumber &amp; Panitia</td><td>Rp. 1.500.000</td><td>1 Paket</td><td>Rp. 1.500.000</td></tr>
                                        <tr><td>2</td><td>Perlengkapan, Modul &amp; Media Promosi</td><td>Rp. 750.000</td><td>1 Paket</td><td>Rp. 750.000</td></tr>
                                        <tr><td>3</td><td>Dokumentasi &amp; Sertifikat Kegiatan</td><td>Rp. 500.000</td><td>1 Paket</td><td>Rp. 500.000</td></tr>
                                        <tr><th colspan="4">TOTAL ANGGARAN</th><th>Rp. 2.750.000</th></tr>
                                    </tbody>
                                </table>

                                <h4 style="text-align:center;">BAB III PENUTUP</h4>
                                <p>Demikian <?= strtolower(esc($docTitleLabel)) ?> kegiatan <strong><?= esc($eventTitle) ?></strong> ini kami buat dengan sebenarnya. Semoga kegiatan ini dapat berjalan lancar, mencapai tujuan yang ditetapkan, dan memberikan manfaat bagi seluruh peserta.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Textarea Editor (Hidden by default) -->
                <textarea
                    id="rawEditorText"
                    class="ai-textarea"
                    style="width:100%; max-width:440px; height:580px; display:none; font-family:monospace; font-size:11.5px; line-height:1.5; padding:16px;"
                    oninput="document.getElementById('sheetBodyText').innerHTML = this.value;"
                ><?= esc($cleanInitialBody) ?></textarea>
            </div>

            <!-- Hasil Generate Action Footer -->
            <div class="ai-result-box">
                <div style="display:flex; justify-content:space-between; align-items:center;">
                    <span class="ai-result-badge" id="genBadge">
                        ✓ <?= $isGenerated ? 'Telah dibuat' : 'Draft Standar Siap' ?>
                    </span>
                    <small style="color:#64748b; font-size:11px;">Template Resmi BSI Group</small>
                </div>
                <p style="margin:0; font-size:12px; color:#475569;" id="genStatusDesc">
                    Dokumen <?= strtolower(esc($docTitleLabel)) ?> telah siap menggunakan template resmi institusi dengan bantuan AI.
                </p>
                <div class="ai-result-buttons">
                    <button type="button" class="ai-btn" style="flex:1; padding:8px 12px; font-size:12px;" onclick="downloadWordDoc()">
                        <span style="color:#2563eb;">⬇</span> Download Word (.docx)
                    </button>
                    <button type="button" class="ai-btn" style="flex:1; padding:8px 12px; font-size:12px;" onclick="downloadPdfDoc()">
                        <span style="color:#dc2626;">⬇</span> Download PDF
                    </button>
                    <button type="button" class="ai-btn ai-btn-primary" style="width:100%; padding:10px 14px; font-size:13px;" onclick="saveToEventDocument()">
                        💾 Simpan ke Dokumen Event
                    </button>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- Modal Ubah Event -->
<div class="ai-modal-overlay" id="eventPickerModal" hidden onclick="if(event.target===this)closeEventPickerModal()">
    <div class="ai-modal">
        <div class="ai-modal-head">
            <h3 style="margin:0; font-size:16px; font-weight:800;">Pilih Event untuk Generate Dokumen</h3>
            <button type="button" style="background:none; border:none; font-size:20px; cursor:pointer;" onclick="closeEventPickerModal()">&times;</button>
        </div>
        <div style="padding:12px 20px; border-bottom:1px solid #e2e8f0;">
            <input
                type="text"
                class="ai-input"
                style="width:100%;"
                placeholder="🔍 Ketik nama event atau kode untuk mencari..."
                oninput="filterEventList(this.value)"
            >
        </div>
        <div class="ai-modal-body" id="eventListContainer">
            <?php foreach ($allEvents as $ev): ?>
                <?php
                $evId = (int) ($ev['db_id'] ?? $ev['id'] ?? 0);
                $evCode = (string) ($ev['id'] ?? $ev['code'] ?? '');
                $evTitle = (string) ($ev['title'] ?? '');
                $evCampus = (string) ($ev['campus'] ?? '');
                $isSelected = $evId === $eventDbId || $evCode === $eventCode;
                ?>
                <a
                    class="ai-event-item <?= $isSelected ? 'is-selected' : '' ?>"
                    href="<?= site_url('documents/generate?event_id=' . urlencode((string) $evId) . '&type=' . urlencode($selectedDocType)) ?>"
                    data-search="<?= strtolower(esc($evTitle . ' ' . $evCode . ' ' . $evCampus)) ?>"
                >
                    <div>
                        <strong style="font-size:13.5px;"><?= esc($evTitle) ?></strong>
                        <div style="font-size:11.5px; color:#64748b; margin-top:2px;">
                            <span><?= esc($evCode) ?></span> &middot; <span><?= esc($evCampus) ?></span>
                        </div>
                    </div>
                    <?php if ($isSelected): ?>
                        <span style="font-size:11px; font-weight:700; color:#2563eb; background:#eff6ff; padding:2px 8px; border-radius:999px;">Aktif</span>
                    <?php else: ?>
                        <span style="font-size:12px; color:#64748b;">Pilih &rarr;</span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<script>
function updateCharCount(el, targetId, max) {
    const len = el.value.length;
    document.getElementById(targetId).textContent = len + '/' + max;
}

function switchBriefTab(btn, targetId) {
    document.querySelectorAll('.ai-brief-tab').forEach(b => b.classList.remove('is-active'));
    btn.classList.add('is-active');
    document.getElementById('tab-system').style.display = targetId === 'tab-system' ? 'block' : 'none';
    document.getElementById('tab-brief').style.display = targetId === 'tab-brief' ? 'block' : 'none';
}

// Ekstrak isi body bersih tanpa wrapper visual halaman (.ai-a4-page)
function getCleanBodyHtml() {
    const sheet = document.getElementById('sheetBodyText');
    if (!sheet) return '';
    const pageInnerNodes = sheet.querySelectorAll('.ai-a4-page-inner');
    if (pageInnerNodes.length > 0) {
        const parts = [];
        pageInnerNodes.forEach((inner) => {
            parts.push(inner.innerHTML.trim());
        });
        return parts.join('\n\n');
    }
    return sheet.innerHTML.trim();
}

// Bagi otomatis tampilan Preview menjadi beberapa lembar Halaman A4 (Halaman 1 Cover, Halaman 2, 3, dst.)
function renderPaginatedPreviewPages() {
    const coverBox = document.getElementById('sheetCoverBox');
    const sheet = document.getElementById('sheetBodyText');
    if (!sheet) return;

    const rawHtml = getCleanBodyHtml();
    if (!rawHtml) return;

    const temp = document.createElement('div');
    temp.innerHTML = rawHtml;

    // Jika dibungkus satu .doc-body-page, buka anak-anaknya
    let sourceParent = temp;
    if (temp.children.length === 1 && temp.children[0].classList.contains('doc-body-page')) {
        sourceParent = temp.children[0];
    }

    const pages = [];
    let currentNodes = [];

    const isMajorChapterNode = (el) => {
        if (!el || el.nodeType !== 1) return false;
        const tag = el.tagName.toLowerCase();
        if (el.classList.contains('page-break')) return 'break-only';
        if (['h1', 'h2', 'h3', 'h4', 'p'].includes(tag)) {
            const txt = (el.textContent || '').trim();
            if (/^(?:KATA\s+PENGANTAR|DAFTAR\s+ISI|BAB\s+[IVX0-9]+|LAMPIRAN|[EFGIJ]\.\s+(?:KONSEP|SUSUNAN|RUNDOWN|RENCANA\s+ANGGARAN|REALISASI\s+ANGGARAN|PENUTUP))\b/i.test(txt)) {
                if (tag === 'p' && txt.length > 75) return false;
                return true;
            }
        }
        return false;
    };

    Array.from(sourceParent.childNodes).forEach((node) => {
        if (node.nodeType === 3 && !(node.textContent || '').trim()) {
            return;
        }
        const breakType = isMajorChapterNode(node);
        if (breakType === 'break-only') {
            if (currentNodes.length > 0) {
                pages.push(currentNodes);
                currentNodes = [];
            }
            return;
        }
        if (breakType === true && currentNodes.length > 0) {
            pages.push(currentNodes);
            currentNodes = [];
        }
        currentNodes.push(node.cloneNode(true));
    });

    if (currentNodes.length > 0) {
        pages.push(currentNodes);
    }

    const totalPages = 1 + pages.length;

    // Update badge nomor halaman pada Cover (Halaman 1)
    if (coverBox) {
        let topBar = coverBox.querySelector('.ai-page-meta-top');
        if (!topBar) {
            topBar = document.createElement('div');
            topBar.className = 'ai-page-meta-top';
            coverBox.insertBefore(topBar, coverBox.firstChild);
        }
        topBar.innerHTML = '<span>Format A4 Resmi (.DOCX)</span><span class="ai-page-meta-badge">Halaman 1 dari ' + totalPages + ' • Cover</span>';
    }

    sheet.innerHTML = '';
    pages.forEach((nodeList, idx) => {
        const pageNum = idx + 2;
        const pageCard = document.createElement('div');
        pageCard.className = 'ai-a4-page';

        const topMeta = document.createElement('div');
        topMeta.className = 'ai-page-meta-top';
        topMeta.innerHTML = '<span>BSI Group • Kampus Digital Kreatif</span><span class="ai-page-meta-badge">Halaman ' + pageNum + ' dari ' + totalPages + '</span>';

        const inner = document.createElement('div');
        inner.className = 'ai-a4-page-inner';
        inner.style.flex = '1';
        nodeList.forEach((n) => inner.appendChild(n));

        const footMeta = document.createElement('div');
        footMeta.className = 'ai-page-meta-foot';
        footMeta.innerHTML = '<span>Universitas Bina Sarana Informatika</span><strong>Halaman ' + pageNum + ' dari ' + totalPages + '</strong>';

        pageCard.appendChild(topMeta);
        pageCard.appendChild(inner);
        pageCard.appendChild(footMeta);
        sheet.appendChild(pageCard);
    });
}

function switchPreviewMode(mode) {
    const btnPreview = document.getElementById('tabBtnPreview');
    const btnEdit = document.getElementById('tabBtnEdit');
    const sheet = document.getElementById('renderedSheet');
    const editor = document.getElementById('rawEditorText');

    if (mode === 'editor') {
        btnPreview.classList.remove('is-active');
        btnEdit.classList.add('is-active');
        editor.value = getCleanBodyHtml();
        sheet.style.display = 'none';
        editor.style.display = 'block';
    } else {
        btnEdit.classList.remove('is-active');
        btnPreview.classList.add('is-active');
        document.getElementById('sheetBodyText').innerHTML = editor.value;
        renderPaginatedPreviewPages();
        editor.style.display = 'none';
        sheet.style.display = 'block';
    }
}

function toggleFullscreenCanvas() {
    const wrap = document.getElementById('docCanvasWrap');
    if (!document.fullscreenElement) {
        wrap.requestFullscreen().catch(()=>{});
    } else {
        document.exitFullscreen().catch(()=>{});
    }
}

function syncEventData() {
    document.getElementById('input-goals').value = '<?= esc($defaultGoals, 'js') ?>';
    document.getElementById('input-target').value = '<?= esc($defaultTarget, 'js') ?>';
    updateCharCount(document.getElementById('input-goals'), 'count-goals', 500);
    updateCharCount(document.getElementById('input-target'), 'count-target', 500);
}

function resetForm() {
    document.getElementById('aiGenerateForm').reset();
    syncEventData();
}

function openEventPickerModal() {
    document.getElementById('eventPickerModal').removeAttribute('hidden');
}
function closeEventPickerModal() {
    document.getElementById('eventPickerModal').setAttribute('hidden', '');
}
function filterEventList(q) {
    q = q.toLowerCase();
    document.querySelectorAll('#eventListContainer .ai-event-item').forEach(item => {
        const text = item.getAttribute('data-search') || '';
        item.style.display = text.includes(q) ? 'flex' : 'none';
    });
}

// Ambil gabungan HTML Cover (beserta Logo) + Isi Dokumen sesuai Preview
function getFullPreviewDocumentHtml() {
    const coverBox = document.getElementById('sheetCoverBox');
    const editor = document.getElementById('rawEditorText');
    let coverPart = '';
    if (coverBox) {
        const cloneCover = coverBox.cloneNode(true);
        cloneCover.querySelectorAll('.ai-page-meta-top, .ai-page-meta-foot').forEach(el => el.remove());
        coverPart = cloneCover.innerHTML.trim();
    }
    const bodyPart = (editor && editor.style.display !== 'none')
        ? editor.value.trim()
        : getCleanBodyHtml();

    if (bodyPart.indexOf('doc-cover-page') !== -1 || bodyPart.indexOf('ai-doc-cover') !== -1) {
        return bodyPart;
    }
    return coverPart + '\n<div class="doc-body-page">' + bodyPart + '</div>';
}

document.addEventListener('DOMContentLoaded', function() {
    renderPaginatedPreviewPages();
});

// Proses Generate dengan AI
function processGenerateAi() {
    const btn = document.getElementById('btnGenerate');
    const origText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span>⚡ Menghubungi AI...</span>';

    const form = document.getElementById('aiGenerateForm');
    const formData = new FormData(form);
    if (!formData.has('_token')) {
        formData.append('_token', '<?= csrf_token() ?>');
    }

    fetch('<?= site_url('documents/generate/process') ?>', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': '<?= csrf_token() ?>'
        },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = origText;

        if (data.ok) {
            if (data.cover_html && document.getElementById('sheetCoverBox')) {
                document.getElementById('sheetCoverBox').innerHTML = data.cover_html;
            }
            const bodyHtml = data.content_html || data.content || '';
            document.getElementById('sheetBodyText').innerHTML = bodyHtml;
            document.getElementById('rawEditorText').value = bodyHtml;
            
            document.getElementById('genBadge').textContent = '✓ Berhasil dibuat oleh AI';
            document.getElementById('genBadge').style.background = '#dcfce7';
            document.getElementById('genBadge').style.color = '#15803d';
            document.getElementById('genStatusDesc').textContent = 'Dokumen ' + '<?= esc($docTitleLabel) ?>'.toLowerCase() + ' berhasil digenerate menggunakan template resmi dengan AI.';
            
            // Switch to preview mode
            switchPreviewMode('rendered');
        } else {
            alert(data.message || 'Gagal memproses generate dokumen.');
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = origText;
        alert('Terjadi kesalahan koneksi saat generate AI.');
    });
}

// Simpan Dokumen ke Dokumen Event
function saveToEventDocument(btnEl) {
    const fullContent = getFullPreviewDocumentHtml();
    const templateInput = document.querySelector('input[name="template_id"]:checked');
    const templateId = templateInput ? templateInput.value : '<?= esc((string) $selectedTemplateId) ?>';

    const saveBtn = btnEl || document.querySelector('button[onclick*="saveToEventDocument"]');
    const origLabel = saveBtn ? saveBtn.innerHTML : '';
    if (saveBtn) {
        saveBtn.disabled = true;
        saveBtn.innerHTML = '⏳ Menyimpan ke Dokumen Event...';
    }

    const formData = new FormData();
    formData.append('_token', '<?= csrf_token() ?>');
    formData.append('event_id', '<?= esc((string) $eventDbId) ?>');
    formData.append('type', '<?= esc($selectedDocType) ?>');
    formData.append('template_id', templateId);
    formData.append('content', fullContent);

    fetch('<?= site_url('documents/generate/save') ?>', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': '<?= csrf_token() ?>',
            'Accept': 'application/json'
        },
        body: formData
    })
    .then(async (r) => {
        const text = await r.text();
        try {
            return JSON.parse(text);
        } catch (e) {
            throw new Error('Server status ' + r.status);
        }
    })
    .then(data => {
        if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.innerHTML = origLabel;
        }
        if (data && data.ok) {
            alert('✓ Sukses! ' + data.message);
            window.location.href = data.redirect_url || '<?= site_url('documents') ?>';
        } else {
            alert('Gagal menyimpan: ' + ((data && data.message) || 'Unknown error'));
        }
    })
    .catch((err) => {
        if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.innerHTML = origLabel;
        }
        alert('Gagal menyimpan ke Dokumen Event (' + (err && err.message ? err.message : 'Koneksi') + ').');
    });
}

function downloadWordDoc() {
    submitExportForm('<?= site_url('documents/generate/export-word') ?>', '_self');
}

function downloadPdfDoc() {
    submitExportForm('<?= site_url('documents/generate/export-pdf') ?>', '_blank');
}

function submitExportForm(actionUrl, targetWindow) {
    const fullContent = getFullPreviewDocumentHtml();
    const templateInput = document.querySelector('input[name="template_id"]:checked');
    const templateId = templateInput ? templateInput.value : '<?= esc((string) $selectedTemplateId) ?>';

    const form = document.createElement('form');
    form.method = 'POST';
    form.action = actionUrl;
    form.target = targetWindow || '_self';
    form.style.display = 'none';

    const fields = {
        '_token': '<?= csrf_token() ?>',
        'event_id': '<?= esc((string) $eventDbId) ?>',
        'type': '<?= esc($selectedDocType) ?>',
        'template_id': templateId,
        'content': fullContent
    };

    Object.keys(fields).forEach((k) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = k;
        input.value = fields[k];
        form.appendChild(input);
    });

    document.body.appendChild(form);
    form.submit();
    setTimeout(() => {
        if (form.parentNode) {
            form.parentNode.removeChild(form);
        }
    }, 500);
}

const AI_TEMPLATES_MAP = <?= json_encode(array_column($templates, null, 'id'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

function selectAiTemplateCard(tplId, radioEl) {
    document.querySelectorAll('.ai-tpl-card').forEach(c => c.classList.remove('is-active'));
    if (radioEl && radioEl.closest('.ai-tpl-card')) {
        radioEl.closest('.ai-tpl-card').classList.add('is-active');
    }
    const tpl = AI_TEMPLATES_MAP[tplId];
    if (!tpl) return;
    const badge = document.getElementById('activeTplMdNameBadge');
    if (badge) badge.textContent = tpl.name || '';
    const pre = document.getElementById('activeTplMdContentPre');
    if (pre) pre.textContent = tpl.md_content || '';
    const prevLink = document.getElementById('activeTplPreviewLink');
    if (prevLink) prevLink.href = '<?= site_url('document-templates') ?>/' + encodeURIComponent(tplId) + '/preview';
    const dlMdLink = document.getElementById('activeTplDownloadMdLink');
    if (dlMdLink) dlMdLink.href = '<?= site_url('document-templates') ?>/' + encodeURIComponent(tplId) + '/download-md';
    const logoImg = document.querySelector('#sheetCoverBox .doc-cover-logo-img');
    if (logoImg) {
        logoImg.src = tpl.cover_logo_url || ('<?= site_url('document-templates') ?>/' + encodeURIComponent(tplId) + '/logo');
    }
}
</script>

