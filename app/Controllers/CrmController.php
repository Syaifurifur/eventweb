<?php

namespace App\Controllers;

use App\Libraries\CrmAiAssistantService;
use App\Libraries\EventHubCrmBridge;
use App\Models\CampusModel;
use App\Models\CrmLeadLogModel;
use App\Models\CrmLeadModel;
use App\Models\CrmUploadBatchModel;
use App\Models\CrmUserModel;
use App\Models\EventModel;
use App\Models\NotificationModel;
use App\Models\UserModel;
use App\Services\CrmAnalyticsService;

class CrmController extends BaseController
{
    public function login()
    {
        if (session('crmLoggedIn') || (new EventHubCrmBridge())->signIn()) {
            return redirect()->to(site_url('crm'));
        }

        return view('pages/crm_login', [
            'title' => 'Login CRM',
            'canRegisterCrmUser' => session('isLoggedIn') && session('user.role') === 'Kepala Kampus' && (int) session('user.campus_id') > 0,
            'registeringCampus' => $this->currentEventHubCampus(),
        ]);
    }

    public function attempt()
    {
        $username = strtolower(trim((string) $this->request->getPost('username')));
        $password = (string) $this->request->getPost('password');

        if ($username === '' || $password === '') {
            return redirect()->back()->withInput()->with('error', 'Username dan password wajib diisi.');
        }

        $userModel = new CrmUserModel();
        $user = $userModel->where('username', $username)->first();

        if (! $user || ! password_verify($password, (string) $user['password_hash'])) {
            return redirect()->back()->withInput()->with('error', 'Username atau password CRM salah.');
        }

        if (($user['status'] ?? '') === 'Review') {
            return redirect()->back()->withInput()->with('error', 'Akun CRM masih menunggu review admin.');
        }

        if (($user['status'] ?? '') !== 'Active') {
            return redirect()->back()->withInput()->with('error', 'Akun CRM tidak aktif.');
        }

        session()->regenerate(true);
        session()->put([
            'crmLoggedIn' => true,
            'crmUser' => [
                'id' => (int) $user['id'],
                'username' => $user['username'],
                'name' => $user['full_name'],
                'role' => $user['role'],
                'campus_id' => $user['campus_id'] ?? null,
                'registered_by' => $user['registered_by'] ?? null,
            ],
        ]);

        $userModel->update($user['id'], ['last_login_at' => date('Y-m-d H:i:s')]);

        return redirect()->to(site_url('crm'))->with('success', 'Login CRM berhasil.');
    }

    public function storeRegistration()
    {
        if (session('crmLoggedIn')) {
            return redirect()->to(site_url('crm'));
        }

        if (! session('isLoggedIn') || session('user.role') !== 'Kepala Kampus') {
            return redirect()->to(site_url('crm/login'))->with('error', 'Pendaftaran user CRM hanya dapat dilakukan oleh Kepala Kampus.');
        }

        $campusId = (int) session('user.campus_id');
        $campus = $campusId > 0 ? (new CampusModel())->find($campusId) : null;
        if (! $campus) {
            return redirect()->to(site_url('crm/login'))->with('error', 'Kepala Kampus belum memiliki kampus pelaksana.');
        }

        $password = (string) $this->request->getPost('register_password');
        $confirmation = (string) $this->request->getPost('register_password_confirmation');

        if (strlen($password) < 6) {
            return redirect()->to(site_url('crm/login'))->withInput()->with('error', 'Password daftar CRM minimal 6 karakter.');
        }

        if ($password !== $confirmation) {
            return redirect()->to(site_url('crm/login'))->withInput()->with('error', 'Konfirmasi password CRM tidak sama.');
        }

        $fullName = trim((string) $this->request->getPost('register_full_name'));
        $model = new CrmUserModel();
        $ok = $model->insert([
            'username' => strtolower(trim((string) $this->request->getPost('register_username'))),
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'full_name' => $fullName,
            'role' => 'Agent',
            'status' => 'Review',
            'campus_id' => $campusId,
            'registered_by' => (int) session('user.id'),
        ]);

        if (! $ok) {
            return redirect()->to(site_url('crm/login'))->withInput()->with('error', implode(' ', $model->errors()));
        }

        $this->notifySystemAdmins('Pendaftaran akun CRM baru menunggu review: ' . $fullName . ' dari ' . session('user.name') . ' - ' . $campus['name'] . '.');

        return redirect()->to(site_url('crm/login'))->with('success', 'Pendaftaran CRM berhasil dikirim. Akun dapat digunakan setelah disetujui admin.');
    }

    public function logout()
    {
        session()->forget(['crmLoggedIn', 'crmUser']);

        if (session('isLoggedIn')) {
            return redirect()->to(site_url('dashboard'))->with('success', 'Anda sudah keluar dari CRM. Selama session EventHub masih aktif, akses CRM dapat dibuka otomatis.');
        }

        return redirect()->to(site_url('crm/login'))->with('success', 'Anda sudah logout dari CRM.');
    }

    public function index()
    {
        CrmLeadModel::clearUnfollowedStage1AutoMinatLabelsOnce();

        $leadModel = new CrmLeadModel();
        $userModel = new CrmUserModel();
        $isAdmin = $this->isCrmAdmin();
        $currentUserId = (int) session('crmUser.id');
        $currentCrmCampusId = $this->currentCrmCampusId();

        $defaultPmbPeriod = \App\Models\SystemSettingModel::getSetting('crm_default_pmb_period', 'September 2025 - September 2026');
        $availablePmbPeriods = $this->getAvailableCrmPmbPeriods();
        if (! isset($availablePmbPeriods[$defaultPmbPeriod])) {
            $availablePmbPeriods = [$defaultPmbPeriod => $defaultPmbPeriod] + $availablePmbPeriods;
        }
        $selectedPmbPeriod = trim((string) ($this->request->getGet('pmb_period') ?? ''));
        if ($selectedPmbPeriod === '') {
            $selectedPmbPeriod = ((int) $this->request->getGet('event_id')) > 0 ? 'all' : $defaultPmbPeriod;
        }

        // Calculate lead counts per PMB cluster taking account user/campus scope
        $pmbCountBuilder = (new CrmLeadModel())
            ->select('crm_leads.pmb_period, COUNT(*) AS total')
            ->join('events', 'events.id = crm_leads.event_id', 'left');
        if (! $isAdmin) {
            $pmbCountBuilder->where('crm_leads.agent_id', $currentUserId);
        } elseif ($currentCrmCampusId !== null) {
            $pmbCountBuilder->where('events.campus_id', $currentCrmCampusId);
        }
        $pmbCountRows = $pmbCountBuilder->groupBy('crm_leads.pmb_period')->findAll();
        $pmbPeriodCounts = [];
        $totalAllPmb = 0;
        foreach ($pmbCountRows as $pRow) {
            $pKey = $pRow['pmb_period'] ?: 'September 2025 - September 2026';
            $pCount = (int) $pRow['total'];
            $pmbPeriodCounts[$pKey] = ($pmbPeriodCounts[$pKey] ?? 0) + $pCount;
            $totalAllPmb += $pCount;
        }
        foreach ($availablePmbPeriods as $pKey => $pLabel) {
            if (! isset($pmbPeriodCounts[$pKey])) {
                $pmbPeriodCounts[$pKey] = 0;
            }
        }
        $pmbPeriodCounts['all'] = $totalAllPmb;

        $allowedSorts = ['latest', 'oldest', 'stage_asc', 'stage_desc', 'label_asc', 'label_desc'];
        $sort = trim((string) $this->request->getGet('sort'));
        if (! in_array($sort, $allowedSorts, true)) {
            $sort = 'latest';
        }

        $builder = $leadModel
            ->select('crm_leads.*, crm_users.full_name AS agent_name, crm_upload_batches.batch_code, events.code AS event_code, events.title AS event_title, campuses.name AS campus_name')
            ->join('crm_users', 'crm_users.id = crm_leads.agent_id', 'left')
            ->join('crm_upload_batches', 'crm_upload_batches.id = crm_leads.batch_id', 'left')
            ->join('events', 'events.id = crm_leads.event_id', 'left')
            ->join('campuses', 'campuses.id = events.campus_id', 'left');
        $this->applyLeadSorting($builder, $sort);

        if (! $isAdmin) {
            $builder->where('crm_leads.agent_id', $currentUserId);
        } elseif ($currentCrmCampusId !== null) {
            $builder->where('events.campus_id', $currentCrmCampusId);
        }

        $this->applyLeadFilters($builder);
        $allLeadBuilder = (new CrmLeadModel())
            ->select('crm_leads.*, events.campus_id')
            ->join('events', 'events.id = crm_leads.event_id', 'left')
            ->join('campuses', 'campuses.id = events.campus_id', 'left');
        if (! $isAdmin) {
            $allLeadBuilder->where('agent_id', $currentUserId);
        } elseif ($currentCrmCampusId !== null) {
            $allLeadBuilder->where('events.campus_id', $currentCrmCampusId);
        }
        $this->applyLeadFilters($allLeadBuilder);
        $allLeads = $allLeadBuilder->findAll();
        $perPage = 25;
        $totalLeads = count($allLeads);
        $totalPages = max(1, (int) ceil($totalLeads / $perPage));
        $currentPage = max(1, (int) $this->request->getGet('page'));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;
        $leads = $builder->findAll($perPage, $offset);
        $leadLogsByLeadId = $this->crmLeadLogsByLeadIds(array_map(
            static fn (array $lead): int => (int) $lead['id'],
            $leads,
        ));
        $events = $this->crmEventOptions();
        $crmUsersBuilder = $userModel->withDeleted()->orderBy('role', 'ASC')->orderBy('full_name', 'ASC');
        if ($currentCrmCampusId !== null) {
            $crmUsersBuilder->where('campus_id', $currentCrmCampusId);
        }
        $filters = [
            'q' => (string) $this->request->getGet('q'),
            'event_id' => (string) $this->request->getGet('event_id'),
            'campus_id' => (string) $this->request->getGet('campus_id'),
            'stage' => (string) $this->request->getGet('stage'),
            'label' => (string) $this->request->getGet('label'),
            'agent_id' => (string) $this->request->getGet('agent_id'),
            'school' => (string) $this->request->getGet('school'),
            'batch_id' => (string) $this->request->getGet('batch_id'),
            'from' => (string) $this->request->getGet('from'),
            'to' => (string) $this->request->getGet('to'),
            'unassigned' => (string) $this->request->getGet('unassigned'),
            'prospect_priority' => (string) $this->request->getGet('prospect_priority'),
            'pmb_period' => $selectedPmbPeriod,
            'sort' => $sort !== 'latest' ? $sort : '',
        ];
        $paginationQuery = array_filter($filters, static fn (string $value): bool => $value !== '');

        $crmUsersList = $crmUsersBuilder->findAll();
        $batches = $this->crmUploadBatches();
        $batchCount = count($this->crmUploadBatches(100));

        $agentDistribution = [];
        $autoAssignHistoryCount = 0;
        if ($isAdmin) {
            $scopeLeadsQuery = \Illuminate\Support\Facades\DB::table('crm_leads')
                ->select('crm_leads.id', 'crm_leads.agent_id', 'crm_leads.stage', 'crm_leads.label', 'crm_leads.responded_at')
                ->leftJoin('events', 'events.id', '=', 'crm_leads.event_id')
                ->whereNull('crm_leads.deleted_at');
            if ($currentCrmCampusId !== null) {
                $scopeLeadsQuery->where('events.campus_id', $currentCrmCampusId);
            }
            $this->applyPmbPeriodCondition($scopeLeadsQuery, $selectedPmbPeriod);
            $scopeLeads = $scopeLeadsQuery->get()->map(static fn ($row): array => (array) $row)->all();

            $activeAgentsOnly = $this->crmAgentOptions($currentCrmCampusId, true);
            $autoAssignedByAgent = $this->crmAutoAssignedCountsByAgent($currentCrmCampusId, $selectedPmbPeriod);
            $agentDistribution = $this->crmAgentMonitoring($scopeLeads, $activeAgentsOnly, $autoAssignedByAgent);
            usort($agentDistribution, static function (array $left, array $right): int {
                return strcmp((string) $left['campus'], (string) $right['campus'])
                    ?: ((int) $right['assigned'] <=> (int) $left['assigned'])
                    ?: strcmp((string) $left['name'], (string) $right['name']);
            });
            $autoAssignHistoryCount = count($this->crmAutoAssignHistory($currentCrmCampusId, $selectedPmbPeriod, 15));
        }

        return view('pages/crm_dashboard', [
            'title' => 'CRM Admin',
            'crmUser' => session('crmUser'),
            'isAdmin' => $isAdmin,
            'isSuperAdmin' => $this->isSuperAdmin(),
            'canRebalance' => $this->canRebalanceLeads(),
            'defaultPmbPeriod' => $defaultPmbPeriod,
            'availablePmbPeriods' => $availablePmbPeriods,
            'selectedPmbPeriod' => $selectedPmbPeriod,
            'pmbPeriodCounts' => $pmbPeriodCounts,
            'stats' => $this->crmStats($allLeads),
            'leads' => $leads,
            'leadLogsByLeadId' => $leadLogsByLeadId,
            'agents' => $this->crmAgentOptions($currentCrmCampusId),
            'agentDistribution' => $agentDistribution,
            'autoAssignHistoryCount' => $autoAssignHistoryCount,
            'users' => $crmUsersList,
            'userCount' => count($crmUsersList),
            'batches' => $batches,
            'batchCount' => $batchCount,
            'events' => $events,
            'campuses' => $this->crmCampusOptions($currentCrmCampusId),
            'filters' => $filters,
            'leadPagination' => [
                'current' => $currentPage,
                'perPage' => $perPage,
                'total' => $totalLeads,
                'totalPages' => $totalPages,
                'from' => $totalLeads === 0 ? 0 : $offset + 1,
                'to' => min($offset + $perPage, $totalLeads),
                'query' => $paginationQuery,
            ],
            'schools' => $this->schoolOptions($allLeads),
        ]);
    }

    public function uploadPage()
    {
        $this->requireCrmAdmin();

        $defaultPmbPeriod = \App\Models\SystemSettingModel::getSetting('crm_default_pmb_period', 'September 2025 - September 2026');
        $availablePmbPeriods = $this->getAvailableCrmPmbPeriods();
        if (! isset($availablePmbPeriods[$defaultPmbPeriod])) {
            $availablePmbPeriods = [$defaultPmbPeriod => $defaultPmbPeriod] + $availablePmbPeriods;
        }
        $selectedPmbPeriod = trim((string) (old('pmb_period') ?: ($this->request->getGet('pmb_period') ?? $defaultPmbPeriod)));
        if ($selectedPmbPeriod === '' || $selectedPmbPeriod === 'all') {
            $selectedPmbPeriod = $defaultPmbPeriod;
        }

        return view('pages/crm_upload', [
            'title' => 'Upload Data Excel CRM',
            'crmUser' => session('crmUser'),
            'isAdmin' => true,
            'events' => $this->crmEventOptions(),
            'availablePmbPeriods' => $availablePmbPeriods,
            'defaultPmbPeriod' => $defaultPmbPeriod,
            'selectedPmbPeriod' => $selectedPmbPeriod,
            'selectedEventId' => (string) (old('event_id') ?: ($this->request->getGet('event_id') ?? '')),
            'recentBatches' => $this->crmUploadBatches(5),
        ]);
    }

    public function uploadHistoryPage()
    {
        $this->requireCrmAdmin();

        return view('pages/crm_upload_history', [
            'title' => 'Riwayat Upload Excel CRM',
            'crmUser' => session('crmUser'),
            'isAdmin' => true,
            'batches' => $this->crmUploadBatches(100),
        ]);
    }

    public function usersPage()
    {
        $this->requireCrmAdmin();

        $currentCrmCampusId = $this->currentCrmCampusId();
        $crmUsersBuilder = (new CrmUserModel())
            ->select('crm_users.*, campuses.name AS campus_name')
            ->join('campuses', 'campuses.id = crm_users.campus_id', 'left')
            ->withDeleted()
            ->orderBy('crm_users.role', 'ASC')
            ->orderBy('crm_users.full_name', 'ASC');
        if ($currentCrmCampusId !== null) {
            $crmUsersBuilder->where('crm_users.campus_id', $currentCrmCampusId);
        }

        return view('pages/crm_users', [
            'title' => 'Manajemen User CRM',
            'crmUser' => session('crmUser'),
            'isAdmin' => true,
            'campusScope' => $currentCrmCampusId,
            'users' => $crmUsersBuilder->findAll(),
            'campuses' => $this->crmCampusOptions($currentCrmCampusId),
        ]);
    }

    public function agentMonitoring()
    {
        CrmLeadModel::clearUnfollowedStage1AutoMinatLabelsOnce();

        $isAdmin = $this->isCrmAdmin();
        $currentUserId = (int) session('crmUser.id');
        $currentCrmCampusId = $this->currentCrmCampusId();

        $defaultPmbPeriod = \App\Models\SystemSettingModel::getSetting('crm_default_pmb_period', 'September 2025 - September 2026');
        $availablePmbPeriods = $this->getAvailableCrmPmbPeriods();
        if (! isset($availablePmbPeriods[$defaultPmbPeriod])) {
            $availablePmbPeriods = [$defaultPmbPeriod => $defaultPmbPeriod] + $availablePmbPeriods;
        }
        $selectedPmbPeriod = trim((string) ($this->request->getGet('pmb_period') ?? ''));
        if ($selectedPmbPeriod === '') {
            $selectedPmbPeriod = 'all';
        }

        $leadQuery = \Illuminate\Support\Facades\DB::table('crm_leads')
            ->select('crm_leads.id', 'crm_leads.agent_id', 'crm_leads.stage', 'crm_leads.label', 'crm_leads.responded_at', 'events.campus_id', 'campuses.name AS campus_name')
            ->leftJoin('events', 'events.id', '=', 'crm_leads.event_id')
            ->leftJoin('campuses', 'campuses.id', '=', 'events.campus_id')
            ->whereNull('crm_leads.deleted_at');

        if (! $isAdmin) {
            $leadQuery->where('crm_leads.agent_id', $currentUserId);
        } elseif ($currentCrmCampusId !== null) {
            $leadQuery->where('events.campus_id', $currentCrmCampusId);
        }
        $this->applyPmbPeriodCondition($leadQuery, $selectedPmbPeriod);

        $leads = $leadQuery->get()->map(static fn ($row): array => (array) $row)->all();
        $agents = $this->crmAgentOptions($currentCrmCampusId);
        if (! $isAdmin) {
            $agents = array_values(array_filter($agents, static fn (array $agent): bool => (int) ($agent['id'] ?? 0) === $currentUserId));
        }

        $autoAssignedByAgent = $this->crmAutoAssignedCountsByAgent($currentCrmCampusId, $selectedPmbPeriod);
        $autoAssignHistory = $isAdmin
            ? $this->crmAutoAssignHistory($currentCrmCampusId, $selectedPmbPeriod, 15)
            : [];

        return view('pages/crm_agent_monitoring', [
            'title' => 'Monitoring Agent',
            'crmUser' => session('crmUser'),
            'isAdmin' => $isAdmin,
            'canRebalance' => $this->canRebalanceLeads(),
            'campusScope' => $currentCrmCampusId,
            'availablePmbPeriods' => $availablePmbPeriods,
            'selectedPmbPeriod' => $selectedPmbPeriod,
            'agentMonitoring' => $this->crmAgentMonitoring($leads, $agents, $autoAssignedByAgent),
            'autoAssignHistory' => $autoAssignHistory,
        ]);
    }

    public function analytics()
    {
        $isAdmin = $this->isCrmAdmin();
        $currentUserId = (int) session('crmUser.id');
        $currentCrmCampusId = $this->currentCrmCampusId();
        $builder = (new CrmLeadModel())
            ->select('crm_leads.*, events.code AS event_code, events.title AS event_title, events.category AS event_category, events.event_date, events.campus_id, campuses.name AS campus_name, crm_users.full_name AS agent_name')
            ->join('events', 'events.id = crm_leads.event_id', 'left')
            ->join('campuses', 'campuses.id = events.campus_id', 'left')
            ->join('crm_users', 'crm_users.id = crm_leads.agent_id', 'left')
            ->orderBy('crm_leads.created_at', 'DESC');

        if (! $isAdmin) {
            $builder->where('crm_leads.agent_id', $currentUserId);
        } elseif ($currentCrmCampusId !== null) {
            $builder->where('events.campus_id', $currentCrmCampusId);
        }

        $this->applyAnalyticsFilters($builder);
        $leads = $builder->findAll();
        $service = new CrmAnalyticsService();
        $slaStatus = trim((string) $this->request->getGet('sla_status'));
        $quality = trim((string) $this->request->getGet('quality'));
        $leads = $service->applyOperationalFilters($leads, $slaStatus, $quality);
        $analytics = $service->build($leads);
        $focus = trim((string) $this->request->getGet('focus'));
        $allowedFocus = [
            'total', 'valid', 'assigned', 'unassigned', 'processed', 'fresh', 'closing', 'backlog',
            'sla_missed', 'overdue', 'fresh7', 'data_quality', 'invalid_wa', 'duplicate',
            'missing_school', 'processed_unassigned', 'closing_unverified',
        ];
        if (! in_array($focus, $allowedFocus, true)) {
            $focus = '';
        }

        $events = $this->crmEventOptions();
        $categories = [];
        foreach ($events as $event) {
            $category = trim((string) ($event['category'] ?? ''));
            if ($category !== '') {
                $categories[$category] = $category;
            }
        }
        ksort($categories);

        $filters = [
            'from' => (string) $this->request->getGet('from'),
            'to' => (string) $this->request->getGet('to'),
            'campus_id' => (string) $this->request->getGet('campus_id'),
            'event_id' => (string) $this->request->getGet('event_id'),
            'category' => (string) $this->request->getGet('category'),
            'school' => (string) $this->request->getGet('school'),
            'agent_id' => (string) $this->request->getGet('agent_id'),
            'stage' => (string) $this->request->getGet('stage'),
            'label' => (string) $this->request->getGet('label'),
            'assignment' => (string) $this->request->getGet('assignment'),
            'sla_status' => $slaStatus,
            'quality' => $quality,
        ];

        return view('pages/crm_analytics', [
            'title' => 'Analisis CRM',
            'crmUser' => session('crmUser'),
            'isAdmin' => $isAdmin,
            'campusScope' => $currentCrmCampusId,
            'analytics' => $analytics,
            'filters' => $filters,
            'events' => $events,
            'campuses' => $this->crmCampusOptions($currentCrmCampusId),
            'agents' => $this->crmAgentOptions($currentCrmCampusId),
            'schools' => $this->schoolOptions($leads),
            'categories' => array_values($categories),
            'drilldown' => $focus !== '' ? $service->drilldown($leads, $focus) : null,
        ]);
    }

    public function storeUser()
    {
        $this->requireCrmAdmin();

        $password = (string) $this->request->getPost('password');
        if (strlen($password) < 6) {
            return redirect()->to(site_url('crm/users'))->withInput()->with('error', 'Password minimal 6 karakter.');
        }

        $campusScope = $this->currentCrmCampusId();
        $campusId = $campusScope !== null
            ? $campusScope
            : (((int) $this->request->getPost('campus_id')) > 0 ? (int) $this->request->getPost('campus_id') : null);

        $model = new CrmUserModel();
        $ok = $model->insert([
            'username' => strtolower(trim((string) $this->request->getPost('username'))),
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'full_name' => trim((string) $this->request->getPost('full_name')),
            'role' => (string) $this->request->getPost('role') ?: 'Agent',
            'status' => (string) $this->request->getPost('status') ?: 'Active',
            'campus_id' => $campusId,
        ]);

        if (! $ok) {
            return redirect()->to(site_url('crm/users'))->withInput()->with('error', implode(' ', $model->errors()));
        }

        return redirect()->to(site_url('crm/users'))->with('success', 'User CRM berhasil dibuat.');
    }

    public function deleteUser(int $id)
    {
        $this->requireCrmAdmin();

        if ((int) session('crmUser.id') === $id) {
            return redirect()->to(site_url('crm/users'))->with('error', 'Akun CRM yang sedang dipakai tidak dapat dihapus.');
        }

        (new CrmUserModel())->delete($id);

        return redirect()->to(site_url('crm/users'))->with('success', 'User CRM berhasil dinonaktifkan.');
    }

    public function uploadLeads()
    {
        $this->requireCrmAdmin();

        $eventId = (int) $this->request->getPost('event_id');
        $event = $eventId > 0 ? (new EventModel())->find($eventId) : null;
        if (! $event) {
            return redirect()->to(site_url('crm/upload'))->withInput()->with('error', 'Pilih event sumber data CRM terlebih dahulu dari daftar.');
        }

        if (! $this->crmAdminCanUseCampus((int) ($event['campus_id'] ?? 0))) {
            return redirect()->to(site_url('crm/upload'))->withInput()->with('error', 'Anda hanya dapat upload data CRM untuk kampus sendiri.');
        }

        $file = $this->request->getFile('lead_file');
        if (! $file || ! $file->isValid()) {
            $errCode = $file && method_exists($file, 'getError') ? (int) $file->getError() : UPLOAD_ERR_NO_FILE;
            $errMsg = in_array($errCode, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'Ukuran file terlalu besar melebihi batas upload server. Perkecil file atau pecah menjadi beberapa batch.'
                : 'File data calon pendaftar belum dipilih atau gagal diunggah.';

            return redirect()->to(site_url('crm/upload'))->withInput()->with('error', $errMsg);
        }

        $extension = strtolower($file->getClientExtension() ?: pathinfo($file->getClientName(), PATHINFO_EXTENSION));
        if (! in_array($extension, ['csv', 'xlsx', 'xls'], true)) {
            return redirect()->to(site_url('crm/upload'))->withInput()->with('error', 'Format file harus Excel (.xlsx / .xls) atau CSV.');
        }

        $tmpPath = $file->getTempName();
        $headerBytes = @file_get_contents($tmpPath, false, null, 0, 8);
        if (is_string($headerBytes) && str_starts_with($headerBytes, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
            return redirect()->to(site_url('crm/upload'))->withInput()->with('error', 'Format Excel lama (.xls biner 97–2003) tidak didukung parser langsung. Silakan Save As file Anda ke format .xlsx atau .csv lalu upload ulang.');
        }

        if (is_string($headerBytes) && str_starts_with($headerBytes, "PK\x03\x04")) {
            $rows = $this->readXlsxRows($tmpPath);
        } elseif ($extension === 'xls') {
            $rows = $this->readXlsRows($tmpPath);
        } elseif ($extension === 'xlsx') {
            $rows = $this->readXlsxRows($tmpPath);
            if ($rows === []) {
                $rows = $this->readXlsRows($tmpPath);
            }
        } else {
            $rows = $this->readCsvRows($tmpPath);
        }

        if ($rows === []) {
            return redirect()->to(site_url('crm/upload'))->withInput()->with('error', 'File tidak berisi data yang bisa dibaca. Pastikan terdapat kolom Nama Siswa.');
        }

        $defaultPeriod = \App\Models\SystemSettingModel::getSetting('crm_default_pmb_period', 'September 2025 - September 2026');
        $pmbPeriod = mb_substr(trim((string) $this->request->getPost('pmb_period')) ?: $defaultPeriod, 0, 80);
        $uploadedBy = (int) session('crmUser.id');

        $batchModel = new CrmUploadBatchModel();
        $batchCode = 'BATCH_' . date('YmdHis') . '_' . random_int(100, 999);
        $batchId = $batchModel->insert([
            'batch_code' => $batchCode,
            'file_name' => mb_substr((string) $file->getClientName(), 0, 255),
            'event_id' => $eventId,
            'pmb_period' => $pmbPeriod,
            'total_rows' => count($rows),
            'uploaded_by' => $uploadedBy > 0 ? $uploadedBy : null,
            'uploaded_at' => date('Y-m-d H:i:s'),
        ], true);

        if (! $batchId) {
            $batchErr = implode(' ', $batchModel->errors()) ?: 'Gagal membuat batch upload CRM.';
            log_message('error', 'CRM uploadLeads batch insert failed: ' . $batchErr);

            return redirect()->to(site_url('crm/upload'))->withInput()->with('error', $batchErr);
        }

        $leadModel = new CrmLeadModel();
        $activeAgentIds = array_flip(array_map(
            static fn (array $row): int => (int) ($row['id'] ?? 0),
            (new CrmUserModel())->where('status', 'Active')->findAll()
        ));
        $allowedLabels = ['Closing', 'Minat/Tertarik', 'Ragu-ragu', 'Menolak', 'Tidak Merespon'];

        $normalizeNameSchoolKey = static function (string $name, string $school): string {
            $normName = mb_strtolower(preg_replace('/\s+/', ' ', trim($name)) ?? '');
            $normSchool = mb_strtolower(preg_replace('/\s+/', ' ', trim($school)) ?? '');

            return $normName . '|' . $normSchool;
        };
        $normalizeWaKey = function (string $wa): string {
            $digits = preg_replace('/\D+/', '', $this->normalizeWhatsappNumber($wa)) ?? '';

            return strlen($digits) >= 8 ? $digits : '';
        };
        $hasFollowUpResult = static function (array $row): bool {
            return ($row['stage'] ?? 'Tahap 1') !== 'Tahap 1'
                || trim((string) ($row['label'] ?? '')) !== ''
                || ! empty($row['responded_at'])
                || trim((string) ($row['rejection_reason'] ?? '')) !== '';
        };

        // Preserve active leads in the same event so re-uploading a refreshed list never resets follow-up progress.
        $activeByWa = [];
        $activeByNameSchool = [];
        $carryOverByWa = [];
        $carryOverByNameSchool = [];

        $eventHistoryRows = (new CrmLeadModel())
            ->select('id, student_name, school_origin, whatsapp, email, participant_status, student_class, prospect_status, stage, label, rejection_reason, responded_at, agent_id, notes, deleted_at')
            ->withDeleted()
            ->where('event_id', $eventId)
            ->orderBy('id', 'DESC')
            ->findAll();

        foreach ($eventHistoryRows as $existingRow) {
            $eWaKey = $normalizeWaKey((string) ($existingRow['whatsapp'] ?? ''));
            $eNsKey = $normalizeNameSchoolKey(
                (string) ($existingRow['student_name'] ?? ''),
                (string) ($existingRow['school_origin'] ?? '')
            );

            if (empty($existingRow['deleted_at'])) {
                if ($eWaKey !== '' && ! isset($activeByWa[$eWaKey])) {
                    $activeByWa[$eWaKey] = $existingRow;
                }
                if ($eNsKey !== '|' && ! isset($activeByNameSchool[$eNsKey])) {
                    $activeByNameSchool[$eNsKey] = $existingRow;
                }
            } elseif ($hasFollowUpResult($existingRow)) {
                if ($eWaKey !== '' && ! isset($carryOverByWa[$eWaKey])) {
                    $carryOverByWa[$eWaKey] = $existingRow;
                }
                if ($eNsKey !== '|' && ! isset($carryOverByNameSchool[$eNsKey])) {
                    $carryOverByNameSchool[$eNsKey] = $existingRow;
                }
            }
        }

        // Secondary carry-over source: previously followed-up leads in the same PMB period matched by WA.
        $periodFollowedRows = (new CrmLeadModel())
            ->select('id, whatsapp, stage, label, rejection_reason, responded_at, agent_id, notes')
            ->where('pmb_period', $pmbPeriod)
            ->where('whatsapp !=', '')
            ->groupStart()
                ->where('stage !=', 'Tahap 1')
                ->orWhere('label !=', '')
                ->orWhere('responded_at !=', null)
            ->groupEnd()
            ->orderBy('responded_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll();

        foreach ($periodFollowedRows as $periodRow) {
            if (! $hasFollowUpResult($periodRow)) {
                continue;
            }
            $pWaKey = $normalizeWaKey((string) ($periodRow['whatsapp'] ?? ''));
            if ($pWaKey !== '' && ! isset($carryOverByWa[$pWaKey])) {
                $carryOverByWa[$pWaKey] = $periodRow;
            }
        }

        $payload = [];
        $priorityCount = 0;
        $preservedExistingCount = 0;
        $carriedOverCount = 0;
        $seenInUploadWa = [];
        $seenInUploadNs = [];

        foreach ($rows as $row) {
            $studentName = trim((string) ($row['student_name'] ?? ''));
            if (mb_strlen($studentName) < 2) {
                continue;
            }
            $schoolOrigin = trim((string) ($row['school_origin'] ?? ''));
            $whatsapp = trim((string) ($row['whatsapp'] ?? ''));
            // crm_leads.prospect_status is NOT NULL DEFAULT 'nurture' in strict MySQL mode.
            $rawProspect = trim((string) ($row['prospect_status'] ?? ''));
            $prospectStatus = in_array($rawProspect, ['priority', 'nurture'], true) ? $rawProspect : 'nurture';

            $waKey = $normalizeWaKey($whatsapp);
            $nsKey = $normalizeNameSchoolKey($studentName, $schoolOrigin);

            if (($waKey !== '' && isset($seenInUploadWa[$waKey])) || ($nsKey !== '|' && $schoolOrigin !== '' && isset($seenInUploadNs[$nsKey]))) {
                continue;
            }
            if ($waKey !== '') {
                $seenInUploadWa[$waKey] = true;
            }
            if ($schoolOrigin !== '') {
                $seenInUploadNs[$nsKey] = true;
            }

            // Case A: student already exists in this event -> keep follow-up result untouched, backfill blank profile info only.
            $existingLead = ($waKey !== '' ? ($activeByWa[$waKey] ?? null) : null)
                ?? ($activeByNameSchool[$nsKey] ?? null);

            if ($existingLead !== null) {
                $backfill = [];
                if (trim((string) ($existingLead['school_origin'] ?? '')) === '' && $schoolOrigin !== '') {
                    $backfill['school_origin'] = mb_substr($schoolOrigin, 0, 180);
                }
                if (trim((string) ($existingLead['whatsapp'] ?? '')) === '' && $whatsapp !== '') {
                    $backfill['whatsapp'] = mb_substr($whatsapp, 0, 40);
                }
                if (trim((string) ($existingLead['email'] ?? '')) === '' && ($row['email'] ?? '') !== '') {
                    $backfill['email'] = mb_substr((string) $row['email'], 0, 160);
                }
                if (trim((string) ($existingLead['participant_status'] ?? '')) === '' && ($row['participant_status'] ?? '') !== '') {
                    $backfill['participant_status'] = mb_substr((string) $row['participant_status'], 0, 60);
                }
                if (trim((string) ($existingLead['student_class'] ?? '')) === '' && ($row['student_class'] ?? '') !== '') {
                    $backfill['student_class'] = mb_substr((string) $row['student_class'], 0, 30);
                }
                if (($existingLead['prospect_status'] ?? '') !== 'priority' && $prospectStatus === 'priority') {
                    $backfill['prospect_status'] = 'priority';
                }
                if ($backfill !== []) {
                    $leadModel->update((int) $existingLead['id'], $backfill);
                }
                $preservedExistingCount++;
                continue;
            }

            // Case B: student is being re-inserted (e.g. after batch delete/refresh) -> restore previous follow-up result.
            $carryOver = ($waKey !== '' ? ($carryOverByWa[$waKey] ?? null) : null)
                ?? ($carryOverByNameSchool[$nsKey] ?? null);

            $stageValue = 'Tahap 1';
            $labelValue = null;
            $rejectionReasonValue = null;
            $respondedAtValue = null;
            $agentIdValue = null;
            $notesValue = ($row['notes'] ?? '') !== '' ? mb_substr((string) $row['notes'], 0, 1950) : null;

            if ($carryOver !== null) {
                $stageValue = in_array($carryOver['stage'] ?? '', ['Tahap 1', 'Tahap 2', 'Tahap 3'], true)
                    ? (string) $carryOver['stage']
                    : 'Tahap 1';
                $rawLabel = trim((string) ($carryOver['label'] ?? ''));
                $labelValue = in_array($rawLabel, $allowedLabels, true) ? $rawLabel : null;
                $rejectionReasonValue = trim((string) ($carryOver['rejection_reason'] ?? '')) !== ''
                    ? (string) $carryOver['rejection_reason']
                    : null;
                $respondedAtValue = ! empty($carryOver['responded_at']) ? (string) $carryOver['responded_at'] : null;
                $prevAgentId = (int) ($carryOver['agent_id'] ?? 0);
                if ($prevAgentId > 0 && isset($activeAgentIds[$prevAgentId])) {
                    $agentIdValue = $prevAgentId;
                }
                $prevNotes = trim((string) ($carryOver['notes'] ?? ''));
                if ($prevNotes !== '') {
                    $notesValue = mb_substr($prevNotes, 0, 1950);
                }
                $carriedOverCount++;
            }

            if ($prospectStatus === 'priority') {
                $priorityCount++;
            }

            $payload[] = [
                'batch_id' => $batchId,
                'event_id' => $eventId,
                'pmb_period' => $pmbPeriod,
                'student_name' => mb_substr($studentName, 0, 160),
                'school_origin' => $schoolOrigin !== '' ? mb_substr($schoolOrigin, 0, 180) : null,
                'whatsapp' => $whatsapp !== '' ? mb_substr($whatsapp, 0, 40) : null,
                'email' => ($row['email'] ?? '') !== '' ? mb_substr((string) $row['email'], 0, 160) : null,
                'participant_status' => ($row['participant_status'] ?? '') !== '' ? mb_substr((string) $row['participant_status'], 0, 60) : null,
                'student_class' => ($row['student_class'] ?? '') !== '' ? mb_substr((string) $row['student_class'], 0, 30) : null,
                'prospect_status' => $prospectStatus,
                'stage' => $stageValue,
                'label' => $labelValue,
                'rejection_reason' => $rejectionReasonValue,
                'responded_at' => $respondedAtValue,
                'agent_id' => $agentIdValue,
                'notes' => $notesValue,
            ];
        }

        if ($payload === [] && $preservedExistingCount > 0) {
            $batchModel->delete($batchId);

            return redirect()
                ->to(site_url('crm?pmb_period=' . urlencode($pmbPeriod) . '&event_id=' . $eventId))
                ->with('success', 'Semua (' . $preservedExistingCount . ') data siswa pada file ini sudah terdaftar di Event ' . $event['code'] . '. Hasil follow-up sebelumnya tetap dipertahankan (tidak di-reset baru).');
        }

        if ($payload === []) {
            $batchModel->delete($batchId);

            return redirect()->to(site_url('crm/upload'))->withInput()->with('error', 'Tidak ada baris valid yang bisa disimpan. Pastikan kolom Nama Siswa terisi.');
        }

        $insertedTotal = 0;
        $skippedInvalidCount = 0;
        $firstValidationError = '';

        try {
            foreach (array_chunk($payload, 500) as $chunk) {
                $inserted = $leadModel->insertBatch($chunk);
                if ($inserted > 0) {
                    $insertedTotal += $inserted;
                    continue;
                }

                foreach ($chunk as $singleRow) {
                    if ($leadModel->insert($singleRow, false)) {
                        $insertedTotal++;
                    } else {
                        $skippedInvalidCount++;
                        if ($firstValidationError === '') {
                            $firstValidationError = implode(' ', $leadModel->errors());
                        }
                    }
                }
            }
        } catch (\Throwable $error) {
            log_message('error', 'CRM uploadLeads insert failed: ' . $error->getMessage());
            if ($insertedTotal === 0) {
                $batchModel->delete($batchId);

                return redirect()->to(site_url('crm/upload'))->withInput()->with('error', 'Gagal menyimpan data Excel ke database CRM: ' . $error->getMessage());
            }
        }

        if ($insertedTotal === 0) {
            if ($preservedExistingCount > 0) {
                $batchModel->delete($batchId);

                return redirect()
                    ->to(site_url('crm?pmb_period=' . urlencode($pmbPeriod) . '&event_id=' . $eventId))
                    ->with('success', $preservedExistingCount . ' data lama dipertahankan hasil follow-up sebelumnya.');
            }

            $batchModel->delete($batchId);
            $detail = $firstValidationError !== '' ? ' (' . $firstValidationError . ')' : '';

            return redirect()->to(site_url('crm/upload'))->withInput()->with('error', 'Tidak ada data yang berhasil disimpan ke database CRM' . $detail . '. Periksa format kolom Nama Siswa & data file.');
        }

        $batchModel->update($batchId, ['total_rows' => $insertedTotal]);

        $priorityInfo = $priorityCount > 0 ? ' (' . $priorityCount . ' Prospek Prioritas Chat)' : '';
        $extraParts = [];
        if ($preservedExistingCount > 0) {
            $extraParts[] = $preservedExistingCount . ' data lama dipertahankan hasil follow-up sebelumnya (tidak di-reset)';
        }
        if ($carriedOverCount > 0) {
            $extraParts[] = $carriedOverCount . ' data melanjutkan status follow-up sebelumnya';
        }
        if ($skippedInvalidCount > 0) {
            $extraParts[] = $skippedInvalidCount . ' baris dilewati karena data tidak valid';
        }
        $extraInfo = $extraParts !== [] ? ' ' . implode('; ', $extraParts) . '.' : '';

        return redirect()
            ->to(site_url('crm?pmb_period=' . urlencode($pmbPeriod) . '&event_id=' . $eventId))
            ->with('success', $insertedTotal . ' data calon pendaftar baru berhasil diupload' . $priorityInfo . ' ke klaster PMB ' . $pmbPeriod . ' (Event ' . $event['code'] . ').' . $extraInfo);
    }

    public function assignLeads()
    {
        $this->requireCrmAdmin();

        $ids = $this->selectedLeadIds();
        $agentId = (int) $this->request->getPost('agent_id');
        $agent = (new CrmUserModel())->where('status', 'Active')->whereIn('role', ['Agent', 'Admin'])->find($agentId);

        if ($ids === [] || ! $agent) {
            return redirect()->to(site_url('crm'))->with('error', 'Pilih data dan agent yang valid.');
        }

        $leads = $this->crmLeadsWithCampus($ids);
        if (count($leads) !== count($ids)) {
            return redirect()->to(site_url('crm'))->with('error', 'Sebagian data CRM tidak ditemukan.');
        }

        foreach ($leads as $lead) {
            $campusId = $this->leadCampusId($lead);
            if (! $this->canManageLead($lead)) {
                return redirect()->to(site_url('crm'))->with('error', 'Anda tidak memiliki akses ke sebagian data CRM yang dipilih.');
            }

            if (! $this->agentCanHandleCampus($agent, $campusId)) {
                return redirect()->to(site_url('crm'))->with('error', 'Agent hanya dapat diberi tugas dari kampus yang sama.');
            }
        }

        (new CrmLeadModel())->whereIn('id', array_column($leads, 'id'))->set(['agent_id' => $agentId])->update();
        foreach ($leads as $lead) {
            if ((int) ($lead['agent_id'] ?? 0) !== $agentId) {
                $this->logCrmLeadChange($lead, ['agent_id' => $agentId], 'assign', 'Assign ke ' . $agent['full_name']);
            }
        }

        return redirect()->to(site_url('crm'))->with('success', count($ids) . ' data berhasil diassign ke ' . $agent['full_name'] . '.');
    }

    public function autoAssignLeads()
    {
        $this->requireCrmAdmin();

        $rawReturnUrl = trim((string) $this->request->getPost('return_url'));
        $crmBaseUrl = site_url('crm');
        $redirectUrl = ($rawReturnUrl !== '' && str_starts_with($rawReturnUrl, $crmBaseUrl))
            ? $rawReturnUrl
            : $crmBaseUrl;

        $campusScope = $this->currentCrmCampusId();
        $postedCampusId = (int) $this->request->getPost('campus_id');
        $effectiveCampusId = $campusScope ?? ($postedCampusId > 0 ? $postedCampusId : null);
        $pmbPeriod = trim((string) $this->request->getPost('pmb_period'));
        $eventId = (int) $this->request->getPost('event_id');

        $agents = $this->crmAgentOptions($effectiveCampusId, true);
        if ($agents === []) {
            return redirect()->to($redirectUrl)->with('error', 'Belum ada user Agent aktif pada cakupan kampus ini.');
        }

        $unassignedQuery = \Illuminate\Support\Facades\DB::table('crm_leads')
            ->select('crm_leads.id', 'crm_leads.stage', 'crm_leads.label', 'crm_leads.rejection_reason', 'crm_leads.agent_id', 'events.campus_id AS event_campus_id')
            ->leftJoin('events', 'events.id', '=', 'crm_leads.event_id')
            ->whereNull('crm_leads.deleted_at')
            ->whereNull('crm_leads.agent_id')
            ->orderBy('crm_leads.id', 'ASC');

        if ($effectiveCampusId !== null) {
            $unassignedQuery->where('events.campus_id', $effectiveCampusId);
        }
        if ($eventId > 0) {
            $unassignedQuery->where('crm_leads.event_id', $eventId);
        }
        $this->applyPmbPeriodCondition($unassignedQuery, $pmbPeriod);

        $leads = $unassignedQuery->get()->map(static fn ($row): array => (array) $row)->all();
        if ($leads === []) {
            return redirect()->to($redirectUrl)->with('error', 'Tidak ada data unassigned untuk dibagikan pada filter saat ini.');
        }

        // Balance against each active agent's existing workload in the same PMB scope so every agent ends up equal.
        $agentById = [];
        $agentsByCampus = [];
        $agentLoads = [];
        $batchAssigned = [];
        foreach ($agents as $agent) {
            $agentId = (int) ($agent['id'] ?? 0);
            if ($agentId <= 0) {
                continue;
            }
            $agentById[$agentId] = $agent;
            $agentsByCampus[(int) ($agent['campus_id'] ?? 0)][] = $agent;
            $agentLoads[$agentId] = 0;
            $batchAssigned[$agentId] = 0;
        }

        if ($agentById !== []) {
            $loadQuery = \Illuminate\Support\Facades\DB::table('crm_leads')
                ->selectRaw('crm_leads.agent_id, COUNT(*) AS current_load')
                ->whereNull('crm_leads.deleted_at')
                ->whereIn('crm_leads.agent_id', array_keys($agentById))
                ->groupBy('crm_leads.agent_id');
            $this->applyPmbPeriodCondition($loadQuery, $pmbPeriod);

            foreach ($loadQuery->get() as $loadRow) {
                $aId = (int) ($loadRow->agent_id ?? 0);
                if (isset($agentLoads[$aId])) {
                    $agentLoads[$aId] = (int) ($loadRow->current_load ?? 0);
                }
            }
        }

        $leadIdsByAgent = [];
        $logRows = [];
        $assignedAt = date('Y-m-d H:i:s');
        $actorUserId = (int) session('crmUser.id') ?: null;
        $assigned = 0;
        $skippedNoAgent = 0;

        foreach ($leads as $lead) {
            $campusKey = (int) ($lead['event_campus_id'] ?? 0);
            $campusAgents = $agentsByCampus[$campusKey] ?? [];
            if ($campusAgents === []) {
                $skippedNoAgent++;
                continue;
            }

            $chosenAgent = null;
            foreach ($campusAgents as $candidate) {
                $candidateId = (int) ($candidate['id'] ?? 0);
                if ($chosenAgent === null) {
                    $chosenAgent = $candidate;
                    continue;
                }
                $chosenId = (int) ($chosenAgent['id'] ?? 0);
                $cmpLoad = $agentLoads[$candidateId] <=> $agentLoads[$chosenId];
                if ($cmpLoad < 0) {
                    $chosenAgent = $candidate;
                } elseif ($cmpLoad === 0) {
                    $cmpBatch = $batchAssigned[$candidateId] <=> $batchAssigned[$chosenId];
                    if ($cmpBatch < 0 || ($cmpBatch === 0 && $candidateId < $chosenId)) {
                        $chosenAgent = $candidate;
                    }
                }
            }

            if ($chosenAgent === null) {
                $skippedNoAgent++;
                continue;
            }

            $chosenId = (int) $chosenAgent['id'];
            $leadId = (int) $lead['id'];
            $agentLoads[$chosenId]++;
            $batchAssigned[$chosenId]++;
            $leadIdsByAgent[$chosenId][] = $leadId;
            $assigned++;

            $logRows[] = [
                'lead_id' => $leadId,
                'user_id' => $actorUserId,
                'action' => 'auto_assign',
                'old_stage' => $lead['stage'] ?? null,
                'new_stage' => $lead['stage'] ?? null,
                'old_label' => $lead['label'] ?? null,
                'new_label' => $lead['label'] ?? null,
                'old_agent_id' => null,
                'new_agent_id' => $chosenId,
                'old_rejection_reason' => $lead['rejection_reason'] ?? null,
                'new_rejection_reason' => $lead['rejection_reason'] ?? null,
                'summary' => 'Auto assign rata ke ' . $chosenAgent['full_name'],
                'follow_up_image' => null,
                'created_at' => $assignedAt,
            ];
        }

        if ($assigned === 0) {
            return redirect()->to($redirectUrl)->with('error', 'Tidak ada agent aktif yang sesuai dengan kampus data CRM.');
        }

        foreach ($leadIdsByAgent as $targetAgentId => $targetLeadIds) {
            foreach (array_chunk($targetLeadIds, 500) as $idChunk) {
                \Illuminate\Support\Facades\DB::table('crm_leads')
                    ->whereIn('id', $idChunk)
                    ->update([
                        'agent_id' => $targetAgentId,
                        'updated_at' => $assignedAt,
                    ]);
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('crm_lead_logs')) {
            foreach (array_chunk($logRows, 500) as $logChunk) {
                \Illuminate\Support\Facades\DB::table('crm_lead_logs')->insert($logChunk);
            }
        }

        $distributionItems = [];
        foreach ($batchAssigned as $aId => $sharedNow) {
            if ($sharedNow <= 0) {
                continue;
            }
            $agentInfo = $agentById[$aId] ?? [];
            $distributionItems[] = [
                'agent_id' => $aId,
                'agent_name' => (string) ($agentInfo['full_name'] ?? 'Agent'),
                'campus_name' => (string) ($agentInfo['campus_name'] ?? 'Tanpa Kampus'),
                'shared_now' => $sharedNow,
                'total_after' => (int) ($agentLoads[$aId] ?? $sharedNow),
            ];
        }
        usort($distributionItems, static function (array $left, array $right): int {
            return strcmp((string) $left['campus_name'], (string) $right['campus_name'])
                ?: ((int) $right['shared_now'] <=> (int) $left['shared_now'])
                ?: strcmp((string) $left['agent_name'], (string) $right['agent_name']);
        });

        $summaryPayload = [
            'total_assigned' => $assigned,
            'agent_count' => count($distributionItems),
            'skipped_no_agent' => $skippedNoAgent,
            'pmb_period' => $pmbPeriod !== '' ? $pmbPeriod : 'all',
            'assigned_at' => $assignedAt,
            'items' => $distributionItems,
        ];

        $message = $assigned . ' data unassigned berhasil dibagi rata ke ' . count($distributionItems) . ' agent aktif.';
        if ($skippedNoAgent > 0) {
            $message .= ' (' . $skippedNoAgent . ' data belum ada agent di kampusnya.)';
        }

        return redirect()
            ->to($redirectUrl)
            ->with('success', $message)
            ->with('auto_assign_summary', $summaryPayload);
    }

    public function rebalanceLeads()
    {
        $rawReturnUrl = trim((string) $this->request->getPost('return_url'));
        $crmBaseUrl = site_url('crm');
        $redirectUrl = ($rawReturnUrl !== '' && str_starts_with($rawReturnUrl, $crmBaseUrl))
            ? $rawReturnUrl
            : $crmBaseUrl;

        if (! $this->canRebalanceLeads()) {
            return redirect()->to($redirectUrl)->with('error', 'Fitur Bagi Rata Ulang (Rebalance) khusus untuk Superadmin dan Kepala Kampus.');
        }

        $campusScope = $this->currentCrmCampusId();
        $postedCampusId = (int) $this->request->getPost('campus_id');
        $effectiveCampusId = $campusScope ?? ($postedCampusId > 0 ? $postedCampusId : null);
        $pmbPeriod = trim((string) $this->request->getPost('pmb_period'));
        $eventId = (int) $this->request->getPost('event_id');

        $agents = $this->crmAgentOptions($effectiveCampusId, true);
        $agentsByCampus = [];
        $agentById = [];
        foreach ($agents as $agent) {
            $agentId = (int) ($agent['id'] ?? 0);
            if ($agentId <= 0) {
                continue;
            }
            $agentById[$agentId] = $agent;
            $agentsByCampus[(int) ($agent['campus_id'] ?? 0)][] = $agent;
        }

        $hasEligibleCampus = false;
        foreach ($agentsByCampus as $campusAgentsList) {
            if (count($campusAgentsList) >= 2) {
                $hasEligibleCampus = true;
                break;
            }
        }
        if (! $hasEligibleCampus) {
            return redirect()->to($redirectUrl)->with('error', 'Minimal diperlukan 2 user Agent aktif pada kampus yang sama untuk melakukan Bagi Rata Ulang.');
        }

        $leadsQuery = \Illuminate\Support\Facades\DB::table('crm_leads')
            ->select(
                'crm_leads.id',
                'crm_leads.agent_id',
                'crm_leads.stage',
                'crm_leads.label',
                'crm_leads.rejection_reason',
                'crm_leads.responded_at',
                'events.campus_id AS event_campus_id'
            )
            ->leftJoin('events', 'events.id', '=', 'crm_leads.event_id')
            ->whereNull('crm_leads.deleted_at')
            ->orderBy('crm_leads.id', 'ASC');

        if ($effectiveCampusId !== null) {
            $leadsQuery->where('events.campus_id', $effectiveCampusId);
        }
        if ($eventId > 0) {
            $leadsQuery->where('crm_leads.event_id', $eventId);
        }
        $this->applyPmbPeriodCondition($leadsQuery, $pmbPeriod);

        $leads = $leadsQuery->get()->map(static fn ($row): array => (array) $row)->all();
        if ($leads === []) {
            return redirect()->to($redirectUrl)->with('error', 'Tidak ada data CRM pada cakupan ini untuk dibagi rata ulang.');
        }

        $leadsWithChat = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('crm_chat_messages')) {
            $allLeadIds = array_map(static fn (array $row): int => (int) $row['id'], $leads);
            foreach (array_chunk($allLeadIds, 1000) as $idChunk) {
                $chatIds = \Illuminate\Support\Facades\DB::table('crm_chat_messages')
                    ->whereIn('lead_id', $idChunk)
                    ->distinct()
                    ->pluck('lead_id');
                foreach ($chatIds as $chatLeadId) {
                    $leadsWithChat[(int) $chatLeadId] = true;
                }
            }
        }

        $beforeLoad = [];
        $totalLoad = [];
        $movedIn = [];
        $movedOut = [];
        $movableByAgent = [];
        $unassignedByCampus = [];
        $touchedAgentIds = [];
        $lockedProtectedCount = 0;

        foreach ($agentById as $aId => $_agentRow) {
            $beforeLoad[$aId] = 0;
            $totalLoad[$aId] = 0;
            $movedIn[$aId] = 0;
            $movedOut[$aId] = 0;
            $movableByAgent[$aId] = [];
        }

        foreach ($leads as $lead) {
            $leadId = (int) $lead['id'];
            $campusKey = (int) ($lead['event_campus_id'] ?? 0);
            $agentId = (int) ($lead['agent_id'] ?? 0);

            if ($agentId <= 0) {
                if (count($agentsByCampus[$campusKey] ?? []) >= 2) {
                    $unassignedByCampus[$campusKey][] = $lead;
                }
                continue;
            }

            if (! isset($agentById[$agentId])) {
                continue;
            }

            $beforeLoad[$agentId]++;
            $totalLoad[$agentId]++;

            // Protect followed-up leads: stage !== Tahap 1, labeled, responded, reason filled, or chat history exists.
            $isFollowedUp = ($lead['stage'] ?? 'Tahap 1') !== 'Tahap 1'
                || trim((string) ($lead['label'] ?? '')) !== ''
                || ! empty($lead['responded_at'])
                || trim((string) ($lead['rejection_reason'] ?? '')) !== ''
                || isset($leadsWithChat[$leadId]);

            if ($isFollowedUp) {
                $lockedProtectedCount++;
                continue;
            }

            $movableByAgent[$agentId][] = $lead;
        }

        $leadIdsByNewAgent = [];
        $logRows = [];
        $rebalancedAt = date('Y-m-d H:i:s');
        $actorUserId = (int) session('crmUser.id') ?: null;
        $totalMoved = 0;

        foreach ($agentsByCampus as $campusKey => $campusAgents) {
            if (count($campusAgents) < 2) {
                continue;
            }

            // 1. Distribute any unassigned fresh leads in this campus to the lowest-load agent first.
            foreach ($unassignedByCampus[$campusKey] ?? [] as $unassignedLead) {
                $receiverId = null;
                foreach ($campusAgents as $candidate) {
                    $candId = (int) $candidate['id'];
                    if ($receiverId === null || ($totalLoad[$candId] <=> $totalLoad[$receiverId]) < 0 || ($totalLoad[$candId] === $totalLoad[$receiverId] && $candId < $receiverId)) {
                        $receiverId = $candId;
                    }
                }
                if ($receiverId === null) {
                    continue;
                }

                $receiverName = (string) ($agentById[$receiverId]['full_name'] ?? 'Agent');
                $totalLoad[$receiverId]++;
                $movedIn[$receiverId]++;
                $touchedAgentIds[$receiverId] = true;
                $leadIdsByNewAgent[$receiverId][] = (int) $unassignedLead['id'];
                $totalMoved++;

                $logRows[] = [
                    'lead_id' => (int) $unassignedLead['id'],
                    'user_id' => $actorUserId,
                    'action' => 'rebalance',
                    'old_stage' => $unassignedLead['stage'] ?? null,
                    'new_stage' => $unassignedLead['stage'] ?? null,
                    'old_label' => $unassignedLead['label'] ?? null,
                    'new_label' => $unassignedLead['label'] ?? null,
                    'old_agent_id' => null,
                    'new_agent_id' => $receiverId,
                    'old_rejection_reason' => $unassignedLead['rejection_reason'] ?? null,
                    'new_rejection_reason' => $unassignedLead['rejection_reason'] ?? null,
                    'summary' => 'Bagi rata ulang (Rebalance): Unassigned -> ' . $receiverName,
                    'follow_up_image' => null,
                    'created_at' => $rebalancedAt,
                ];
            }

            // 2. Iteratively move 1 fresh lead from highest-loaded donor (with movable leads) to lowest-loaded receiver.
            while (true) {
                $donorId = null;
                foreach ($campusAgents as $candidate) {
                    $candId = (int) $candidate['id'];
                    if (empty($movableByAgent[$candId])) {
                        continue;
                    }
                    if ($donorId === null) {
                        $donorId = $candId;
                        continue;
                    }
                    $cmpLoad = $totalLoad[$candId] <=> $totalLoad[$donorId];
                    if ($cmpLoad > 0) {
                        $donorId = $candId;
                    } elseif ($cmpLoad === 0) {
                        $cmpMov = count($movableByAgent[$candId]) <=> count($movableByAgent[$donorId]);
                        if ($cmpMov > 0 || ($cmpMov === 0 && $candId > $donorId)) {
                            $donorId = $candId;
                        }
                    }
                }

                $receiverId = null;
                foreach ($campusAgents as $candidate) {
                    $candId = (int) $candidate['id'];
                    if ($receiverId === null || ($totalLoad[$candId] <=> $totalLoad[$receiverId]) < 0 || ($totalLoad[$candId] === $totalLoad[$receiverId] && $candId < $receiverId)) {
                        $receiverId = $candId;
                    }
                }

                if ($donorId === null || $receiverId === null || $donorId === $receiverId) {
                    break;
                }
                if (($totalLoad[$donorId] - $totalLoad[$receiverId]) <= 1) {
                    break;
                }

                $leadToMove = array_pop($movableByAgent[$donorId]);
                $leadId = (int) $leadToMove['id'];
                $donorName = (string) ($agentById[$donorId]['full_name'] ?? 'Agent');
                $receiverName = (string) ($agentById[$receiverId]['full_name'] ?? 'Agent');

                $totalLoad[$donorId]--;
                $totalLoad[$receiverId]++;
                $movedOut[$donorId]++;
                $movedIn[$receiverId]++;
                $touchedAgentIds[$donorId] = true;
                $touchedAgentIds[$receiverId] = true;
                $leadIdsByNewAgent[$receiverId][] = $leadId;
                $totalMoved++;

                $logRows[] = [
                    'lead_id' => $leadId,
                    'user_id' => $actorUserId,
                    'action' => 'rebalance',
                    'old_stage' => $leadToMove['stage'] ?? null,
                    'new_stage' => $leadToMove['stage'] ?? null,
                    'old_label' => $leadToMove['label'] ?? null,
                    'new_label' => $leadToMove['label'] ?? null,
                    'old_agent_id' => $donorId,
                    'new_agent_id' => $receiverId,
                    'old_rejection_reason' => $leadToMove['rejection_reason'] ?? null,
                    'new_rejection_reason' => $leadToMove['rejection_reason'] ?? null,
                    'summary' => 'Bagi rata ulang (Rebalance): ' . $donorName . ' -> ' . $receiverName,
                    'follow_up_image' => null,
                    'created_at' => $rebalancedAt,
                ];
            }
        }

        if ($totalMoved === 0) {
            $infoMsg = 'Distribusi data antar agent pada cakupan ini sudah rata'
                . ($lockedProtectedCount > 0 ? ' (atau data pada agent kelebihan beban sudah di-follow-up sehingga dilindungi).' : '.');

            return redirect()->to($redirectUrl)->with('success', $infoMsg);
        }

        foreach ($leadIdsByNewAgent as $targetAgentId => $targetLeadIds) {
            foreach (array_chunk($targetLeadIds, 500) as $idChunk) {
                \Illuminate\Support\Facades\DB::table('crm_leads')
                    ->whereIn('id', $idChunk)
                    ->update([
                        'agent_id' => $targetAgentId,
                        'updated_at' => $rebalancedAt,
                    ]);
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('crm_lead_logs')) {
            foreach (array_chunk($logRows, 500) as $logChunk) {
                \Illuminate\Support\Facades\DB::table('crm_lead_logs')->insert($logChunk);
            }
        }

        $items = [];
        foreach ($agentById as $aId => $agentInfo) {
            $items[] = [
                'agent_id' => $aId,
                'agent_name' => (string) ($agentInfo['full_name'] ?? 'Agent'),
                'campus_name' => (string) ($agentInfo['campus_name'] ?? 'Tanpa Kampus'),
                'before' => (int) ($beforeLoad[$aId] ?? 0),
                'after' => (int) ($totalLoad[$aId] ?? 0),
                'moved_in' => (int) ($movedIn[$aId] ?? 0),
                'moved_out' => (int) ($movedOut[$aId] ?? 0),
            ];
        }
        usort($items, static function (array $left, array $right): int {
            return strcmp((string) $left['campus_name'], (string) $right['campus_name'])
                ?: ((int) $right['after'] <=> (int) $left['after'])
                ?: strcmp((string) $left['agent_name'], (string) $right['agent_name']);
        });

        $rebalanceSummary = [
            'total_moved' => $totalMoved,
            'locked_protected' => $lockedProtectedCount,
            'agent_count' => count($items),
            'pmb_period' => $pmbPeriod !== '' ? $pmbPeriod : 'all',
            'rebalanced_at' => $rebalancedAt,
            'items' => $items,
        ];

        $message = $totalMoved . ' data fresh berhasil dibagi rata ulang ke ' . count($touchedAgentIds) . ' agent (data yang sudah di-follow-up tetap aman dipertahankan).';

        return redirect()
            ->to($redirectUrl)
            ->with('success', $message)
            ->with('rebalance_summary', $rebalanceSummary);
    }

    public function updateLead(int $id)
    {
        $isAjax = request()->ajax()
            || request()->expectsJson()
            || strtolower((string) request()->header('X-Requested-With')) === 'xmlhttprequest';

        $rawReturnUrl = trim((string) $this->request->getPost('return_url'));
        $crmBaseUrl = site_url('crm');
        $redirectUrl = ($rawReturnUrl !== '' && str_starts_with($rawReturnUrl, $crmBaseUrl))
            ? $rawReturnUrl
            : $crmBaseUrl;
        if (! str_contains($redirectUrl, '#')) {
            $redirectUrl .= '#crm-lead-row-' . $id;
        }

        $leadModel = new CrmLeadModel();
        $lead = $leadModel
            ->select('crm_leads.*, events.campus_id AS event_campus_id')
            ->join('events', 'events.id = crm_leads.event_id', 'left')
            ->find($id);

        if (! $lead) {
            if ($isAjax) {
                return $this->jsonResponse(['ok' => false, 'message' => 'Data calon pendaftar tidak ditemukan.'], 404);
            }

            return redirect()->to($redirectUrl)->with('error', 'Data calon pendaftar tidak ditemukan.');
        }

        if (! $this->canManageLead($lead)) {
            if ($isAjax) {
                return $this->jsonResponse(['ok' => false, 'message' => 'Anda tidak memiliki akses ke data ini.'], 403);
            }

            return redirect()->to($redirectUrl)->with('error', 'Anda tidak memiliki akses ke data ini.');
        }

        $payload = [
            'stage' => (string) $this->request->getPost('stage') ?: $lead['stage'],
            'label' => (string) $this->request->getPost('label') ?: null,
            'notes' => trim((string) $this->request->getPost('notes')) ?: null,
            'rejection_reason' => trim((string) $this->request->getPost('rejection_reason')) ?: null,
        ];
        $pmbPeriodPost = trim((string) $this->request->getPost('pmb_period'));
        if ($pmbPeriodPost !== '') {
            $payload['pmb_period'] = $pmbPeriodPost;
        }
        if ($payload['label'] === 'Closing') {
            $payload['stage'] = 'Tahap 3';
        }

        $supportsLabelReason = in_array($payload['stage'], ['Tahap 2', 'Tahap 3'], true)
            && in_array($payload['label'], ['Minat/Tertarik', 'Ragu-ragu', 'Menolak'], true);
        if (! $supportsLabelReason) {
            $payload['rejection_reason'] = null;
        }

        if (
            $payload['stage'] !== ($lead['stage'] ?? '')
            || $payload['label'] !== ($lead['label'] ?? null)
            || $payload['rejection_reason'] !== ($lead['rejection_reason'] ?? null)
        ) {
            $payload['responded_at'] = date('Y-m-d H:i:s');
        }

        if ($this->isCrmAdmin()) {
            $agentId = (int) $this->request->getPost('agent_id');
            if ($agentId > 0) {
                $agent = (new CrmUserModel())->where('status', 'Active')->whereIn('role', ['Agent', 'Admin'])->find($agentId);
                if (! $agent || ! $this->agentCanHandleCampus($agent, $this->leadCampusId($lead))) {
                    if ($isAjax) {
                        return $this->jsonResponse(['ok' => false, 'message' => 'Agent hanya dapat diberi tugas dari kampus yang sama.'], 422);
                    }

                    return redirect()->to($redirectUrl)->with('error', 'Agent hanya dapat diberi tugas dari kampus yang sama.');
                }
            }
            $payload['agent_id'] = $agentId > 0 ? $agentId : null;
        }

        $followUpImage = null;
        $uploadedFile = $this->request->getFile('follow_up_image');
        if ($uploadedFile !== null) {
            try {
                $followUpImage = $this->storeFollowUpImage($uploadedFile, $id);
            } catch (\InvalidArgumentException $error) {
                if ($isAjax) {
                    return $this->jsonResponse(['ok' => false, 'message' => $error->getMessage()], 422);
                }

                return redirect()->to($redirectUrl)->with('error', $error->getMessage());
            }
        }

        $changedFields = $this->crmLeadChangedFields($lead, $payload);
        if (! $leadModel->update($id, $payload)) {
            $this->removeFollowUpImage($followUpImage);
            $errMsg = implode(' ', $leadModel->errors()) ?: 'Data calon pendaftar gagal diperbarui.';
            if ($isAjax) {
                return $this->jsonResponse(['ok' => false, 'message' => $errMsg], 422);
            }

            return redirect()->to($redirectUrl)->with('error', $errMsg);
        }
        if ($changedFields !== [] || $followUpImage !== null) {
            $summary = $this->crmLeadLogSummary($changedFields, $lead, $payload);
            if ($followUpImage !== null) {
                $summary = $changedFields === [] ? 'Bukti hasil follow-up diunggah.' : $summary . '; Bukti hasil follow-up diunggah';
            }
            $this->logCrmLeadChange($lead, $payload, 'update', $summary, $followUpImage);
        }

        if ($isAjax) {
            $logsGrouped = $this->crmLeadLogsByLeadIds([$id], 12);
            $logs = array_map(static function (array $log): array {
                $log['image_url'] = ! empty($log['follow_up_image']) ? site_url('crm/logs/' . $log['id'] . '/image') : null;
                $log['formatted_time'] = ! empty($log['created_at']) ? date('d M Y, H.i', strtotime((string) $log['created_at'])) : '-';

                return $log;
            }, $logsGrouped[$id] ?? []);

            return $this->jsonResponse([
                'ok' => true,
                'message' => 'Hasil follow-up berhasil disimpan.',
                'lead' => [
                    'id' => $id,
                    'stage' => $payload['stage'],
                    'label' => $payload['label'] ?? '',
                    'rejection_reason' => $payload['rejection_reason'] ?? '',
                    'notes' => $payload['notes'] ?? '',
                    'agent_id' => array_key_exists('agent_id', $payload) ? (int) ($payload['agent_id'] ?? 0) : (int) ($lead['agent_id'] ?? 0),
                ],
                'logs' => $logs,
            ]);
        }

        return redirect()->to($redirectUrl)->with('success', 'Data calon pendaftar berhasil diperbarui.');
    }

    public function followUpImage(int $id)
    {
        $log = (new CrmLeadLogModel())->find($id);
        if (! $log || empty($log['follow_up_image']) || empty($log['lead_id'])) {
            abort(404);
        }

        $lead = (new CrmLeadModel())
            ->select('crm_leads.*, events.campus_id AS event_campus_id')
            ->join('events', 'events.id = crm_leads.event_id', 'left')
            ->find((int) $log['lead_id']);
        if (! $lead || ! $this->canManageLead($lead)) {
            abort(403);
        }

        $path = $this->followUpImageAbsolutePath((string) $log['follow_up_image']);
        if ($path === null) {
            abort(404);
        }

        $mime = mime_content_type($path);
        if (! in_array($mime, ['image/jpeg', 'image/png'], true)) {
            abort(404);
        }

        return response()->file($path, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="' . basename($path) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function leadChatData(int $id)
    {
        $lead = (new CrmLeadModel())
            ->select('crm_leads.*, crm_users.full_name AS agent_name, events.code AS event_code, events.title AS event_title, events.campus_id AS event_campus_id, campuses.name AS campus_name')
            ->join('crm_users', 'crm_users.id = crm_leads.agent_id', 'left')
            ->join('events', 'events.id = crm_leads.event_id', 'left')
            ->join('campuses', 'campuses.id = events.campus_id', 'left')
            ->find($id);

        if (! $lead || ! $this->canManageLead($lead)) {
            return $this->jsonResponse(['ok' => false, 'message' => 'Data siswa CRM tidak ditemukan atau tidak memiliki akses.'], 404);
        }

        $messages = $this->crmChatMessagesForLead($id);
        if ((string) $this->request->getGet('poll') === '1') {
            return $this->jsonResponse([
                'ok' => true,
                'lead' => [
                    'id' => (int) $lead['id'],
                    'stage' => (string) ($lead['stage'] ?? 'Tahap 1'),
                    'label' => (string) ($lead['label'] ?? ''),
                ],
                'messages' => $messages,
            ]);
        }

        $logsGrouped = $this->crmLeadLogsByLeadIds([$id], 12);
        $logs = array_map(static function (array $log): array {
            $log['image_url'] = ! empty($log['follow_up_image']) ? site_url('crm/logs/' . $log['id'] . '/image') : null;
            $log['formatted_time'] = ! empty($log['created_at']) ? date('d M Y, H.i', strtotime((string) $log['created_at'])) : '-';
            return $log;
        }, $logsGrouped[$id] ?? []);

        $rawWa = preg_replace('/\D+/', '', (string) ($lead['whatsapp'] ?? '')) ?? '';
        $normalizedWa = $this->normalizeWhatsappNumber($rawWa);

        $aiService = new CrmAiAssistantService();
        $defaultIntent = match ($lead['label'] ?? '') {
            'Minat/Tertarik' => 'follow_up_minat',
            'Ragu-ragu' => 'atasi_ragu',
            'Tidak Merespon' => 'reengage',
            'Closing' => 'closing_daftar',
            default => 'sapaan_awal',
        };
        $quickScripts = $aiService->generateMessage($lead, $defaultIntent, '', [], false);

        return $this->jsonResponse([
            'ok' => true,
            'lead' => [
                'id' => (int) $lead['id'],
                'student_name' => (string) ($lead['student_name'] ?? ''),
                'email' => (string) ($lead['email'] ?? ''),
                'participant_status' => (string) ($lead['participant_status'] ?? ''),
                'student_class' => (string) ($lead['student_class'] ?? ''),
                'school_origin' => (string) ($lead['school_origin'] ?? '-'),
                'whatsapp' => (string) ($lead['whatsapp'] ?? ''),
                'whatsapp_normalized' => $normalizedWa,
                'stage' => (string) ($lead['stage'] ?? 'Tahap 1'),
                'label' => (string) ($lead['label'] ?? ''),
                'prospect_status' => (string) ($lead['prospect_status'] ?? 'priority'),
                'notes' => (string) ($lead['notes'] ?? ''),
                'rejection_reason' => (string) ($lead['rejection_reason'] ?? ''),
                'event_code' => (string) ($lead['event_code'] ?? ''),
                'event_title' => (string) ($lead['event_title'] ?? ''),
                'campus_name' => (string) ($lead['campus_name'] ?? ''),
                'agent_id' => (int) ($lead['agent_id'] ?? 0),
                'agent_name' => (string) ($lead['agent_name'] ?? (session('crmUser.name') ?? 'Agent CRM')),
            ],
            'messages' => $messages,
            'logs' => $logs,
            'ai_quick' => $quickScripts,
        ]);
    }

    public function storeChatMessage(int $id)
    {
        $leadModel = new CrmLeadModel();
        $lead = $leadModel
            ->select('crm_leads.*, events.campus_id AS event_campus_id, events.title AS event_title, campuses.name AS campus_name')
            ->join('events', 'events.id = crm_leads.event_id', 'left')
            ->join('campuses', 'campuses.id = events.campus_id', 'left')
            ->find($id);

        if (! $lead || ! $this->canManageLead($lead)) {
            return $this->jsonResponse(['ok' => false, 'message' => 'Data siswa tidak ditemukan atau akses ditolak.'], 404);
        }

        $senderType = trim((string) $this->request->getPost('sender_type')) === 'student' ? 'student' : 'agent';
        $messageText = trim((string) $this->request->getPost('message'));
        $sentViaWa = (int) ($this->request->getPost('sent_via_wa') ?? 1) === 1 ? 1 : 0;

        if ($messageText === '') {
            return $this->jsonResponse(['ok' => false, 'message' => 'Isi pesan chat tidak boleh kosong.'], 422);
        }

        $senderName = $senderType === 'student'
            ? (string) ($lead['student_name'] ?? 'Siswa')
            : (string) (session('crmUser.name') ?? 'Agent CRM');

        $now = date('Y-m-d H:i:s');
        $db = db_connect();
        $msgId = 0;
        if ($db->tableExists('crm_chat_messages')) {
            $msgId = (int) $db->table('crm_chat_messages')->insert([
                'lead_id' => $id,
                'user_id' => (int) session('crmUser.id') ?: null,
                'sender_type' => $senderType,
                'sender_name' => $senderName,
                'message' => $messageText,
                'attachment_image' => null,
                'sent_via_wa' => $sentViaWa,
                'created_at' => $now,
            ], true);
        }

        // If student replied and lead is still Tahap 1, automatically advance to Tahap 2 if requested
        $autoUpdated = false;
        if ($senderType === 'student' && ($lead['stage'] ?? 'Tahap 1') === 'Tahap 1') {
            $leadModel->update($id, [
                'stage' => 'Tahap 2',
                'responded_at' => $now,
            ]);
            $this->logCrmLeadChange($lead, ['stage' => 'Tahap 2'], 'chat_reply', 'Balasan WhatsApp siswa dicatat di CRM Workspace (Otomatis naik ke Tahap 2).');
            $lead['stage'] = 'Tahap 2';
            $autoUpdated = true;
        }

        return $this->jsonResponse([
            'ok' => true,
            'message_item' => [
                'id' => $msgId,
                'lead_id' => $id,
                'sender_type' => $senderType,
                'sender_name' => $senderName,
                'message' => $messageText,
                'sent_via_wa' => $sentViaWa,
                'created_at' => $now,
                'formatted_time' => date('H:i', strtotime($now)),
                'formatted_date' => date('d M Y, H:i', strtotime($now)),
            ],
            'lead_stage' => $lead['stage'] ?? 'Tahap 1',
            'auto_updated' => $autoUpdated,
        ]);
    }

    public function saveChatAsImage(int $id)
    {
        $leadModel = new CrmLeadModel();
        $lead = $leadModel
            ->select('crm_leads.*, events.campus_id AS event_campus_id')
            ->join('events', 'events.id = crm_leads.event_id', 'left')
            ->find($id);

        if (! $lead || ! $this->canManageLead($lead)) {
            return $this->jsonResponse(['ok' => false, 'message' => 'Data siswa tidak ditemukan atau akses ditolak.'], 404);
        }

        $base64Image = trim((string) $this->request->getPost('image_base64'));
        $uploadedFile = $this->request->getFile('follow_up_image');
        $followUpImage = null;

        try {
            if ($base64Image !== '') {
                $followUpImage = $this->storeBase64FollowUpImage($base64Image, $id);
            } elseif ($uploadedFile !== null && $uploadedFile->isValid()) {
                $followUpImage = $this->storeFollowUpImage($uploadedFile, $id);
            }
        } catch (\InvalidArgumentException $error) {
            return $this->jsonResponse(['ok' => false, 'message' => $error->getMessage()], 422);
        }

        $stage = trim((string) $this->request->getPost('stage')) ?: ($lead['stage'] ?? 'Tahap 1');
        $label = trim((string) $this->request->getPost('label')) ?: null;
        $notes = trim((string) $this->request->getPost('notes')) ?: ($lead['notes'] ?? null);
        $rejectionReason = trim((string) $this->request->getPost('rejection_reason')) ?: null;

        if ($label === 'Closing') {
            $stage = 'Tahap 3';
        }
        $supportsLabelReason = in_array($stage, ['Tahap 2', 'Tahap 3'], true)
            && in_array($label, ['Minat/Tertarik', 'Ragu-ragu', 'Menolak'], true);
        if (! $supportsLabelReason) {
            $rejectionReason = null;
        }

        $payload = [
            'stage' => $stage,
            'label' => $label,
            'notes' => $notes,
            'rejection_reason' => $rejectionReason,
            'responded_at' => date('Y-m-d H:i:s'),
        ];

        $changedFields = $this->crmLeadChangedFields($lead, $payload);
        $leadModel->update($id, $payload);

        $customSummary = trim((string) $this->request->getPost('summary'));
        $summaryParts = [];
        if ($changedFields !== []) {
            $summaryParts[] = $this->crmLeadLogSummary($changedFields, $lead, $payload);
        }
        if ($followUpImage !== null) {
            $summaryParts[] = $customSummary !== '' ? $customSummary : 'Bukti chat WhatsApp disimpan sebagai gambar di CRM Workspace';
        }
        $finalSummary = implode('; ', $summaryParts) ?: ($customSummary ?: 'Update dari WhatsApp CRM Workspace.');

        $this->logCrmLeadChange($lead, $payload, 'wa_workspace', $finalSummary, $followUpImage);

        $logsGrouped = $this->crmLeadLogsByLeadIds([$id], 12);
        $logs = array_map(static function (array $log): array {
            $log['image_url'] = ! empty($log['follow_up_image']) ? site_url('crm/logs/' . $log['id'] . '/image') : null;
            $log['formatted_time'] = ! empty($log['created_at']) ? date('d M Y, H.i', strtotime((string) $log['created_at'])) : '-';
            return $log;
        }, $logsGrouped[$id] ?? []);

        return $this->jsonResponse([
            'ok' => true,
            'message' => $followUpImage !== null
                ? 'Hasil chat berhasil disimpan sebagai gambar Bukti Follow-Up dan status CRM diperbarui!'
                : 'Status CRM siswa berhasil diperbarui!',
            'lead' => [
                'id' => $id,
                'stage' => $stage,
                'label' => $label ?? '',
                'rejection_reason' => $rejectionReason ?? '',
                'notes' => $notes ?? '',
            ],
            'logs' => $logs,
            'latest_image_url' => $logs[0]['image_url'] ?? null,
        ]);
    }

    public function aiAssist()
    {
        $mode = trim((string) $this->request->getPost('mode')) ?: 'generate_message';
        $leadId = (int) $this->request->getPost('lead_id');
        $intent = trim((string) $this->request->getPost('intent')) ?: 'sapaan_awal';
        $customPrompt = trim((string) $this->request->getPost('custom_prompt'));
        $latestReply = trim((string) $this->request->getPost('latest_reply'));

        $aiService = new CrmAiAssistantService();

        if ($mode === 'workspace_insight') {
            $statsJson = (string) $this->request->getPost('stats_json');
            $stats = json_decode($statsJson, true);
            if (! is_array($stats)) {
                $stats = [];
            }
            $result = $aiService->generateWorkspaceInsight($stats, $customPrompt);
            return $this->jsonResponse($result);
        }

        $lead = [];
        $chatHistory = [];
        if ($leadId > 0) {
            $found = (new CrmLeadModel())
                ->select('crm_leads.*, events.code AS event_code, events.title AS event_title, events.campus_id AS event_campus_id, campuses.name AS campus_name')
                ->join('events', 'events.id = crm_leads.event_id', 'left')
                ->join('campuses', 'campuses.id = events.campus_id', 'left')
                ->find($leadId);
            if ($found && $this->canManageLead($found)) {
                $lead = $found;
                $chatHistory = $this->crmChatMessagesForLead($leadId);
            }
        }

        if ($mode === 'analyze_reply') {
            $result = $aiService->analyzeConversation($lead, $chatHistory, $latestReply);
            return $this->jsonResponse($result);
        }

        $result = $aiService->generateMessage($lead, $intent, $customPrompt, $chatHistory);
        return $this->jsonResponse($result);
    }

    public function deleteLead(int $id)
    {
        $this->requireCrmAdmin();

        $lead = (new CrmLeadModel())
            ->select('crm_leads.*, events.campus_id AS event_campus_id')
            ->join('events', 'events.id = crm_leads.event_id', 'left')
            ->find($id);
        if ($lead && ! $this->canManageLead($lead)) {
            return redirect()->to(site_url('crm'))->with('error', 'Anda tidak memiliki akses ke data ini.');
        }

        if ($lead) {
            $this->logCrmLeadChange($lead, [], 'delete', 'Data CRM dihapus.');
        }
        (new CrmLeadModel())->delete($id);

        return redirect()->to(site_url('crm'))->with('success', 'Data calon pendaftar berhasil dihapus.');
    }

    public function deleteBatch(int $id)
    {
        $this->requireCrmAdmin();

        $leads = (new CrmLeadModel())
            ->select('crm_leads.*, events.campus_id AS event_campus_id')
            ->join('events', 'events.id = crm_leads.event_id', 'left')
            ->where('batch_id', $id)
            ->findAll();
        foreach ($leads as $lead) {
            if ($this->canManageLead($lead)) {
                $this->logCrmLeadChange($lead, [], 'batch_delete', 'Data CRM dihapus bersama batch upload.');
            }
        }
        (new CrmLeadModel())->where('batch_id', $id)->delete();
        (new CrmUploadBatchModel())->delete($id);

        return redirect()->to(site_url('crm/upload-history'))->with('success', 'Batch upload dan datanya berhasil dihapus.');
    }

    public function downloadDummyExcel()
    {
        $rows = [
            ['DATA CALON MAHASISWA BARU - UPLOAD KEPALA KAMPUS'],
            [''],
            ['No', 'Nama Siswa', 'Asal Sekolah', 'No Telepon / WhatsApp', 'Kelas', 'Minat Prodi Kuliah', 'Berminat Kuliah Tahun Ini ?', 'Rencana Melanjutkan Kuliah'],
            ['1', 'Ahmad Fauzan', 'SMAN 1 Jakarta', '081234567801', 'Kelas 3', 'Sistem Informasi', 'Ya', 'Tahun ini'],
            ['2', 'Nabila Putri', 'SMKN 2 Bekasi', '081345678902', 'XII', 'Teknik Informatika', 'Ya', 'Langsung kuliah setelah lulus'],
            ['3', 'Rizky Pratama', 'SMA Muhammadiyah 1 Depok', '628567890123', '12 IPA', 'Ilmu Komunikasi', 'Tidak', 'Tahun ini'],
            ['4', 'Siti Rahmawati', 'SMAN 4 Tangerang', '082198765430', 'Kelas XI', 'Manajemen', 'Ya', 'Tahun ini'],
            ['5', 'Dimas Saputra', 'SMK Telkom Jakarta', '081911223344', 'XI TKJ', 'Teknologi Informasi', 'Tidak', 'Tahun depan'],
            ['6', 'Aulia Azzahra', 'SMAN 10 Bogor', '085722334455', '3 IPS', 'Akuntansi', 'Tidak', 'Kerja dulu'],
            ['7', 'Bagas Kurniawan', 'SMKN 5 Jakarta', '081299887766', 'Kelas 2', 'Desain Komunikasi Visual', 'Tidak', 'Tahun depan'],
            ['8', 'Fitri Handayani', 'SMA Al-Azhar Bekasi', '081388776655', '12', 'Sastra Inggris', 'Ya', '2026'],
            ['9', 'Reza Mahendra', 'SMAN 3 Karawang', '087812345678', 'Kelas X', 'Sistem Informasi', 'Tidak', 'Belum tahu'],
            ['10', 'Intan Permata', 'SMKN 1 Cikarang', '081566778899', 'XII RPL', 'Informatika', 'Ya', 'Kuliah tahun ini'],
        ];

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="dummy-data-crm-siswa.xlsx"')
            ->setBody($this->xlsxFromRows($rows, 'Data Siswa CRM'));
    }

    public function downloadWaExtension()
    {
        $extDir = base_path('browser-extensions/eventhub-crm-wa-bridge');
        $files = ['manifest.json', 'background.js', 'crm-bridge.js', 'wa-web-helper.js', 'README.txt'];

        if (! is_dir($extDir) || ! class_exists(\ZipArchive::class)) {
            return redirect()->to(site_url('crm'))->with('error', 'Paket ekstensi Chrome/Edge belum tersedia di server.');
        }

        $manifestPath = $extDir . DIRECTORY_SEPARATOR . 'manifest.json';
        $manifestRaw = is_file($manifestPath) ? file_get_contents($manifestPath) : false;
        if (! is_string($manifestRaw) || $manifestRaw === '') {
            return redirect()->to(site_url('crm'))->with('error', 'File manifest.json ekstensi tidak ditemukan.');
        }

        $manifest = json_decode($manifestRaw, true);
        if (! is_array($manifest)) {
            return redirect()->to(site_url('crm'))->with('error', 'Format manifest.json ekstensi tidak valid.');
        }

        // Automatically include the current CRM origin (without port, as WebExtension match patterns forbid ports)
        $matchPatternRegex = '/^(https?|wss?|file|ftp|\*):\/\/(\*|\*\.[^*\/:]+|[^*\/:]+)\/.*$/';
        $dynamicMatches = [];
        if (function_exists('request') && request() !== null) {
            $reqScheme = strtolower(trim((string) request()->getScheme()));
            $reqHost = trim((string) request()->getHost());
            if ($reqScheme !== '' && $reqHost !== '') {
                $dynamicMatches[] = $reqScheme . '://' . $reqHost . '/crm*';
            }
        }
        $siteOriginParsed = parse_url(site_url('crm'));
        if (is_array($siteOriginParsed) && ! empty($siteOriginParsed['scheme']) && ! empty($siteOriginParsed['host'])) {
            $dynamicMatches[] = strtolower((string) $siteOriginParsed['scheme']) . '://' . $siteOriginParsed['host'] . '/crm*';
        }

        if (isset($manifest['content_scripts'][0]['matches']) && is_array($manifest['content_scripts'][0]['matches'])) {
            $cleanMatches = [];
            foreach (array_merge($manifest['content_scripts'][0]['matches'], $dynamicMatches) as $matchPattern) {
                $pattern = trim((string) $matchPattern);
                if ($pattern === '' || preg_match($matchPatternRegex, $pattern) !== 1) {
                    continue;
                }
                if (! in_array($pattern, $cleanMatches, true)) {
                    $cleanMatches[] = $pattern;
                }
            }
            $manifest['content_scripts'][0]['matches'] = $cleanMatches;
        }

        $browser = strtolower(trim((string) $this->request->getGet('browser')));
        $isFirefox = $browser === 'firefox';

        if ($isFirefox) {
            // Firefox MV3 uses background.scripts + browser_specific_settings.gecko
            $manifest['background'] = ['scripts' => ['background.js']];
            $manifest['browser_specific_settings'] = [
                'gecko' => [
                    'id' => 'crm-wa-helper@eventhub.bsi.ac.id',
                    'strict_min_version' => '140.0',
                    'data_collection_permissions' => [
                        'required' => ['none'],
                    ],
                ],
            ];
        } else {
            // Chrome / Edge MV3 uses background.service_worker
            $manifest['background'] = ['service_worker' => 'background.js'];
            unset($manifest['browser_specific_settings']);
        }

        $tempDir = defined('WRITEPATH') && is_dir(WRITEPATH . 'cache') ? (WRITEPATH . 'cache') : sys_get_temp_dir();
        $zipPath = @tempnam($tempDir, 'crm-wa-ext-');
        if ($zipPath === false) {
            $zipPath = @tempnam(sys_get_temp_dir(), 'crm-wa-ext-');
        }
        if ($zipPath === false) {
            return redirect()->to(site_url('crm'))->with('error', 'Gagal menyiapkan file unduhan ekstensi.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::OVERWRITE) !== true) {
            @unlink($zipPath);
            return redirect()->to(site_url('crm'))->with('error', 'Gagal membuat arsip ZIP ekstensi.');
        }

        // Firefox expects manifest.json at archive root (directly signable on addons.mozilla.org);
        // Chrome/Edge wraps files in a single folder ready for Load unpacked after extract.
        $entryPrefix = $isFirefox ? '' : 'eventhub-crm-wa-helper/';
        foreach ($files as $fileName) {
            if ($fileName === 'manifest.json') {
                $encodedManifest = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $zip->addFromString($entryPrefix . 'manifest.json', is_string($encodedManifest) ? $encodedManifest : $manifestRaw);
                continue;
            }
            $fullPath = $extDir . DIRECTORY_SEPARATOR . $fileName;
            if (is_file($fullPath)) {
                $zip->addFile($fullPath, $entryPrefix . $fileName);
            }
        }
        $zip->close();

        $zipContents = @file_get_contents($zipPath);
        @unlink($zipPath);

        if (! is_string($zipContents) || $zipContents === '') {
            return redirect()->to(site_url('crm'))->with('error', 'Arsip ZIP ekstensi kosong.');
        }

        $downloadName = $isFirefox ? 'eventhub-crm-wa-helper-firefox.zip' : 'eventhub-crm-wa-helper.zip';

        return $this->response
            ->setHeader('Content-Type', 'application/zip')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $downloadName . '"')
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->setBody($zipContents);
    }

    private function applyLeadFilters($builder): void
    {
        $pmbPeriod = trim((string) $this->request->getGet('pmb_period'));
        if ($pmbPeriod === '') {
            $pmbPeriod = ((int) $this->request->getGet('event_id')) > 0
                ? 'all'
                : \App\Models\SystemSettingModel::getSetting('crm_default_pmb_period', 'September 2025 - September 2026');
        }
        if ($pmbPeriod !== 'all') {
            if ($pmbPeriod === 'September 2025 - September 2026') {
                $builder
                    ->groupStart()
                    ->where('crm_leads.pmb_period', $pmbPeriod)
                    ->orWhere('crm_leads.pmb_period', '')
                    ->orWhere('crm_leads.pmb_period', null)
                    ->groupEnd();
            } else {
                $builder->where('crm_leads.pmb_period', $pmbPeriod);
            }
        }

        $q = trim((string) $this->request->getGet('q'));
        if ($q !== '') {
            $builder
                ->groupStart()
                ->like('student_name', $q)
                ->orLike('school_origin', $q)
                ->orLike('whatsapp', $q)
                ->groupEnd();
        }

        $this->applyStageAndLabelFilters($builder);

        $school = trim((string) $this->request->getGet('school'));
        if ($school !== '') {
            $builder->where('school_origin', $school);
        }

        $eventId = (int) $this->request->getGet('event_id');
        if ($eventId > 0) {
            $builder->where('crm_leads.event_id', $eventId);
        }

        $campusScope = $this->currentCrmCampusId();
        $campusId = $campusScope ?? (int) $this->request->getGet('campus_id');
        if ($campusId > 0) {
            $builder->where('events.campus_id', $campusId);
        }

        $batchId = (int) $this->request->getGet('batch_id');
        if ($batchId > 0) {
            $builder->where('batch_id', $batchId);
        }

        $agentId = (int) $this->request->getGet('agent_id');
        if ($agentId > 0) {
            $builder->where('agent_id', $agentId);
        }

        if ((string) $this->request->getGet('unassigned') === '1') {
            $builder->where('agent_id', null);
        }

        $from = (string) $this->request->getGet('from');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1) {
            $builder->where('DATE(crm_leads.created_at) >=', $from);
        }

        $to = (string) $this->request->getGet('to');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1) {
            $builder->where('DATE(crm_leads.created_at) <=', $to);
        }

        $prospectPriority = trim((string) $this->request->getGet('prospect_priority'));
        if ($prospectPriority === 'priority') {
            $builder->groupStart()
                ->where('crm_leads.prospect_status', 'priority')
                ->orLike('crm_leads.notes', 'PROSPEK PRIORITAS')
                ->groupEnd();
        } elseif ($prospectPriority === 'nurture') {
            $builder->groupStart()
                ->where('crm_leads.prospect_status', 'nurture')
                ->orLike('crm_leads.notes', 'FOLLOW UP LANJUTAN')
                ->groupEnd();
        }
    }

    private function applyStageAndLabelFilters($builder): void
    {
        $stageFilter = trim((string) $this->request->getGet('stage'));
        if ($stageFilter !== '') {
            $builder->where('crm_leads.stage', $stageFilter);
        }

        $labelFilter = trim((string) $this->request->getGet('label'));
        if ($labelFilter === '__empty__') {
            $builder->groupStart()
                ->where('crm_leads.label', null)
                ->orWhere('crm_leads.label', '')
                ->groupEnd();
        } elseif ($labelFilter !== '') {
            $builder->where('crm_leads.label', $labelFilter);
        }
    }

    private function applyLeadSorting($builder, string $sort): void
    {
        switch ($sort) {
            case 'oldest':
                $builder->orderBy('crm_leads.id', 'ASC');
                break;

            case 'stage_asc':
                $builder->orderBy(
                    "CASE crm_leads.stage WHEN 'Tahap 1' THEN 1 WHEN 'Tahap 2' THEN 2 WHEN 'Tahap 3' THEN 3 ELSE 4 END",
                    'ASC',
                    false
                )->orderBy('crm_leads.id', 'DESC');
                break;

            case 'stage_desc':
                $builder->orderBy(
                    "CASE crm_leads.stage WHEN 'Tahap 3' THEN 1 WHEN 'Tahap 2' THEN 2 WHEN 'Tahap 1' THEN 3 ELSE 4 END",
                    'ASC',
                    false
                )->orderBy('crm_leads.id', 'DESC');
                break;

            case 'label_asc':
                $builder->orderBy(
                    "CASE crm_leads.label WHEN 'Closing' THEN 1 WHEN 'Minat/Tertarik' THEN 2 WHEN 'Ragu-ragu' THEN 3 WHEN 'Menolak' THEN 4 WHEN 'Tidak Merespon' THEN 5 ELSE 6 END",
                    'ASC',
                    false
                )->orderBy('crm_leads.id', 'DESC');
                break;

            case 'label_desc':
                $builder->orderBy(
                    "CASE WHEN crm_leads.label IS NULL OR crm_leads.label = '' THEN 1 WHEN crm_leads.label = 'Tidak Merespon' THEN 2 WHEN crm_leads.label = 'Menolak' THEN 3 WHEN crm_leads.label = 'Ragu-ragu' THEN 4 WHEN crm_leads.label = 'Minat/Tertarik' THEN 5 WHEN crm_leads.label = 'Closing' THEN 6 ELSE 7 END",
                    'ASC',
                    false
                )->orderBy('crm_leads.id', 'DESC');
                break;

            default:
                $builder->orderBy('crm_leads.id', 'DESC');
                break;
        }
    }

    private function applyAnalyticsFilters($builder): void
    {
        $this->applyStageAndLabelFilters($builder);

        $campusScope = $this->currentCrmCampusId();
        $campusId = $campusScope ?? (int) $this->request->getGet('campus_id');
        if ($campusId > 0) {
            $builder->where('events.campus_id', $campusId);
        }

        foreach (['event_id' => 'crm_leads.event_id', 'agent_id' => 'crm_leads.agent_id'] as $parameter => $field) {
            $id = (int) $this->request->getGet($parameter);
            if ($id > 0) {
                $builder->where($field, $id);
            }
        }

        $category = trim((string) $this->request->getGet('category'));
        if ($category !== '') {
            $builder->where('events.category', $category);
        }

        $school = trim((string) $this->request->getGet('school'));
        if ($school !== '') {
            $builder->where('crm_leads.school_origin', $school);
        }

        $assignment = trim((string) $this->request->getGet('assignment'));
        if ($assignment === 'assigned') {
            $builder->where('crm_leads.agent_id !=', null);
        } elseif ($assignment === 'unassigned') {
            $builder->where('crm_leads.agent_id', null);
        }

        $from = (string) $this->request->getGet('from');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1) {
            $builder->where('DATE(crm_leads.created_at) >=', $from);
        }

        $to = (string) $this->request->getGet('to');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1) {
            $builder->where('DATE(crm_leads.created_at) <=', $to);
        }

        $prospectPriority = trim((string) $this->request->getGet('prospect_priority'));
        if ($prospectPriority === 'priority') {
            $builder->groupStart()
                ->where('crm_leads.prospect_status', 'priority')
                ->orLike('crm_leads.notes', 'PROSPEK PRIORITAS')
                ->groupEnd();
        } elseif ($prospectPriority === 'nurture') {
            $builder->groupStart()
                ->where('crm_leads.prospect_status', 'nurture')
                ->orLike('crm_leads.notes', 'FOLLOW UP LANJUTAN')
                ->groupEnd();
        }
    }

    private function crmStats(array $leads): array
    {
        $stats = [
            'total' => count($leads),
            'unassigned' => 0,
            'stage1' => 0,
            'stage2' => 0,
            'stage3' => 0,
            'closing' => 0,
            'interested' => 0,
            'hesitant' => 0,
            'rejected' => 0,
            'no_response' => 0,
            'unlabeled' => 0,
            'prospect_priority' => 0,
            'prospect_nurture' => 0,
        ];

        foreach ($leads as $lead) {
            if (empty($lead['agent_id'])) {
                $stats['unassigned']++;
            }

            $isPriority = ($lead['prospect_status'] ?? '') === 'priority'
                || str_contains((string) ($lead['notes'] ?? ''), 'PROSPEK PRIORITAS');
            $isNurture = ($lead['prospect_status'] ?? '') === 'nurture'
                || str_contains((string) ($lead['notes'] ?? ''), 'FOLLOW UP LANJUTAN');
            if ($isPriority) {
                $stats['prospect_priority']++;
            } elseif ($isNurture) {
                $stats['prospect_nurture']++;
            }

            if (($lead['stage'] ?? '') === 'Tahap 1') {
                $stats['stage1']++;
            } elseif (($lead['stage'] ?? '') === 'Tahap 2') {
                $stats['stage2']++;
            } elseif (($lead['stage'] ?? '') === 'Tahap 3') {
                $stats['stage3']++;
            }

            $leadLabel = trim((string) ($lead['label'] ?? ''));
            if ($leadLabel === 'Closing') {
                $stats['closing']++;
            } elseif ($leadLabel === 'Minat/Tertarik') {
                $stats['interested']++;
            } elseif ($leadLabel === 'Ragu-ragu') {
                $stats['hesitant']++;
            } elseif ($leadLabel === 'Menolak') {
                $stats['rejected']++;
            } elseif ($leadLabel === 'Tidak Merespon') {
                $stats['no_response']++;
            } else {
                $stats['unlabeled']++;
            }
        }

        return $stats;
    }

    private function crmLeadLogState(int $perPage = 8): array
    {
        $db = db_connect();
        if (! $db->tableExists('crm_lead_logs')) {
            return [
                'rows' => [],
                'selectedLabel' => '',
                'pagination' => [
                    'current' => 1,
                    'perPage' => $perPage,
                    'total' => 0,
                    'totalPages' => 1,
                    'from' => 0,
                    'to' => 0,
                    'query' => $this->crmLeadLogQuery(),
                ],
            ];
        }

        $selectedLabel = trim((string) $this->request->getGet('log_label'));
        $countBuilder = $this->crmLeadLogBuilder($db, $selectedLabel, false);
        $total = $countBuilder->countAllResults();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $currentPage = max(1, (int) $this->request->getGet('log_page'));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;

        $rows = $this->crmLeadLogBuilder($db, $selectedLabel, true)
            ->limit($perPage, $offset)
            ->get()
            ->getResultArray();

        return [
            'rows' => $rows,
            'selectedLabel' => $selectedLabel,
            'pagination' => [
                'current' => $currentPage,
                'perPage' => $perPage,
                'total' => $total,
                'totalPages' => $totalPages,
                'from' => $total === 0 ? 0 : $offset + 1,
                'to' => min($offset + $perPage, $total),
                'query' => $this->crmLeadLogQuery(),
            ],
        ];
    }

    private function crmLeadLogsByLeadIds(array $leadIds, int $perLead = 6): array
    {
        $leadIds = array_values(array_unique(array_filter(array_map('intval', $leadIds))));
        $db = db_connect();
        if ($leadIds === [] || ! $db->tableExists('crm_lead_logs')) {
            return [];
        }

        $rows = $db->table('crm_lead_logs')
            ->select('crm_lead_logs.*, crm_users.full_name AS actor_name')
            ->join('crm_users', 'crm_users.id = crm_lead_logs.user_id', 'left')
            ->whereIn('crm_lead_logs.lead_id', $leadIds)
            ->orderBy('crm_lead_logs.created_at', 'DESC')
            ->orderBy('crm_lead_logs.id', 'DESC')
            ->get()
            ->getResultArray();

        $grouped = [];
        foreach ($rows as $row) {
            $leadId = (int) ($row['lead_id'] ?? 0);
            if ($leadId <= 0 || count($grouped[$leadId] ?? []) >= $perLead) {
                continue;
            }
            $grouped[$leadId][] = $row;
        }

        return $grouped;
    }

    private function crmLeadLogBuilder($db, string $selectedLabel, bool $withOrder)
    {
        $builder = $db->table('crm_lead_logs')
            ->select('crm_lead_logs.*, crm_leads.student_name, crm_leads.school_origin, crm_users.full_name AS actor_name, events.campus_id AS event_campus_id')
            ->join('crm_leads', 'crm_leads.id = crm_lead_logs.lead_id', 'left')
            ->join('crm_users', 'crm_users.id = crm_lead_logs.user_id', 'left')
            ->join('events', 'events.id = crm_leads.event_id', 'left');

        if ($selectedLabel !== '') {
            $builder->where('crm_lead_logs.new_label', $selectedLabel);
        }

        if (! $this->isCrmAdmin()) {
            $builder->where('crm_leads.agent_id', (int) session('crmUser.id'));
        } elseif ($this->currentCrmCampusId() !== null) {
            $builder->where('events.campus_id', $this->currentCrmCampusId());
        }

        if ($withOrder) {
            $builder
                ->orderBy('crm_lead_logs.created_at', 'DESC')
                ->orderBy('crm_lead_logs.id', 'DESC');
        }

        return $builder;
    }

    private function crmLeadLogQuery(): array
    {
        $query = $this->request->getGet();
        unset($query['log_page']);

        return array_filter($query, static fn ($value): bool => $value !== '' && $value !== null);
    }

    private function logCrmLeadChange(array $lead, array $newData, string $action, string $summary, ?string $followUpImage = null): void
    {
        $db = db_connect();
        if (! $db->tableExists('crm_lead_logs')) {
            return;
        }

        (new CrmLeadLogModel())->insert([
            'lead_id' => (int) ($lead['id'] ?? 0) ?: null,
            'user_id' => (int) session('crmUser.id') ?: null,
            'action' => $action,
            'old_stage' => $lead['stage'] ?? null,
            'new_stage' => array_key_exists('stage', $newData) ? ($newData['stage'] ?: null) : ($lead['stage'] ?? null),
            'old_label' => $lead['label'] ?? null,
            'new_label' => array_key_exists('label', $newData) ? ($newData['label'] ?: null) : ($lead['label'] ?? null),
            'old_agent_id' => empty($lead['agent_id']) ? null : (int) $lead['agent_id'],
            'new_agent_id' => array_key_exists('agent_id', $newData)
                ? (empty($newData['agent_id']) ? null : (int) $newData['agent_id'])
                : (empty($lead['agent_id']) ? null : (int) $lead['agent_id']),
            'old_rejection_reason' => $lead['rejection_reason'] ?? null,
            'new_rejection_reason' => array_key_exists('rejection_reason', $newData)
                ? ($newData['rejection_reason'] ?: null)
                : ($lead['rejection_reason'] ?? null),
            'summary' => $summary,
            'follow_up_image' => $followUpImage,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function storeFollowUpImage($file, int $leadId): string
    {
        if (! $file->isValid()) {
            throw new \InvalidArgumentException('Gambar hasil follow-up gagal diunggah. Pilih ulang file JPG atau PNG.');
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > 5 * 1024 * 1024) {
            throw new \InvalidArgumentException('Ukuran gambar hasil follow-up maksimal 5 MB.');
        }

        $imageInfo = @getimagesize($file->getTempName());
        $extension = match ($imageInfo[2] ?? null) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            default => null,
        };
        if ($extension === null) {
            throw new \InvalidArgumentException('Bukti follow-up wajib berupa gambar JPG atau PNG yang valid.');
        }

        $relativeDirectory = 'uploads/crm_follow_up/' . $leadId;
        $targetDirectory = WRITEPATH . str_replace('/', DIRECTORY_SEPARATOR, $relativeDirectory);
        if (! is_dir($targetDirectory) && ! mkdir($targetDirectory, 0775, true) && ! is_dir($targetDirectory)) {
            throw new \InvalidArgumentException('Folder penyimpanan bukti follow-up tidak dapat dibuat.');
        }

        $filename = 'follow-up-' . $leadId . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $extension;
        try {
            $file->move($targetDirectory, $filename, true);
        } catch (\Throwable) {
            throw new \InvalidArgumentException('Gambar hasil follow-up gagal disimpan.');
        }

        return $relativeDirectory . '/' . $filename;
    }

    private function followUpImageAbsolutePath(string $relativePath): ?string
    {
        $relativePath = str_replace('\\', '/', trim($relativePath));
        if (! str_starts_with($relativePath, 'uploads/crm_follow_up/') || str_contains($relativePath, '..')) {
            return null;
        }

        $root = realpath(WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'crm_follow_up');
        $path = realpath(WRITEPATH . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
        if ($root === false || $path === false || ! is_file($path)) {
            return null;
        }

        $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        return str_starts_with($path, $rootPrefix) ? $path : null;
    }

    private function removeFollowUpImage(?string $relativePath): void
    {
        if ($relativePath === null) {
            return;
        }

        $path = $this->followUpImageAbsolutePath($relativePath);
        if ($path !== null) {
            @unlink($path);
        }
    }

    private function storeBase64FollowUpImage(string $base64Data, int $leadId): string
    {
        $raw = trim($base64Data);
        if (preg_match('/^data:image\/(png|jpeg|jpg);base64,(.+)$/i', $raw, $matches) === 1) {
            $raw = $matches[2];
        }

        $binary = base64_decode($raw, true);
        if ($binary === false || strlen($binary) < 64) {
            throw new \InvalidArgumentException('Data gambar hasil chat tidak valid.');
        }

        if (strlen($binary) > 5 * 1024 * 1024) {
            throw new \InvalidArgumentException('Ukuran gambar hasil chat maksimal 5 MB.');
        }

        $imageInfo = @getimagesizefromstring($binary);
        $extension = match ($imageInfo[2] ?? null) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            default => null,
        };
        if ($extension === null) {
            throw new \InvalidArgumentException('Format gambar hasil chat wajib PNG atau JPG.');
        }

        $relativeDirectory = 'uploads/crm_follow_up/' . $leadId;
        $targetDirectory = WRITEPATH . str_replace('/', DIRECTORY_SEPARATOR, $relativeDirectory);
        if (! is_dir($targetDirectory) && ! mkdir($targetDirectory, 0775, true) && ! is_dir($targetDirectory)) {
            throw new \InvalidArgumentException('Folder penyimpanan bukti chat tidak dapat dibuat.');
        }

        $filename = 'chat-wa-' . $leadId . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $extension;
        $fullPath = $targetDirectory . DIRECTORY_SEPARATOR . $filename;
        if (@file_put_contents($fullPath, $binary) === false) {
            throw new \InvalidArgumentException('Gagal menyimpan file gambar hasil chat.');
        }

        return $relativeDirectory . '/' . $filename;
    }

    private function crmChatMessagesForLead(int $leadId): array
    {
        $db = db_connect();
        if (! $db->tableExists('crm_chat_messages')) {
            return [];
        }

        $rows = $db->table('crm_chat_messages')
            ->where('lead_id', $leadId)
            ->orderBy('created_at', 'ASC')
            ->orderBy('id', 'ASC')
            ->limit(100)
            ->get()
            ->getResultArray();

        return array_map(static function (array $row): array {
            $createdAt = (string) ($row['created_at'] ?? '');
            $row['formatted_time'] = $createdAt !== '' ? date('H:i', strtotime($createdAt)) : '';
            $row['formatted_date'] = $createdAt !== '' ? date('d M Y, H:i', strtotime($createdAt)) : '';
            return $row;
        }, $rows);
    }

    private function jsonResponse(array $payload, int $status = 200)
    {
        if (function_exists('response') && is_object(response()) && method_exists(response(), 'json')) {
            return response()->json($payload, $status);
        }

        return $this->response
            ->setHeader('Content-Type', 'application/json; charset=UTF-8')
            ->setBody((string) json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    private function crmLeadChangedFields(array $lead, array $payload): array
    {
        $fields = ['stage', 'label', 'agent_id', 'notes', 'rejection_reason'];
        $changed = [];

        foreach ($fields as $field) {
            if (! array_key_exists($field, $payload)) {
                continue;
            }

            if ($this->crmLeadComparableValue($lead[$field] ?? null) !== $this->crmLeadComparableValue($payload[$field] ?? null)) {
                $changed[] = $field;
            }
        }

        return $changed;
    }

    private function crmLeadComparableValue($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return trim((string) $value);
    }

    private function crmLeadLogSummary(array $changedFields, array $oldLead, array $newLead): string
    {
        $parts = [];

        if (in_array('stage', $changedFields, true)) {
            $parts[] = 'Tahap: ' . $this->crmLeadDisplayValue($oldLead['stage'] ?? null) . ' -> ' . $this->crmLeadDisplayValue($newLead['stage'] ?? null);
        }
        if (in_array('label', $changedFields, true)) {
            $parts[] = 'Label: ' . $this->crmLeadDisplayValue($oldLead['label'] ?? null) . ' -> ' . $this->crmLeadDisplayValue($newLead['label'] ?? null);
        }
        if (in_array('agent_id', $changedFields, true)) {
            $parts[] = 'Agent diperbarui';
        }
        if (in_array('notes', $changedFields, true)) {
            $parts[] = 'Catatan diperbarui';
        }
        if (in_array('rejection_reason', $changedFields, true)) {
            $parts[] = 'Alasan/keterangan label diperbarui';
        }

        return implode('; ', $parts) ?: 'Data CRM diperbarui.';
    }

    private function crmLeadDisplayValue($value): string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? '-' : $value;
    }

    private function applyPmbPeriodCondition(\Illuminate\Database\Query\Builder $query, string $pmbPeriod): void
    {
        $pmbPeriod = trim($pmbPeriod);
        if ($pmbPeriod === '' || $pmbPeriod === 'all') {
            return;
        }

        if ($pmbPeriod === 'September 2025 - September 2026') {
            $query->where(function ($sub) use ($pmbPeriod): void {
                $sub->where('crm_leads.pmb_period', $pmbPeriod)
                    ->orWhere('crm_leads.pmb_period', '')
                    ->orWhereNull('crm_leads.pmb_period');
            });

            return;
        }

        $query->where('crm_leads.pmb_period', $pmbPeriod);
    }

    private function crmAutoAssignedCountsByAgent(?int $campusId, ?string $pmbPeriod = null): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('crm_lead_logs')) {
            return [];
        }

        $query = \Illuminate\Support\Facades\DB::table('crm_leads')
            ->join('crm_lead_logs', function ($join): void {
                $join->on('crm_lead_logs.lead_id', '=', 'crm_leads.id')
                    ->whereIn('crm_lead_logs.action', ['auto_assign', 'rebalance'])
                    ->on('crm_lead_logs.new_agent_id', '=', 'crm_leads.agent_id');
            })
            ->leftJoin('events', 'events.id', '=', 'crm_leads.event_id')
            ->whereNull('crm_leads.deleted_at')
            ->whereNotNull('crm_leads.agent_id')
            ->selectRaw('crm_leads.agent_id, COUNT(DISTINCT crm_leads.id) AS auto_count')
            ->groupBy('crm_leads.agent_id');

        if ($campusId !== null) {
            $query->where('events.campus_id', $campusId);
        }
        $this->applyPmbPeriodCondition($query, (string) $pmbPeriod);

        $counts = [];
        foreach ($query->get() as $row) {
            $aId = (int) ($row->agent_id ?? 0);
            if ($aId > 0) {
                $counts[$aId] = (int) ($row->auto_count ?? 0);
            }
        }

        return $counts;
    }

    private function crmAutoAssignHistory(?int $campusId, ?string $pmbPeriod = null, int $limit = 15): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('crm_lead_logs')) {
            return [];
        }

        $query = \Illuminate\Support\Facades\DB::table('crm_lead_logs')
            ->join('crm_leads', 'crm_leads.id', '=', 'crm_lead_logs.lead_id')
            ->leftJoin('events', 'events.id', '=', 'crm_leads.event_id')
            ->leftJoin('crm_users as actor', 'actor.id', '=', 'crm_lead_logs.user_id')
            ->leftJoin('crm_users as agent', 'agent.id', '=', 'crm_lead_logs.new_agent_id')
            ->leftJoin('campuses', 'campuses.id', '=', 'agent.campus_id')
            ->whereNull('crm_leads.deleted_at')
            ->whereIn('crm_lead_logs.action', ['auto_assign', 'rebalance'])
            ->whereNotNull('crm_lead_logs.new_agent_id')
            ->selectRaw("DATE_FORMAT(crm_lead_logs.created_at, '%Y-%m-%d %H:%i') AS minute_bucket, MAX(crm_lead_logs.created_at) AS latest_at, crm_lead_logs.action AS action_type, COALESCE(crm_lead_logs.user_id, 0) AS actor_id, COALESCE(actor.full_name, 'Admin CRM') AS actor_name, crm_lead_logs.new_agent_id AS agent_id, COALESCE(agent.full_name, 'Agent CRM') AS agent_name, COALESCE(campuses.name, '') AS campus_name, COUNT(crm_lead_logs.id) AS shared_count")
            ->groupBy(
                \Illuminate\Support\Facades\DB::raw("DATE_FORMAT(crm_lead_logs.created_at, '%Y-%m-%d %H:%i')"),
                'crm_lead_logs.action',
                'crm_lead_logs.user_id',
                'actor.full_name',
                'crm_lead_logs.new_agent_id',
                'agent.full_name',
                'campuses.name'
            )
            ->orderByDesc('latest_at')
            ->limit(250);

        if ($campusId !== null) {
            $query->where('events.campus_id', $campusId);
        }
        $this->applyPmbPeriodCondition($query, (string) $pmbPeriod);

        $sessions = [];
        foreach ($query->get() as $row) {
            $bucket = (string) ($row->minute_bucket ?? '');
            $actionType = (string) ($row->action_type ?? 'auto_assign');
            $actorId = (int) ($row->actor_id ?? 0);
            $sessionKey = $bucket . '|' . $actionType . '|' . $actorId;

            if (! isset($sessions[$sessionKey])) {
                $sessions[$sessionKey] = [
                    'action' => $actionType,
                    'timestamp' => (string) ($row->latest_at ?? $bucket),
                    'actor_name' => (string) ($row->actor_name ?: 'Admin CRM'),
                    'total_shared' => 0,
                    'agents' => [],
                ];
            }

            $agentId = (int) ($row->agent_id ?? 0);
            $count = (int) ($row->shared_count ?? 0);
            $sessions[$sessionKey]['total_shared'] += $count;

            if (! isset($sessions[$sessionKey]['agents'][$agentId])) {
                $sessions[$sessionKey]['agents'][$agentId] = [
                    'agent_id' => $agentId,
                    'agent_name' => (string) ($row->agent_name ?: 'Agent CRM'),
                    'campus_name' => (string) ($row->campus_name ?? ''),
                    'count' => 0,
                ];
            }
            $sessions[$sessionKey]['agents'][$agentId]['count'] += $count;
        }

        $result = [];
        foreach (array_slice(array_values($sessions), 0, max(1, $limit)) as $sessionItem) {
            $agents = array_values($sessionItem['agents']);
            usort($agents, static function (array $left, array $right): int {
                return strcmp((string) $left['campus_name'], (string) $right['campus_name'])
                    ?: ((int) $right['count'] <=> (int) $left['count'])
                    ?: strcmp((string) $left['agent_name'], (string) $right['agent_name']);
            });
            $sessionItem['agents'] = $agents;
            $result[] = $sessionItem;
        }

        return $result;
    }

    private function crmAgentMonitoring(array $leads, array $agents, array $autoAssignedByAgent = []): array
    {
        $rows = [];
        foreach ($agents as $agent) {
            $agentId = (int) ($agent['id'] ?? 0);
            if ($agentId <= 0) {
                continue;
            }

            $rows[$agentId] = [
                'id' => $agentId,
                'name' => (string) ($agent['full_name'] ?? 'Agent'),
                'role' => (string) ($agent['role'] ?? 'Agent'),
                'campus' => (string) ($agent['campus_name'] ?? ''),
                'assigned' => 0,
                'auto_assigned' => 0,
                'manual_assigned' => 0,
                'followed_up' => 0,
                'stage2' => 0,
                'stage3' => 0,
                'closing' => 0,
                'interested' => 0,
                'hesitant' => 0,
                'rejected' => 0,
                'no_response' => 0,
                'score' => 0,
                'grade' => 'E',
                'grade_class' => 'crm-grade-e',
                'status' => 'Belum ada data',
            ];
        }

        foreach ($leads as $lead) {
            $agentId = (int) ($lead['agent_id'] ?? 0);
            if ($agentId <= 0 || ! isset($rows[$agentId])) {
                continue;
            }

            $stage = (string) ($lead['stage'] ?? '');
            $label = (string) ($lead['label'] ?? '');
            $rows[$agentId]['assigned']++;

            if ($label !== '' || $stage !== 'Tahap 1' || ! empty($lead['responded_at'])) {
                $rows[$agentId]['followed_up']++;
            }

            if ($stage === 'Tahap 2') {
                $rows[$agentId]['stage2']++;
            } elseif ($stage === 'Tahap 3') {
                $rows[$agentId]['stage3']++;
            }

            if ($label === 'Closing') {
                $rows[$agentId]['closing']++;
            } elseif ($label === 'Minat/Tertarik') {
                $rows[$agentId]['interested']++;
            } elseif ($label === 'Ragu-ragu') {
                $rows[$agentId]['hesitant']++;
            } elseif ($label === 'Menolak') {
                $rows[$agentId]['rejected']++;
            } elseif ($label === 'Tidak Merespon') {
                $rows[$agentId]['no_response']++;
            }
        }

        foreach ($rows as $agentId => &$row) {
            $autoCount = min((int) $row['assigned'], (int) ($autoAssignedByAgent[$agentId] ?? 0));
            $row['auto_assigned'] = $autoCount;
            $row['manual_assigned'] = max(0, (int) $row['assigned'] - $autoCount);

            $assigned = max(1, (int) $row['assigned']);
            $followUpRate = $row['followed_up'] / $assigned;
            $progressRate = ($row['stage2'] + $row['stage3']) / $assigned;
            $advancedRate = $row['stage3'] / $assigned;
            $closingRate = $row['closing'] / $assigned;
            $positiveRate = $row['interested'] / $assigned;
            $rejectedRate = $row['rejected'] / $assigned;
            $noResponseRate = $row['no_response'] / $assigned;

            $score = (int) round(
                ($closingRate * 60)
                + ($followUpRate * 20)
                + ($progressRate * 10)
                + ($positiveRate * 5)
                + ($advancedRate * 5)
                - ($rejectedRate * 10)
                - ($noResponseRate * 5)
            );
            $row['score'] = max(0, min(100, $score));
            $row['follow_up_rate'] = (int) round($followUpRate * 100);
            $row['conversion_rate'] = (int) round($closingRate * 100);
            $row['grade'] = $this->crmAgentGrade($row['score']);
            $row['grade_class'] = 'crm-grade-' . strtolower($row['grade']);
            $row['status'] = $this->crmAgentPerformanceStatus($row['score'], (int) $row['assigned']);
        }
        unset($row);

        usort($rows, static function (array $left, array $right): int {
            return ((int) $right['score'] <=> (int) $left['score'])
                ?: ((int) $right['assigned'] <=> (int) $left['assigned'])
                ?: strcmp((string) $left['name'], (string) $right['name']);
        });

        return array_values($rows);
    }

    private function crmAgentGrade(int $score): string
    {
        if ($score >= 85) {
            return 'A';
        }
        if ($score >= 70) {
            return 'B';
        }
        if ($score >= 55) {
            return 'C';
        }
        if ($score >= 40) {
            return 'D';
        }

        return 'E';
    }

    private function crmAgentPerformanceStatus(int $score, int $assigned): string
    {
        if ($assigned === 0) {
            return 'Belum ada data';
        }
        if ($score >= 85) {
            return 'Sangat baik';
        }
        if ($score >= 70) {
            return 'Baik';
        }
        if ($score >= 55) {
            return 'Perlu dipantau';
        }
        if ($score >= 40) {
            return 'Butuh pendampingan';
        }

        return 'Prioritas evaluasi';
    }

    private function schoolOptions(array $leads): array
    {
        $schools = [];
        foreach ($leads as $lead) {
            $school = trim((string) ($lead['school_origin'] ?? ''));
            if ($school !== '') {
                $schools[$school] = $school;
            }
        }

        ksort($schools);

        return array_values($schools);
    }

    private function crmEventOptions(): array
    {
        $builder = (new EventModel())
            ->select('events.id, events.code, events.title, events.category, events.campus_id, events.event_date, campuses.name AS campus_name')
            ->join('campuses', 'campuses.id = events.campus_id', 'left')
            ->orderBy('campuses.name', 'ASC')
            ->orderBy('events.event_date', 'DESC');

        if ($this->currentCrmCampusId() !== null) {
            $builder->where('events.campus_id', $this->currentCrmCampusId());
        }

        return $builder->findAll();
    }

    private function crmUploadBatches(int $limit = 8): array
    {
        $builder = db_connect()
            ->table('crm_upload_batches')
            ->select('crm_upload_batches.*, events.code AS event_code, events.title AS event_title, campuses.name AS campus_name, crm_users.full_name AS uploader_name')
            ->join('events', 'events.id = crm_upload_batches.event_id', 'left')
            ->join('campuses', 'campuses.id = events.campus_id', 'left')
            ->join('crm_users', 'crm_users.id = crm_upload_batches.uploaded_by', 'left')
            ->orderBy('crm_upload_batches.uploaded_at', 'DESC')
            ->limit(max(1, $limit));

        if ($this->currentCrmCampusId() !== null) {
            $builder->where('events.campus_id', $this->currentCrmCampusId());
        }

        return $builder
            ->get()
            ->getResultArray();
    }

    private function selectedLeadIds(): array
    {
        $ids = $this->request->getPost('lead_ids');
        $ids = is_array($ids) ? $ids : [];

        return array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));
    }

    private function readCsvRows(string $path): array
    {
        $content = @file_get_contents($path);
        if (! is_string($content) || trim($content) === '') {
            return [];
        }

        if (str_starts_with($content, "\xFF\xFE")) {
            $content = mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16LE');
        } elseif (str_starts_with($content, "\xFE\xFF")) {
            $content = mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16BE');
        } elseif (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        $firstNonEmptyLine = '';
        foreach (preg_split("/\r\n|\n|\r/", $content) ?: [] as $candidateLine) {
            if (trim($candidateLine) !== '') {
                $firstNonEmptyLine = $candidateLine;
                break;
            }
        }
        if ($firstNonEmptyLine === '') {
            return [];
        }

        $delimiter = $this->detectCsvDelimiter([$firstNonEmptyLine]);
        $handle = fopen('php://temp', 'rb+');
        if (! $handle) {
            return [];
        }
        fwrite($handle, $content);
        rewind($handle);

        $rawRows = [];
        while (($line = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rawRows[] = $line;
        }
        fclose($handle);

        return $this->mapRawLeadRows($rawRows);
    }

    private function readXlsRows(string $path): array
    {
        $content = @file_get_contents($path);
        if (! is_string($content) || trim($content) === '') {
            return [];
        }

        // Some .xls files are actually XLSX (ZIP), HTML tables, SpreadsheetML XML, or CSV
        if (str_starts_with($content, "PK\x03\x04")) {
            return $this->readXlsxRows($path);
        }

        $rawRows = [];
        if (stripos($content, '<table') !== false || stripos($content, '<tr') !== false) {
            $dom = new \DOMDocument();
            $prev = libxml_use_internal_errors(true);
            $dom->loadHTML('<?xml encoding="utf-8" ?>' . $content);
            libxml_clear_errors();
            libxml_use_internal_errors($prev);

            foreach ($dom->getElementsByTagName('tr') as $tr) {
                $cells = [];
                foreach ($tr->childNodes as $cell) {
                    if ($cell instanceof \DOMElement && in_array(strtolower($cell->tagName), ['td', 'th'], true)) {
                        $cells[] = trim(preg_replace('/\s+/', ' ', (string) $cell->textContent) ?? '');
                    }
                }
                if ($cells !== []) {
                    $rawRows[] = $cells;
                }
            }
        } elseif (stripos($content, '<Workbook') !== false || stripos($content, '<Row') !== false) {
            $prev = libxml_use_internal_errors(true);
            $xml = simplexml_load_string($content);
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
            if ($xml) {
                foreach ($xml->xpath('//*[local-name()="Row"]') ?: [] as $row) {
                    $cells = [];
                    foreach ($row->xpath('./*[local-name()="Cell"]') ?: [] as $cell) {
                        $dataNodes = $cell->xpath('./*[local-name()="Data"]');
                        $cells[] = trim((string) ($dataNodes[0] ?? ''));
                    }
                    if ($cells !== []) {
                        $rawRows[] = $cells;
                    }
                }
            }
        }

        if ($rawRows !== []) {
            return $this->mapRawLeadRows($rawRows);
        }

        return $this->readCsvRows($path);
    }

    private function readXlsxRows(string $path): array
    {
        $discovered = $this->xlsxDiscoverEntries($path);
        $sharedStringsEntry = $discovered['sharedStrings'] ?? 'xl/sharedStrings.xml';
        $sharedStrings = $this->xlsxSharedStringsFromXml($this->xlsxEntryContents($path, $sharedStringsEntry));
        $sheetCandidates = $discovered['sheets'] ?? [];
        if ($sheetCandidates === []) {
            for ($s = 1; $s <= 10; $s++) {
                $sheetCandidates[] = 'xl/worksheets/sheet' . $s . '.xml';
            }
        }

        foreach ($sheetCandidates as $sheetEntry) {
            $sheetXml = $this->xlsxEntryContents($path, $sheetEntry);
            if (! is_string($sheetXml) || $sheetXml === '') {
                continue;
            }

            $prevLibxml = libxml_use_internal_errors(true);
            $xml = simplexml_load_string($sheetXml);
            libxml_clear_errors();
            libxml_use_internal_errors($prevLibxml);
            if (! $xml) {
                continue;
            }

            $namespace = $this->xlsxSpreadsheetNamespace($xml);
            $sheetRows = [];
            if ($namespace !== null) {
                $xml->registerXPathNamespace('xlsx', $namespace);
                $sheetRows = $xml->xpath('/xlsx:worksheet/xlsx:sheetData/xlsx:row') ?: [];
            } elseif (isset($xml->sheetData->row)) {
                $sheetRows = iterator_to_array($xml->sheetData->row, false);
            }
            if ($sheetRows === []) {
                $sheetRows = $xml->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [];
            }

            $rawRows = [];
            foreach ($sheetRows as $row) {
                $values = [];
                $fallbackIndex = 0;
                if ($namespace !== null) {
                    $row->registerXPathNamespace('xlsx', $namespace);
                    $cells = $row->xpath('xlsx:c') ?: [];
                } elseif (isset($row->c)) {
                    $cells = iterator_to_array($row->c, false);
                } else {
                    $cells = $row->xpath('./*[local-name()="c"]') ?: [];
                }

                foreach ($cells as $cell) {
                    $value = $this->xlsxCellValue($cell, $sharedStrings);
                    $reference = (string) $cell['r'];
                    $columnIndex = $reference !== '' ? $this->xlsxColumnIndex($reference) : $fallbackIndex;
                    $values[$columnIndex] = trim($value);
                    $fallbackIndex = $columnIndex + 1;
                }

                ksort($values);
                $rawRows[] = $this->denseRowValues($values);
            }

            $mappedRows = $this->mapRawLeadRows($rawRows);
            if ($mappedRows !== []) {
                return $mappedRows;
            }
        }

        return [];
    }

    private function mapRawLeadRows(array $rawRows): array
    {
        $nonEmptyRows = [];
        foreach ($rawRows as $values) {
            if (! is_array($values)) {
                continue;
            }
            $nonEmptyCount = count(array_filter($values, static fn ($v): bool => trim((string) $v) !== ''));
            if ($nonEmptyCount > 0) {
                $nonEmptyRows[] = $values;
            }
        }

        if ($nonEmptyRows === []) {
            return [];
        }

        // Pass 1: find header candidates within the first 25 non-empty rows and accept the first candidate
        // that actually produces mapped student rows (so a top metadata row doesn't shadow the real table).
        $scanLimit = min(25, count($nonEmptyRows));
        $total = count($nonEmptyRows);
        for ($i = 0; $i < $scanLimit; $i++) {
            $candidateHeaders = $this->normalizeHeaders($nonEmptyRows[$i]);
            if (! $this->isLikelyLeadHeaderRow($candidateHeaders)) {
                continue;
            }

            $rows = [];
            for ($j = $i + 1; $j < $total; $j++) {
                $mapped = $this->mapLeadRow($candidateHeaders, $nonEmptyRows[$j]);
                if ($mapped !== null) {
                    $rows[] = $mapped;
                }
            }
            if ($rows !== []) {
                return $rows;
            }
        }

        // Pass 2 fallback: headerless file -> positional mapping
        $rows = [];
        foreach ($nonEmptyRows as $values) {
            $mappedPositional = $this->mapPositionalLeadRow($values);
            if ($mappedPositional !== null) {
                $rows[] = $mappedPositional;
            }
        }

        return $rows;
    }

    private function xlsxDiscoverEntries(string $path): array
    {
        $allNames = [];
        if (class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            if ($zip->open($path) === true) {
                for ($idx = 0; $idx < $zip->numFiles; $idx++) {
                    $name = $zip->getNameIndex($idx);
                    if (is_string($name)) {
                        $allNames[] = $name;
                    }
                }
                $zip->close();
            }
        }

        if ($allNames === []) {
            $data = @file_get_contents($path);
            if (is_string($data) && $data !== '') {
                $eocdOffset = strrpos($data, "PK\x05\x06");
                if ($eocdOffset !== false) {
                    $cdSize = $this->zipUint32($data, $eocdOffset + 12);
                    $cdOffset = $this->zipUint32($data, $eocdOffset + 16);
                    $offset = $cdOffset;
                    $end = $cdOffset + $cdSize;
                    while ($offset < $end && substr($data, $offset, 4) === "PK\x01\x02") {
                        $nameLen = $this->zipUint16($data, $offset + 28);
                        $extraLen = $this->zipUint16($data, $offset + 30);
                        $commentLen = $this->zipUint16($data, $offset + 32);
                        $allNames[] = substr($data, $offset + 46, $nameLen);
                        $offset += 46 + $nameLen + $extraLen + $commentLen;
                    }
                }
            }
        }

        $sharedStrings = null;
        $worksheetFiles = [];
        foreach ($allNames as $name) {
            $normalized = ltrim(str_replace('\\', '/', $name), '/');
            $lower = strtolower($normalized);
            if ($lower === 'xl/sharedstrings.xml') {
                $sharedStrings = $name;
            } elseif (preg_match('/^xl\/worksheets\/[^\/]+\.xml$/i', $normalized) === 1) {
                $worksheetFiles[] = $name;
            }
        }

        natcasesort($worksheetFiles);
        $worksheetFiles = array_values($worksheetFiles);

        // Prefer workbook sheet order if xl/workbook.xml + xl/_rels/workbook.xml.rels are present
        $orderedSheets = [];
        $workbookXml = $this->xlsxEntryContents($path, 'xl/workbook.xml');
        $relsXml = $this->xlsxEntryContents($path, 'xl/_rels/workbook.xml.rels');
        if (is_string($workbookXml) && is_string($relsXml)) {
            $prevLibxml = libxml_use_internal_errors(true);
            $wb = simplexml_load_string($workbookXml);
            $rels = simplexml_load_string($relsXml);
            libxml_clear_errors();
            libxml_use_internal_errors($prevLibxml);

            if ($wb && $rels) {
                $relMap = [];
                foreach ($rels->xpath('//*[local-name()="Relationship"]') ?: [] as $rel) {
                    $rId = (string) $rel['Id'];
                    $target = ltrim(str_replace('\\', '/', (string) $rel['Target']), '/');
                    if ($target !== '' && ! str_starts_with(strtolower($target), 'xl/')) {
                        $target = 'xl/' . $target;
                    }
                    if ($rId !== '' && $target !== '') {
                        $relMap[$rId] = $target;
                    }
                }

                foreach ($wb->xpath('//*[local-name()="sheet"]') ?: [] as $sheetNode) {
                    $attrs = $sheetNode->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    $rId = isset($attrs['id']) ? (string) $attrs['id'] : '';
                    if ($rId === '') {
                        $strictAttrs = $sheetNode->attributes('http://purl.oclc.org/ooxml/officeDocument/relationships');
                        $rId = isset($strictAttrs['id']) ? (string) $strictAttrs['id'] : '';
                    }
                    if ($rId !== '' && isset($relMap[$rId])) {
                        $orderedSheets[] = $relMap[$rId];
                    }
                }
            }
        }

        if ($orderedSheets !== []) {
            foreach ($worksheetFiles as $wf) {
                $already = false;
                foreach ($orderedSheets as $os) {
                    if (strcasecmp($wf, $os) === 0) {
                        $already = true;
                        break;
                    }
                }
                if (! $already) {
                    $orderedSheets[] = $wf;
                }
            }
            $worksheetFiles = $orderedSheets;
        }

        return [
            'sharedStrings' => $sharedStrings,
            'sheets' => $worksheetFiles,
        ];
    }

    private function xlsxSpreadsheetNamespace(\SimpleXMLElement $xml): ?string
    {
        $candidates = [
            'http://schemas.openxmlformats.org/spreadsheetml/2006/main',
            'http://purl.oclc.org/ooxml/spreadsheetml/main',
        ];
        foreach ($xml->getNamespaces(true) as $namespace) {
            if (in_array($namespace, $candidates, true)) {
                return $namespace;
            }
        }

        return null;
    }

    private function xlsxChildren(\SimpleXMLElement $xml, ?string $namespace = null): \SimpleXMLElement
    {
        if ($namespace === null) {
            $namespace = $this->xlsxSpreadsheetNamespace($xml);
        }

        return $namespace !== null ? $xml->children($namespace) : $xml->children();
    }

    private function xlsxEntryContents(string $path, string $entryName): ?string
    {
        if (class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            if ($zip->open($path) !== true) {
                return null;
            }

            $contents = $zip->getFromName($entryName);
            if (! is_string($contents)) {
                $matchedIdx = $zip->locateName($entryName, \ZipArchive::FL_NOCASE);
                if ($matchedIdx !== false) {
                    $contents = $zip->getFromIndex($matchedIdx);
                }
            }
            $zip->close();

            return is_string($contents) ? $contents : null;
        }

        return $this->xlsxEntryContentsWithoutZipArchive($path, $entryName);
    }

    private function xlsxEntryContentsWithoutZipArchive(string $path, string $entryName): ?string
    {
        $data = @file_get_contents($path);
        if (! is_string($data) || $data === '') {
            return null;
        }

        $eocdOffset = strrpos($data, "PK\x05\x06");
        if ($eocdOffset === false) {
            return null;
        }

        $centralDirectorySize = $this->zipUint32($data, $eocdOffset + 12);
        $centralDirectoryOffset = $this->zipUint32($data, $eocdOffset + 16);
        $offset = $centralDirectoryOffset;
        $end = $centralDirectoryOffset + $centralDirectorySize;
        $targetNormalized = ltrim(str_replace('\\', '/', $entryName), '/');

        while ($offset < $end && substr($data, $offset, 4) === "PK\x01\x02") {
            $flags = $this->zipUint16($data, $offset + 8);
            $method = $this->zipUint16($data, $offset + 10);
            $compressedSize = $this->zipUint32($data, $offset + 20);
            $nameLength = $this->zipUint16($data, $offset + 28);
            $extraLength = $this->zipUint16($data, $offset + 30);
            $commentLength = $this->zipUint16($data, $offset + 32);
            $localHeaderOffset = $this->zipUint32($data, $offset + 42);
            $name = ltrim(str_replace('\\', '/', substr($data, $offset + 46, $nameLength)), '/');

            if (strcasecmp($name, $targetNormalized) === 0) {
                if (($flags & 1) === 1 || substr($data, $localHeaderOffset, 4) !== "PK\x03\x04") {
                    return null;
                }

                $localNameLength = $this->zipUint16($data, $localHeaderOffset + 26);
                $localExtraLength = $this->zipUint16($data, $localHeaderOffset + 28);
                $payloadOffset = $localHeaderOffset + 30 + $localNameLength + $localExtraLength;
                $payload = substr($data, $payloadOffset, $compressedSize);

                if ($method === 0) {
                    return $payload;
                }

                if ($method === 8 && function_exists('gzinflate')) {
                    $inflated = @gzinflate($payload);

                    return is_string($inflated) ? $inflated : null;
                }

                return null;
            }

            $offset += 46 + $nameLength + $extraLength + $commentLength;
        }

        return null;
    }

    private function zipUint16(string $data, int $offset): int
    {
        $value = unpack('v', substr($data, $offset, 2));

        return (int) ($value[1] ?? 0);
    }

    private function zipUint32(string $data, int $offset): int
    {
        $value = unpack('V', substr($data, $offset, 4));

        return (int) ($value[1] ?? 0);
    }

    private function xlsxCellValue(\SimpleXMLElement $cell, array $sharedStrings): string
    {
        $type = (string) $cell['t'];
        $namespace = $this->xlsxSpreadsheetNamespace($cell);
        $cellChildren = $this->xlsxChildren($cell, $namespace);

        $rawV = '';
        if (isset($cellChildren->v)) {
            $rawV = (string) $cellChildren->v;
        } else {
            $vNodes = $cell->xpath('./*[local-name()="v"]') ?: [];
            if ($vNodes !== []) {
                $rawV = (string) $vNodes[0];
            }
        }

        if ($type === 's') {
            return $sharedStrings[(int) $rawV] ?? '';
        }

        if ($type === 'b') {
            return $rawV === '1' ? 'Ya' : 'Tidak';
        }

        if ($type === 'inlineStr') {
            $isNode = $cellChildren->is ?? (($cell->xpath('./*[local-name()="is"]') ?: [])[0] ?? null);
            if (! $isNode) {
                return '';
            }

            $inlineString = $this->xlsxChildren($isNode, $namespace);
            if (isset($inlineString->t)) {
                return (string) $inlineString->t;
            }

            $text = '';
            $runs = isset($inlineString->r) ? $inlineString->r : ($isNode->xpath('./*[local-name()="r"]') ?: []);
            foreach ($runs as $run) {
                $runChildren = $this->xlsxChildren($run, $namespace);
                if (isset($runChildren->t)) {
                    $text .= (string) $runChildren->t;
                } else {
                    $tNodes = $run->xpath('./*[local-name()="t"]') ?: [];
                    $text .= (string) ($tNodes[0] ?? '');
                }
            }

            return $text;
        }

        return $rawV;
    }

    private function xlsxColumnIndex(string $cellReference): int
    {
        if (preg_match('/^([A-Z]+)/i', $cellReference, $matches) !== 1) {
            return 0;
        }

        $letters = strtoupper($matches[1]);
        $index = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - 64);
        }

        return max(0, $index - 1);
    }

    private function denseRowValues(array $values): array
    {
        $max = $values === [] ? -1 : max(array_keys($values));
        $dense = [];

        for ($index = 0; $index <= $max; $index++) {
            $dense[] = $values[$index] ?? '';
        }

        return $dense;
    }

    private function xlsxSharedStringsFromXml(?string $xml): array
    {
        if (! is_string($xml) || $xml === '') {
            return [];
        }

        $prevLibxml = libxml_use_internal_errors(true);
        $shared = simplexml_load_string($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($prevLibxml);
        if (! $shared) {
            return [];
        }

        $namespace = $this->xlsxSpreadsheetNamespace($shared);
        $sharedItems = $this->xlsxChildren($shared, $namespace);
        $siNodes = isset($sharedItems->si) ? $sharedItems->si : ($shared->xpath('//*[local-name()="si"]') ?: []);
        $strings = [];
        foreach ($siNodes as $item) {
            $itemChildren = $this->xlsxChildren($item, $namespace);
            if (isset($itemChildren->t)) {
                $strings[] = trim((string) $itemChildren->t);
                continue;
            }

            $text = '';
            $runs = isset($itemChildren->r) ? $itemChildren->r : ($item->xpath('./*[local-name()="r"]') ?: []);
            foreach ($runs as $run) {
                $runChildren = $this->xlsxChildren($run, $namespace);
                if (isset($runChildren->t)) {
                    $text .= (string) $runChildren->t;
                } else {
                    $tNodes = $run->xpath('./*[local-name()="t"]') ?: [];
                    $text .= (string) ($tNodes[0] ?? '');
                }
            }
            $strings[] = trim($text);
        }

        return $strings;
    }

    private function normalizeHeaders(array $headers): array
    {
        return array_map(static function ($header): string {
            $header = strtolower(trim((string) $header));
            $header = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
            $header = preg_replace('/[^a-z0-9]+/', '_', $header) ?? $header;

            return trim($header, '_');
        }, $headers);
    }

    private function detectCsvDelimiter(array $firstLine): string
    {
        if (count($firstLine) > 1) {
            return ',';
        }

        $raw = (string) ($firstLine[0] ?? '');
        $delimiters = [',', ';', "\t"];
        $bestDelimiter = ',';
        $bestCount = 0;

        foreach ($delimiters as $delimiter) {
            $count = substr_count($raw, $delimiter);
            if ($count > $bestCount) {
                $bestCount = $count;
                $bestDelimiter = $delimiter;
            }
        }

        return $bestDelimiter;
    }

    private function isLikelyLeadHeaderRow(array $normalizedHeaders): bool
    {
        $matches = 0;
        $hasPrimaryField = false;

        foreach ($normalizedHeaders as $h) {
            if ($h === '') {
                continue;
            }
            $isNonStudentName = preg_match('/(?:event|kampus|orang_tua|wali|guru|kepala)/', $h) === 1;
            if (
                ! $isNonStudentName
                && preg_match('/^(?:namasiswa|namalengkap|namapeserta|asalsekolah|nohp|nowa|notelp|notelpon|notlp|nohandphone)$|(?:^|_)(?:nama|name|siswa|peserta|mahasiswa|camaba|sekolah|school|instansi|institusi|wa|whatsapp|telp|telepon|telpon|tlp|hp|handphone|phone|mobile|kontak|contact)(?:_|$)/', $h) === 1
            ) {
                $hasPrimaryField = true;
                $matches++;
                continue;
            }
            if (preg_match('/^(?:no|nomor)$|(?:^|_)(?:kelas|class|prodi|program_studi|jurusan|minat|berminat|kuliah|rencana|email)(?:_|$)/', $h) === 1) {
                $matches++;
            }
        }

        return $hasPrimaryField && $matches >= 2;
    }

    private function firstNonEmptyValue(array $row, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
                return trim((string) $row[$key]);
            }
        }

        return '';
    }

    private function firstMatchingHeaderValue(array $row, array $patterns): string
    {
        foreach ($patterns as $pattern) {
            foreach ($row as $hKey => $hVal) {
                $val = trim((string) $hVal);
                if ($val !== '' && preg_match($pattern, (string) $hKey) === 1) {
                    return $val;
                }
            }
        }

        return '';
    }

    private function normalizeStudentClassAndCheckGrade3(string $rawClass): array
    {
        $clean = trim($rawClass);
        if ($clean === '' || in_array(strtolower($clean), ['-', 'tidak ada', 'none', 'n/a'], true)) {
            return ['', false];
        }

        $lower = strtolower($clean);
        $stripped = preg_replace('/^(?:kelas|kls|class|tingkat)\s*/i', '', $clean) ?? $clean;
        $strippedLower = strtolower(trim($stripped));

        // Deteksi Kelas 3 / XII / 12 (mis. "3", "Kelas 3", "3 SMA", "XII", "XII IPA 1", "12 TKJ")
        $isGrade3 = preg_match('/^(?:3|12|xii)(?:\b|\s|[-_\/]|$)/i', $strippedLower) === 1
            || preg_match('/\b(?:kelas\s*3|kelas\s*12|kelas\s*xii|xii|12)\b/i', $lower) === 1;

        if (preg_match('/^(?:3|12|xii)$/i', $strippedLower) === 1) {
            return ['XII', true];
        }
        if (preg_match('/^(?:2|11|xi)$/i', $strippedLower) === 1) {
            return ['XI', false];
        }
        if (preg_match('/^(?:1|10|x)$/i', $strippedLower) === 1) {
            return ['X', false];
        }

        return [mb_substr(trim($stripped) !== '' ? trim($stripped) : $clean, 0, 30), $isGrade3];
    }

    private function isAffirmativeCollegeInterest(string $value): bool
    {
        $lower = strtolower(trim($value));
        if ($lower === '' || preg_match('/\b(?:tidak|tdk|gak|ga|nggak|enggak|bukan|belum|no|nope|ragu)\b/', $lower) === 1) {
            return false;
        }

        return preg_match('/\b(?:ya|iya|yes|y|berminat|minat|mau|ingin|tertarik|lanjut|melanjutkan|kuliah|siap|tentu|pasti|1|true|202[5-9])\b/', $lower) === 1;
    }

    private function isCollegePlanThisYear(string $value): bool
    {
        $lower = strtolower(trim($value));
        if ($lower === '') {
            return false;
        }
        if (preg_match('/\b(?:tidak|tdk|bukan|belum|tahun depan|kerja dulu|bekerja|wirausaha|menikah|gap\s*year|menunda)\b/', $lower) === 1) {
            return false;
        }

        $currentYear = date('Y');
        $nextYear = (string) ((int) $currentYear + 1);

        return preg_match('/\b(?:tahun ini|sekarang|langsung|secepatnya|segera|ya|iya|kuliah|' . $currentYear . '|' . $nextYear . ')\b/', $lower) === 1;
    }

    private function mapLeadRow(array $headers, array $values): ?array
    {
        $row = [];
        foreach ($headers as $index => $header) {
            if ($header === '') {
                continue;
            }
            $val = trim((string) ($values[$index] ?? ''));
            if (! isset($row[$header]) || $row[$header] === '') {
                $row[$header] = $val;
            }
        }

        $name = $this->firstNonEmptyValue($row, [
            'nama_siswa', 'namasiswa', 'nama_lengkap', 'namalengkap', 'nama_peserta', 'namapeserta', 'nama_calon_mahasiswa',
            'nama_camaba', 'nama_mahasiswa', 'nama', 'student_name', 'full_name', 'name', 'siswa', 'peserta',
        ]);
        if ($name === '') {
            foreach ($row as $hKey => $hVal) {
                if ($hVal !== '' && preg_match('/(?:^|_)(?:nama|student_name|full_name|name)(?:_|$)/', $hKey) === 1 && ! str_contains($hKey, 'sekolah') && ! str_contains($hKey, 'event') && ! str_contains($hKey, 'kampus') && ! str_contains($hKey, 'orang_tua') && ! str_contains($hKey, 'wali')) {
                    $name = $hVal;
                    break;
                }
            }
        }

        $school = $this->firstNonEmptyValue($row, [
            'asal_sekolah', 'asalsekolah', 'sekolah_asal', 'nama_sekolah', 'namasekolah', 'sekolah',
            'school_origin', 'school_name', 'instansi', 'asal_instansi', 'institusi', 'sma_smk',
        ]);
        if ($school === '') {
            foreach ($row as $hKey => $hVal) {
                if ($hVal !== '' && preg_match('/(?:^|_)(?:sekolah|school|instansi|institusi|sma|smk|ma)(?:_|$)/', $hKey) === 1) {
                    $school = $hVal;
                    break;
                }
            }
        }

        $wa = $this->firstNonEmptyValue($row, [
            'no_wa', 'nowa', 'nomor_wa', 'no_whatsapp', 'nomor_whatsapp', 'whatsapp', 'wa',
            'hp', 'no_hp', 'nohp', 'nomor_hp', 'no_handphone', 'nohandphone', 'nomor_handphone', 'handphone',
            'no_telp', 'notelp', 'nomor_telp', 'no_telepon', 'notelepon', 'nomor_telepon', 'no_telpon', 'notelpon', 'nomor_telpon',
            'telp', 'telepon', 'telpon', 'no_tlp', 'notlp', 'nomor_tlp', 'tlp',
            'no_hp_wa', 'no_wa_hp', 'no_telp_wa', 'no_telp_hp', 'telp_wa', 'hp_wa',
            'no_telepon_whatsapp', 'telepon_whatsapp', 'no_telepon_wa',
            'phone', 'phone_number', 'no_phone', 'mobile', 'no_mobile', 'mobile_phone',
            'kontak', 'no_kontak', 'nomor_kontak', 'contact', 'contact_number', 'telepon_wa',
        ]);

        if ($wa === '') {
            foreach ($row as $hKey => $hVal) {
                if ($hVal !== '' && preg_match('/(?:^|_)(?:wa|whatsapp|telp|telepon|telpon|tlp|hp|handphone|phone|mobile|kontak|contact|seluler)(?:_|$)/', $hKey) === 1) {
                    $wa = $hVal;
                    break;
                }
            }
        }

        // Fallback: scan remaining cell values for a valid Indonesian phone number if header was custom/unrecognized
        if ($wa === '') {
            foreach ($values as $rawCell) {
                $candidate = $this->normalizeWhatsappNumber((string) $rawCell);
                if (preg_match('/^628\d{7,12}$/', $candidate) === 1) {
                    $wa = (string) $rawCell;
                    break;
                }
            }
        }

        if (trim($name) === '' || preg_match('/^(?:nama|nama_siswa|nama_lengkap|student_name)$/', strtolower(trim($name))) === 1) {
            return null;
        }

        $email = $this->firstNonEmptyValue($row, ['email', 'e_mail', 'alamat_email', 'email_siswa', 'email_peserta']);

        // Cari kolom tambahan dari Excel mana pun: Kelas, Minat Prodi Kuliah, Berminat Kuliah Tahun Ini, Rencana Melanjutkan Kuliah
        $rawClass = $this->firstNonEmptyValue($row, [
            'kelas', 'class', 'student_class', 'tingkat', 'tingkatan', 'kelas_saat_ini', 'jenjang_kelas',
        ]);
        if ($rawClass === '') {
            $rawClass = $this->firstMatchingHeaderValue($row, [
                '/(?:^|_)(?:kelas|class|tingkat)(?:_|$)/',
            ]);
        }
        [$studentClass, $isGrade3] = $this->normalizeStudentClassAndCheckGrade3($rawClass);

        $participantStatus = $this->firstNonEmptyValue($row, ['status_peserta', 'participant_status', 'status']);
        if ($participantStatus === '' && $studentClass !== '') {
            $participantStatus = 'Siswa';
        }

        $minatProdi = $this->firstNonEmptyValue($row, [
            'minat_prodi_kuliah', 'minat_prodi', 'prodi', 'program_studi', 'prodi_pilihan',
            'pilihan_prodi', 'jurusan_kuliah', 'minat_jurusan', 'jurusan_yang_diminati', 'prodi_yang_diminati',
        ]);
        if ($minatProdi === '') {
            $minatProdi = $this->firstMatchingHeaderValue($row, [
                '/(?:prodi|program_studi)/',
                '/minat.*jurusan|jurusan.*kuliah/',
            ]);
        }
        if (in_array(strtolower($minatProdi), ['-', 'tidak ada', 'belum tahu', 'belum ada', 'tidak', 'none'], true)) {
            $minatProdi = '';
        }

        $berminatKuliahTahunIni = $this->firstNonEmptyValue($row, [
            'berminat_kuliah_tahun_ini', 'minat_kuliah_tahun_ini', 'kuliah_tahun_ini',
            'apakah_berminat_kuliah_tahun_ini', 'berminat_kuliah', 'minat_kuliah',
        ]);
        if ($berminatKuliahTahunIni === '') {
            $berminatKuliahTahunIni = $this->firstMatchingHeaderValue($row, [
                '/(?:minat|berminat|ingin|mau|tertarik).*(?:kuliah|lanjut)/',
                '/kuliah.*tahun_ini/',
            ]);
        }

        $rencanaKuliah = $this->firstNonEmptyValue($row, [
            'rencana_melanjutkan_kuliah', 'rencana_kuliah', 'rencana_setelah_lulus',
            'kapan_kuliah', 'target_kuliah', 'waktu_kuliah', 'tahun_kuliah',
        ]);
        if ($rencanaKuliah === '') {
            $rencanaKuliah = $this->firstMatchingHeaderValue($row, [
                '/rencana.*(?:kuliah|lanjut|melanjutkan|studi|lulus)/',
                '/(?:kapan|target|tahun|waktu).*kuliah/',
            ]);
        }

        $hasCollegeIntentThisYear = $this->isAffirmativeCollegeInterest($berminatKuliahTahunIni);
        $hasCollegePlanThisYear = $this->isCollegePlanThisYear($rencanaKuliah);
        $hasPrioritySignal = $isGrade3 || $hasCollegeIntentThisYear || $hasCollegePlanThisYear;

        $hasAnyClassificationColumn = $studentClass !== ''
            || $minatProdi !== ''
            || $berminatKuliahTahunIni !== ''
            || $rencanaKuliah !== '';

        $prospectStatus = $hasPrioritySignal ? 'priority' : 'nurture';

        $notesParts = [];
        if ($studentClass !== '') {
            $notesParts[] = 'Kelas: ' . $studentClass;
        }
        if ($minatProdi !== '') {
            $notesParts[] = 'Minat Prodi: ' . $minatProdi;
        }
        if ($berminatKuliahTahunIni !== '') {
            $notesParts[] = 'Berminat Kuliah Tahun Ini: ' . $berminatKuliahTahunIni;
        }
        if ($rencanaKuliah !== '') {
            $notesParts[] = 'Rencana Melanjutkan Kuliah: ' . $rencanaKuliah;
        }

        $notes = '';
        if ($hasPrioritySignal) {
            $notes = '[⭐ PROSPEK PRIORITAS (Chat di Awal)]';
        } elseif ($hasAnyClassificationColumn) {
            $notes = '[🕒 FOLLOW UP LANJUTAN (Setelah Prospek Selesai)]';
        }
        if ($notesParts !== []) {
            $notes = trim($notes . ' ' . implode(' | ', $notesParts));
        }

        return [
            'student_name' => trim($name),
            'school_origin' => trim($school),
            'whatsapp' => $this->normalizeWhatsappNumber($wa),
            'email' => trim($email),
            'participant_status' => trim($participantStatus),
            'student_class' => $studentClass,
            'prospect_status' => $prospectStatus,
            'notes' => $notes,
        ];
    }

    private function mapPositionalLeadRow(array $values): ?array
    {
        $cells = array_values(array_map(static fn ($v): string => trim((string) $v), $values));
        $nonEmpty = array_values(array_filter($cells, static fn (string $v): bool => $v !== ''));
        if (count($nonEmpty) < 2) {
            return null;
        }

        // Standard template order: [No, Nama Siswa, Asal Sekolah, No WA] or [Nama Siswa, Asal Sekolah, No WA]
        $offset = (preg_match('/^\d{1,5}$/', $cells[0] ?? '') === 1) ? 1 : 0;
        $name = $cells[$offset] ?? '';
        $school = $cells[$offset + 1] ?? '';
        $wa = $cells[$offset + 2] ?? '';

        if ($wa === '') {
            foreach ($cells as $cVal) {
                $candidate = $this->normalizeWhatsappNumber($cVal);
                if (preg_match('/^628\d{7,12}$/', $candidate) === 1) {
                    $wa = $cVal;
                    break;
                }
            }
        }

        if ($name === '' || preg_match('/^\d+$/', $name) === 1) {
            return null;
        }

        return [
            'student_name' => $name,
            'school_origin' => $school,
            'whatsapp' => $this->normalizeWhatsappNumber($wa),
            'prospect_status' => 'nurture',
        ];
    }

    private function normalizeWhatsappNumber(string $value): string
    {
        $raw = trim($value);
        if ($raw === '') {
            return '';
        }

        // If cell contains multiple numbers separated by '/', ',', ';', or ' atau ', take the first one
        if (preg_match('/[\/,;]|(?:\s+atau\s+)/i', $raw) === 1) {
            $parts = preg_split('/[\/,;]|(?:\s+atau\s+)/i', $raw) ?: [$raw];
            foreach ($parts as $part) {
                $part = trim((string) $part);
                if (preg_match('/\d{7,}/', preg_replace('/\D+/', '', $part) ?? '') === 1) {
                    $raw = $part;
                    break;
                }
            }
        }

        // Expand Excel scientific notation (e.g. "8.123456789E+10" or "6,28123456789E+12")
        if (preg_match('/^[+-]?(\d+)(?:[.,](\d+))?[eE][+]?(\d+)$/', $raw, $m) === 1) {
            $intPart = $m[1];
            $decPart = $m[2] ?? '';
            $exp = (int) $m[3];
            if ($exp >= strlen($decPart)) {
                $raw = $intPart . $decPart . str_repeat('0', $exp - strlen($decPart));
            } else {
                $raw = $intPart . substr($decPart, 0, $exp);
            }
        } elseif (preg_match('/^\d+\.0+$/', $raw) === 1) {
            // Strip trailing ".0" from numeric Excel floats (e.g. "81234567890.0")
            $raw = preg_replace('/\.0+$/', '', $raw) ?? $raw;
        }

        $number = preg_replace('/\D+/', '', $raw) ?? '';

        if ($number === '') {
            return '';
        }

        if (str_starts_with($number, '00')) {
            $number = substr($number, 2);
        }

        // Handle common typo "+62 0812..." -> "620812..." -> "62812..."
        if (str_starts_with($number, '6208')) {
            return '628' . substr($number, 4);
        }

        if (str_starts_with($number, '0')) {
            return '62' . substr($number, 1);
        }

        if (str_starts_with($number, '8')) {
            return '62' . $number;
        }

        return $number;
    }

    private function canManageLead(array $lead): bool
    {
        if (! $this->isCrmAdmin()) {
            return (int) ($lead['agent_id'] ?? 0) === (int) session('crmUser.id');
        }

        $campusScope = $this->currentCrmCampusId();
        if ($campusScope === null) {
            return true;
        }

        return $this->leadCampusId($lead) === $campusScope;
    }

    private function isCrmAdmin(): bool
    {
        return (string) session('crmUser.role') === 'Admin';
    }

    public function isSuperAdmin(): bool
    {
        $eventHubRole = strtolower(trim((string) session('user.role')));
        if (in_array($eventHubRole, ['super admin', 'admin sistem', 'dmer'], true)) {
            return true;
        }

        $crmRole = (string) session('crmUser.role');
        $crmCampus = (int) session('crmUser.campus_id');
        return $crmRole === 'Admin' && $crmCampus === 0;
    }

    public function canRebalanceLeads(): bool
    {
        if (! $this->isCrmAdmin()) {
            return false;
        }

        if (session('isLoggedIn')) {
            $eventHubRole = strtolower(trim((string) preg_replace('/\s+/', ' ', (string) session('user.role'))));

            return in_array($eventHubRole, ['super admin', 'superadmin', 'admin sistem', 'kepala kampus'], true);
        }

        return (int) session('crmUser.campus_id') === 0;
    }

    public function getAvailableCrmPmbPeriods(): array
    {
        $defaultPeriod = \App\Models\SystemSettingModel::getSetting('crm_default_pmb_period', 'September 2025 - September 2026');

        // Default periods: September 2025 - September 2026, plus upcoming & previous
        $periods = [
            'September 2025 - September 2026' => 'September 2025 - September 2026',
            'September 2026 - September 2027' => 'September 2026 - September 2027',
            'September 2024 - September 2025' => 'September 2024 - September 2025',
        ];

        // Ambil klaster tambahan yang dibuat khusus oleh Superadmin di CRM
        $customJson = \App\Models\SystemSettingModel::getSetting('crm_custom_pmb_periods', '');
        if ($customJson !== '') {
            $customs = json_decode($customJson, true);
            if (is_array($customs)) {
                foreach ($customs as $cKey => $cLabel) {
                    if (is_string($cKey) && trim($cKey) !== '') {
                        $periods[$cKey] = $cKey;
                    }
                }
            }
        }

        // Sinkronisasi dengan klaster umum yang pernah dibuat di Sixty School jika ada
        $sharedJson = \App\Models\SystemSettingModel::getSetting('one_campus_custom_pmb_periods', '');
        if ($sharedJson !== '') {
            $shared = json_decode($sharedJson, true);
            if (is_array($shared)) {
                foreach ($shared as $sKey => $sLabel) {
                    if (is_string($sKey) && trim($sKey) !== '' && ! isset($periods[$sKey])) {
                        $periods[$sKey] = $sKey;
                    }
                }
            }
        }

        // Hapus klaster yang telah dihapus oleh Superadmin
        $deletedJson = \App\Models\SystemSettingModel::getSetting('crm_deleted_pmb_periods', '[]');
        $deleted = json_decode($deletedJson, true);
        if (is_array($deleted)) {
            foreach ($deleted as $delKey) {
                if (is_string($delKey) && $delKey !== $defaultPeriod && isset($periods[$delKey])) {
                    unset($periods[$delKey]);
                }
            }
        }

        // Tandai klaster yang sedang menjadi Default Aktif secara dinamis
        foreach ($periods as $pKey => $pLabel) {
            $periods[$pKey] = ($pKey === $defaultPeriod) ? ($pKey . ' (Aktif)') : $pKey;
        }

        return $periods;
    }

    public function storeCrmPmbCluster()
    {
        if (! $this->isSuperAdmin()) {
            return redirect()->to(site_url('crm'))->with('error', 'Hanya Super Admin / Admin Sistem yang berhak membuat klasterisasi PMB baru.');
        }

        $periodName = trim((string) $this->request->getPost('pmb_period_name'));
        $startMonth = trim((string) $this->request->getPost('start_month')) ?: 'September';
        $startYear = (int) $this->request->getPost('start_year');
        $endMonth = trim((string) $this->request->getPost('end_month')) ?: 'September';
        $endYear = (int) $this->request->getPost('end_year');

        if ($periodName === '' && $startYear > 2000 && $endYear > $startYear) {
            $periodName = "{$startMonth} {$startYear} - {$endMonth} {$endYear}";
        }

        if ($periodName === '') {
            return redirect()->to(site_url('crm'))->with('error', 'Nama atau rentang tahun periode klaster PMB baru wajib diisi.');
        }

        // Pulihkan jika klaster ini sebelumnya ada di daftar terhapus
        $deletedJson = \App\Models\SystemSettingModel::getSetting('crm_deleted_pmb_periods', '[]');
        $deleted = json_decode($deletedJson, true);
        if (is_array($deleted) && in_array($periodName, $deleted, true)) {
            $deleted = array_values(array_diff($deleted, [$periodName]));
            \App\Models\SystemSettingModel::setSetting('crm_deleted_pmb_periods', json_encode($deleted));
        }

        $customJson = \App\Models\SystemSettingModel::getSetting('crm_custom_pmb_periods', '');
        $customs = [];
        if ($customJson !== '') {
            $decoded = json_decode($customJson, true);
            if (is_array($decoded)) {
                $customs = $decoded;
            }
        }

        $customs[$periodName] = $periodName . ' (Terbaru)';
        \App\Models\SystemSettingModel::setSetting('crm_custom_pmb_periods', json_encode($customs));

        $setAsDefault = (bool) $this->request->getPost('set_as_default');
        if ($setAsDefault) {
            \App\Models\SystemSettingModel::setSetting('crm_default_pmb_period', $periodName, 'Klaster Masa PMB default untuk CRM Workspace');
        }

        return redirect()->to(site_url('crm?pmb_period=' . urlencode($periodName)))
            ->with('success', 'Klasterisasi Masa PMB CRM baru "' . $periodName . '" berhasil dibuat' . ($setAsDefault ? ' dan dijadikan klaster default aktif.' : ' dan siap digunakan.'));
    }

    public function setDefaultCrmPmbCluster()
    {
        if (! $this->isSuperAdmin()) {
            return redirect()->to(site_url('crm'))->with('error', 'Hanya Super Admin / Admin Sistem yang berhak mengubah klaster default.');
        }

        $period = trim((string) $this->request->getPost('pmb_period'));
        if ($period === '' || $period === 'all') {
            return redirect()->to(site_url('crm'))->with('error', 'Pilih klaster masa PMB yang valid untuk dijadikan default.');
        }

        $deletedJson = \App\Models\SystemSettingModel::getSetting('crm_deleted_pmb_periods', '[]');
        $deleted = json_decode($deletedJson, true);
        if (is_array($deleted) && in_array($period, $deleted, true)) {
            $deleted = array_values(array_diff($deleted, [$period]));
            \App\Models\SystemSettingModel::setSetting('crm_deleted_pmb_periods', json_encode($deleted));
        }

        \App\Models\SystemSettingModel::setSetting('crm_default_pmb_period', $period, 'Klaster Masa PMB default untuk CRM Workspace');

        return redirect()->to(site_url('crm?pmb_period=' . urlencode($period)))
            ->with('success', 'Klaster "' . $period . '" berhasil disetel sebagai klaster default aktif CRM.');
    }

    public function deleteCrmPmbCluster()
    {
        if (! $this->isSuperAdmin()) {
            return redirect()->to(site_url('crm'))->with('error', 'Hanya Super Admin / Admin Sistem yang berhak menghapus klaster PMB.');
        }

        $period = trim((string) $this->request->getPost('pmb_period'));
        if ($period === '' || $period === 'all') {
            return redirect()->to(site_url('crm'))->with('error', 'Pilih klaster masa PMB yang valid untuk dihapus.');
        }

        $defaultPeriod = \App\Models\SystemSettingModel::getSetting('crm_default_pmb_period', 'September 2025 - September 2026');
        if ($defaultPeriod === $period) {
            return redirect()->to(site_url('crm?pmb_period=' . urlencode($period)))
                ->with('error', 'Klaster default berjalan aktif tidak dapat dihapus. Silakan setel klaster lain sebagai default terlebih dahulu.');
        }

        $db = db_connect();
        $leadCount = 0;
        if ($db->tableExists('crm_leads') && $db->fieldExists('pmb_period', 'crm_leads')) {
            $leadCount = (int) $db->table('crm_leads')->where('pmb_period', $period)->countAllResults();
        }

        $targetPeriod = trim((string) $this->request->getPost('target_pmb_period'));
        $availablePeriods = $this->getAvailableCrmPmbPeriods();
        if ($leadCount > 0) {
            if ($targetPeriod === '' || $targetPeriod === 'all' || $targetPeriod === $period || ! isset($availablePeriods[$targetPeriod])) {
                return redirect()->to(site_url('crm?pmb_period=' . urlencode($period)))
                    ->with('error', 'Klaster "' . $period . '" masih memiliki ' . number_format($leadCount, 0, ',', '.') . ' data prospek. Silakan pilih klaster tujuan untuk memindahkan data terlebih dahulu.');
            }
        } elseif ($targetPeriod === '' || $targetPeriod === 'all' || $targetPeriod === $period || ! isset($availablePeriods[$targetPeriod])) {
            $targetPeriod = $defaultPeriod;
        }

        // 1. Hapus dari crm_custom_pmb_periods jika terdaftar
        $customJson = \App\Models\SystemSettingModel::getSetting('crm_custom_pmb_periods', '');
        $customs = $customJson !== '' ? json_decode($customJson, true) : [];
        if (is_array($customs) && isset($customs[$period])) {
            unset($customs[$period]);
            \App\Models\SystemSettingModel::setSetting('crm_custom_pmb_periods', json_encode($customs));
        }

        // 2. Tambahkan ke daftar crm_deleted_pmb_periods sehingga klaster bawaan/bersama juga terhapus dari daftar CRM
        $deletedJson = \App\Models\SystemSettingModel::getSetting('crm_deleted_pmb_periods', '[]');
        $deleted = json_decode($deletedJson, true);
        if (! is_array($deleted)) {
            $deleted = [];
        }
        if (! in_array($period, $deleted, true)) {
            $deleted[] = $period;
            \App\Models\SystemSettingModel::setSetting('crm_deleted_pmb_periods', json_encode(array_values($deleted)));
        }

        // 3. Pindahkan data leads / batch di klaster yang dihapus ke klaster tujuan yang dipilih
        if ($leadCount > 0 && $db->tableExists('crm_leads') && $db->fieldExists('pmb_period', 'crm_leads')) {
            $db->table('crm_leads')
                ->where('pmb_period', $period)
                ->update(['pmb_period' => $targetPeriod]);
        }
        if ($db->tableExists('crm_upload_batches') && $db->fieldExists('pmb_period', 'crm_upload_batches')) {
            $db->table('crm_upload_batches')
                ->where('pmb_period', $period)
                ->update(['pmb_period' => $targetPeriod]);
        }

        $successMsg = $leadCount > 0
            ? 'Klaster Masa PMB CRM "' . $period . '" berhasil dihapus dan ' . number_format($leadCount, 0, ',', '.') . ' data prospek telah dipindahkan ke klaster "' . $targetPeriod . '".'
            : 'Klaster Masa PMB CRM "' . $period . '" berhasil dihapus.';

        return redirect()->to(site_url('crm?pmb_period=' . urlencode($targetPeriod)))
            ->with('success', $successMsg);
    }

    private function requireCrmAdmin(): void
    {
        if (! $this->isCrmAdmin()) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Halaman CRM tidak ditemukan.');
        }
    }

    private function currentCrmCampusId(): ?int
    {
        $campusId = (int) session('crmUser.campus_id');

        return $campusId > 0 ? $campusId : null;
    }

    private function currentEventHubCampus(): ?array
    {
        $campusId = (int) session('user.campus_id');
        if (! session('isLoggedIn') || $campusId <= 0) {
            return null;
        }

        return (new CampusModel())->find($campusId) ?: null;
    }

    private function crmAdminCanUseCampus(int $campusId): bool
    {
        $scope = $this->currentCrmCampusId();

        return $scope === null || $scope === $campusId;
    }

    private function leadCampusId(array $lead): ?int
    {
        $campusId = (int) ($lead['event_campus_id'] ?? $lead['campus_id'] ?? 0);
        if ($campusId > 0) {
            return $campusId;
        }

        $eventId = (int) ($lead['event_id'] ?? 0);
        if ($eventId <= 0) {
            return null;
        }

        $event = (new EventModel())->find($eventId);
        $campusId = (int) ($event['campus_id'] ?? 0);

        return $campusId > 0 ? $campusId : null;
    }

    private function agentCanHandleCampus(array $agent, ?int $campusId): bool
    {
        $agentCampusId = (int) ($agent['campus_id'] ?? 0);

        return $campusId !== null && $agentCampusId === $campusId;
    }

    private function crmLeadsWithCampus(array $ids): array
    {
        return (new CrmLeadModel())
            ->select('crm_leads.*, events.campus_id AS event_campus_id')
            ->join('events', 'events.id = crm_leads.event_id', 'left')
            ->whereIn('crm_leads.id', $ids)
            ->findAll();
    }

    private function crmAgentOptions(?int $campusId = null, bool $agentsOnly = false): array
    {
        $builder = (new CrmUserModel())
            ->select('crm_users.*, campuses.name AS campus_name')
            ->join('campuses', 'campuses.id = crm_users.campus_id', 'left')
            ->where('crm_users.status', 'Active');

        if ($agentsOnly) {
            $builder->where('crm_users.role', 'Agent');
        } else {
            $builder->whereIn('crm_users.role', ['Agent', 'Admin']);
        }

        if ($campusId !== null) {
            $builder->where('crm_users.campus_id', $campusId);
        }

        return $builder
            ->orderBy('campuses.name', 'ASC')
            ->orderBy('crm_users.full_name', 'ASC')
            ->findAll();
    }

    private function crmCampusOptions(?int $campusId = null): array
    {
        $builder = (new CampusModel())->orderBy('name', 'ASC');
        if ($campusId !== null) {
            $builder->where('id', $campusId);
        }

        return $builder->findAll();
    }

    private function notifySystemAdmins(string $message): void
    {
        $admins = (new UserModel())->where('role', 'Admin Sistem')->where('status', 'Aktif')->findAll();
        $notificationModel = new NotificationModel();

        foreach ($admins as $admin) {
            $notificationModel->insert([
                'user_id' => $admin['id'],
                'type' => 'user',
                'message' => $message,
            ]);
        }
    }

    public function exportExcel()
    {
        $isAdmin = $this->isCrmAdmin();
        $currentUserId = (int) session('crmUser.id');
        $currentCrmCampusId = $this->currentCrmCampusId();

        $leadModel = new CrmLeadModel();
        $allowedSorts = ['latest', 'oldest', 'stage_asc', 'stage_desc', 'label_asc', 'label_desc'];
        $sort = trim((string) $this->request->getGet('sort'));
        if (! in_array($sort, $allowedSorts, true)) {
            $sort = 'latest';
        }

        $builder = $leadModel
            ->select('crm_leads.*, crm_users.full_name AS agent_name, crm_upload_batches.batch_code, events.code AS event_code, events.title AS event_title, campuses.name AS campus_name')
            ->join('crm_users', 'crm_users.id = crm_leads.agent_id', 'left')
            ->join('crm_upload_batches', 'crm_upload_batches.id = crm_leads.batch_id', 'left')
            ->join('events', 'events.id = crm_leads.event_id', 'left')
            ->join('campuses', 'campuses.id = events.campus_id', 'left');
        $this->applyLeadSorting($builder, $sort);

        if (! $isAdmin) {
            $builder->where('crm_leads.agent_id', $currentUserId);
        } elseif ($currentCrmCampusId !== null) {
            $builder->where('events.campus_id', $currentCrmCampusId);
        }

        $this->applyLeadFilters($builder);
        $leads = $builder->findAll();

        $leadIds = array_map(static fn (array $l): int => (int) $l['id'], $leads);
        $leadLogsByLeadId = $this->crmLeadLogsByLeadIds($leadIds);

        $rows = [
            [
                'No',
                'Masa PMB',
                'Nama Calon Mahasiswa',
                'Email',
                'Status Peserta',
                'Kelas (Siswa)',
                'Asal Sekolah / Instansi',
                'No. WhatsApp',
                'Prioritas Prospek CRM',
                'Tahap Follow-Up',
                'Label Hasil',
                'Alasan / Keterangan',
                'Event Kegiatan',
                'Kode Event',
                'Kampus',
                'Agent CRM Penanggung Jawab',
                'Kode Batch',
                'Catatan CRM',
                'Jumlah Aktivitas & Bukti Gambar',
                'Tanggal Masuk CRM',
                'Tanggal Terakhir Direspon',
            ],
        ];

        foreach ($leads as $index => $lead) {
            $leadId = (int) $lead['id'];
            $isPriority = ($lead['prospect_status'] ?? '') === 'priority'
                || str_contains((string) ($lead['notes'] ?? ''), 'PROSPEK PRIORITAS');
            $prospectLabel = $isPriority
                ? '⭐ Prioritas (Chat di Awal)'
                : '🕒 Follow-up Lanjutan';

            $logs = $leadLogsByLeadId[$leadId] ?? [];
            $imageCount = 0;
            foreach ($logs as $lg) {
                if (! empty($lg['follow_up_image'])) {
                    $imageCount++;
                }
            }
            $proofSummary = count($logs) . ' aktivitas' . ($imageCount > 0 ? " ({$imageCount} bukti gambar)" : '');

            $rows[] = [
                (string) ($index + 1),
                (string) ($lead['pmb_period'] ?? 'September 2025 - September 2026'),
                (string) ($lead['student_name'] ?? '-'),
                (string) ($lead['email'] ?? '-'),
                (string) ($lead['participant_status'] ?? 'Siswa'),
                (string) ($lead['student_class'] ? ('Kelas ' . $lead['student_class']) : '-'),
                (string) ($lead['school_origin'] ?? '-'),
                (string) ($lead['whatsapp'] ?? '-'),
                $prospectLabel,
                (string) ($lead['stage'] ?? 'Tahap 1'),
                (string) ($lead['label'] ?: '-'),
                (string) ($lead['rejection_reason'] ?: '-'),
                (string) ($lead['event_title'] ?: '-'),
                (string) ($lead['event_code'] ?: '-'),
                (string) ($lead['campus_name'] ?: '-'),
                (string) ($lead['agent_name'] ?: 'Belum Dibagi'),
                (string) ($lead['batch_code'] ?: '-'),
                (string) ($lead['notes'] ?: '-'),
                $proofSummary,
                ! empty($lead['created_at']) ? date('d/m/Y H:i', strtotime((string) $lead['created_at'])) : '-',
                ! empty($lead['responded_at']) ? date('d/m/Y H:i', strtotime((string) $lead['responded_at'])) : '-',
            ];
        }

        $filename = 'Hasil_CRM_' . date('Ymd_His') . '.xlsx';
        $content = $this->xlsxFromRows($rows, 'Hasil CRM');

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Cache-Control', 'max-age=0')
            ->setBody($content);
    }

    private function xlsxFromRows(array $rows, string $sheetName = 'CRM'): string
    {
        if (! class_exists(\ZipArchive::class)) {
            return $this->csvFromRows($rows);
        }

        $sheetRows = [];
        foreach ($rows as $rowIndex => $row) {
            $cells = [];
            foreach (array_values($row) as $columnIndex => $value) {
                $cellReference = $this->xlsxColumnName($columnIndex + 1) . ($rowIndex + 1);
                $cells[] = '<c r="' . $cellReference . '" t="inlineStr"><is><t>' . $this->xmlValue((string) $value) . '</t></is></c>';
            }
            $sheetRows[] = '<row r="' . ($rowIndex + 1) . '">' . implode('', $cells) . '</row>';
        }

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>' . implode('', $sheetRows) . '</sheetData>'
            . '</worksheet>';

        $safeSheetName = $this->xmlValue(substr(preg_replace('/[\\\\\\/?*\\[\\]:]/', ' ', $sheetName) ?: 'CRM', 0, 31));

        $entries = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $safeSheetName . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/worksheets/sheet1.xml' => $sheetXml,
        ];

        $tempDir = defined('WRITEPATH') ? WRITEPATH . 'cache' : sys_get_temp_dir();
        if (! is_dir($tempDir)) {
            $tempDir = sys_get_temp_dir();
        }
        $path = tempnam($tempDir, 'crm-export-');
        if ($path === false) {
            return '';
        }

        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
            @unlink($path);

            return '';
        }

        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();

        $contents = file_get_contents($path);
        @unlink($path);

        return is_string($contents) ? $contents : '';
    }

    private function csvFromRows(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        if (! $handle) {
            return '';
        }

        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }

        rewind($handle);
        $contents = stream_get_contents($handle);
        fclose($handle);

        return is_string($contents) ? $contents : '';
    }

    private function xlsxColumnName(int $index): string
    {
        $name = '';
        while ($index > 0) {
            $index--;
            $name = chr(65 + ($index % 26)) . $name;
            $index = intdiv($index, 26);
        }

        return $name;
    }

    private function xmlValue(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
