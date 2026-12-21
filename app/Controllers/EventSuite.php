<?php

namespace App\Controllers;

use App\Models\CalendarIntegrationModel;
use App\Libraries\GoogleCalendarService;
use App\Libraries\GeminiDocumentService;
use App\Models\CampusModel;
use App\Models\DocumentTemplateModel;
use App\Models\CrmLeadModel;
use App\Models\CrmUploadBatchModel;
use App\Models\CrmUserModel;
use App\Models\EventCategoryModel;
use App\Models\EventChecklistItemModel;
use App\Models\EventChecklistTemplateModel;
use App\Models\EventModel;
use App\Models\EventQuestionnaireModel;
use App\Models\EventQuestionnaireResponseModel;
use App\Models\GoogleCalendarEventModel;
use App\Models\NotificationModel;
use App\Models\OneCampusBannerReportModel;
use App\Models\OneCampusOjtReportModel;
use App\Models\OneCampusSchoolReportModel;
use App\Models\ProposalModel;
use App\Models\ReportModel;
use App\Models\RoleModel;
use App\Models\UserModel;

class EventSuite extends BaseController
{
    private array $eventCodeCache = [];

    public function dashboard(): string
    {
        $data = $this->applicationData();
        $newPicTaskCount = (new NotificationModel())
            ->where('user_id', (int) session('user.id'))
            ->where('type', 'checklist')
            ->where('read_at', null)
            ->countAllResults();
        $dmerDashboard = $this->buildDmerDashboardData();
        $schoolAiInsight = $this->buildSchoolInteractionAiRecommendations();

        return $this->render('pages/dashboard', array_merge([
            'title' => 'Dashboard',
            'active' => 'dashboard',
            'stats' => $data['stats'],
            'events' => $data['events'],
            'activities' => $data['activities'],
            'notifications' => $data['notifications'],
            'newPicTaskCount' => $newPicTaskCount,
            'isAdminSystem' => session('user.role') === 'Admin Sistem',
            'schoolAiInsight' => $schoolAiInsight,
        ], $dmerDashboard));
    }

    private function buildDmerDashboardData(): array
    {
        $allCampuses = (new CampusModel())->orderBy('name', 'ASC')->findAll();
        $rawEventsAll = (new EventModel())
            ->withCreator()
            ->orderBy('event_date', 'ASC')
            ->findAll();
        $rawEvents = array_values(array_filter($rawEventsAll, static function (array $ev): bool {
            return strtolower((string) ($ev['status'] ?? '')) !== 'ditolak';
        }));

        $allSchoolReports = (new OneCampusSchoolReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll();
        $allOjtReports = (new OneCampusOjtReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll();
        $allBannerReports = (new OneCampusBannerReportModel())->withCampus()->orderBy('installed_at', 'DESC')->findAll();

        $availableYears = [date('Y') => true, '2026' => true, '2025' => true];
        foreach ($rawEvents as $ev) {
            $year = substr((string) ($ev['event_date'] ?? ''), 0, 4);
            if (preg_match('/^\d{4}$/', $year) === 1) {
                $availableYears[$year] = true;
            }
        }
        $yearList = array_map('strval', array_keys($availableYears));
        rsort($yearList, SORT_STRING);

        $requestedYear = trim((string) $this->request->getGet('dmer_year'));
        if ($requestedYear === '') {
            $selectedYear = in_array('2026', $yearList, true) ? '2026' : (string) ($yearList[0] ?? date('Y'));
        } elseif ($requestedYear === 'all' || preg_match('/^\d{4}$/', $requestedYear) === 1) {
            $selectedYear = $requestedYear;
        } else {
            $selectedYear = '2026';
        }

        $monthLabels = $this->shortMonthLabels();
        $fullMonthNames = [
            '01' => 'Januari',
            '02' => 'Februari',
            '03' => 'Maret',
            '04' => 'April',
            '05' => 'Mei',
            '06' => 'Juni',
            '07' => 'Juli',
            '08' => 'Agustus',
            '09' => 'September',
            '10' => 'Oktober',
            '11' => 'November',
            '12' => 'Desember',
        ];
        $requestedMonth = trim((string) $this->request->getGet('dmer_month'));
        $selectedMonth = isset($monthLabels[$requestedMonth]) ? $requestedMonth : 'all';

        // Filter events for the selected period
        $filteredEvents = array_values(array_filter($rawEvents, static function (array $ev) use ($selectedYear, $selectedMonth): bool {
            $date = (string) ($ev['event_date'] ?? '');
            if ($selectedYear !== 'all' && substr($date, 0, 4) !== $selectedYear) {
                return false;
            }
            if ($selectedMonth !== 'all' && substr($date, 5, 2) !== $selectedMonth) {
                return false;
            }
            return true;
        }));

        // Filter school reports for the selected period
        $filteredSchoolReports = array_values(array_filter($allSchoolReports, static function (array $row) use ($selectedYear, $selectedMonth): bool {
            $date = (string) ($row['created_at'] ?? '');
            if ($selectedYear !== 'all' && substr($date, 0, 4) !== $selectedYear) {
                return false;
            }
            if ($selectedMonth !== 'all' && substr($date, 5, 2) !== $selectedMonth) {
                return false;
            }
            return true;
        }));

        // Filter banner reports for the selected period
        $filteredBannerReports = array_values(array_filter($allBannerReports, static function (array $row) use ($selectedYear, $selectedMonth): bool {
            $date = (string) (($row['installed_at'] ?? '') !== '' ? $row['installed_at'] : ($row['created_at'] ?? ''));
            if ($selectedYear !== 'all' && substr($date, 0, 4) !== $selectedYear) {
                return false;
            }
            if ($selectedMonth !== 'all' && substr($date, 5, 2) !== $selectedMonth) {
                return false;
            }
            return true;
        }));

        // Filter OJT reports for the selected period
        if ($selectedYear !== 'all' && $selectedMonth !== 'all') {
            $filteredOjtReports = $this->filterOjtReportsActiveInMonth($allOjtReports, $selectedYear, $selectedMonth);
        } elseif ($selectedYear !== 'all') {
            $filteredOjtReports = array_values(array_filter($allOjtReports, function (array $row) use ($selectedYear): bool {
                $startYear = substr((string) ($row['ojt_start_month'] ?? ''), 0, 4);
                $endYear = substr((string) ($row['ojt_end_month'] ?? ''), 0, 4);
                $createdYear = substr((string) ($row['created_at'] ?? ''), 0, 4);
                if ($startYear !== '' && $endYear !== '') {
                    return $startYear <= $selectedYear && $endYear >= $selectedYear;
                }
                return $createdYear === $selectedYear || str_contains((string) ($row['ojt_period'] ?? ''), $selectedYear);
            }));
        } elseif ($selectedMonth !== 'all') {
            $filteredOjtReports = array_values(array_filter($allOjtReports, function (array $row) use ($selectedMonth, $yearList): bool {
                foreach ($yearList as $yr) {
                    if ($this->isOjtReportActiveInMonth($row, $yr . '-' . $selectedMonth)) {
                        return true;
                    }
                }
                return substr((string) ($row['created_at'] ?? ''), 5, 2) === $selectedMonth;
            }));
        } else {
            $filteredOjtReports = $allOjtReports;
        }

        $eventsByCampus = [];
        foreach ($filteredEvents as $ev) {
            $eventsByCampus[(int) ($ev['campus_id'] ?? 0)][] = $ev;
        }

        $schoolCountByCampus = [];
        foreach ($filteredSchoolReports as $row) {
            $cid = (int) ($row['campus_id'] ?? 0);
            $schoolCountByCampus[$cid] = ($schoolCountByCampus[$cid] ?? 0) + 1;
        }

        $ojtCountByCampus = [];
        foreach ($filteredOjtReports as $row) {
            $cid = (int) ($row['campus_id'] ?? 0);
            $ojtCountByCampus[$cid] = ($ojtCountByCampus[$cid] ?? 0) + 1;
        }

        $bannerCountByCampus = [];
        foreach ($filteredBannerReports as $row) {
            $cid = (int) ($row['campus_id'] ?? 0);
            $bannerCountByCampus[$cid] = ($bannerCountByCampus[$cid] ?? 0) + 1;
        }

        $dmerCampuses = [];
        $index = 1;
        foreach ($allCampuses as $campus) {
            $cid = (int) ($campus['id'] ?? 0);
            if ($cid <= 0) {
                continue;
            }
            $campusName = trim((string) preg_replace('/^Kampus\s+/i', '', (string) ($campus['name'] ?? 'Tanpa Kampus')));
            $campusEvents = $eventsByCampus[$cid] ?? [];
            $octhCount = count(array_filter($campusEvents, fn (array $ev): bool => $this->isOpenhouseCategory((string) ($ev['category_name'] ?? $ev['category'] ?? ''))));
            $octeCount = count(array_filter($campusEvents, fn (array $ev): bool => $this->isOneCampusTwoEventCategory((string) ($ev['category_name'] ?? $ev['category'] ?? ''))));

            $dmerCampuses[] = [
                'no' => $index,
                'campus_id' => $cid,
                'kampus' => $campusName !== '' ? $campusName : (string) ($campus['name'] ?? 'Kampus ' . $index),
                'octh' => $octhCount,
                'octe' => $octeCount,
                'octs' => (int) ($schoolCountByCampus[$cid] ?? 0),
                'ocfo' => (int) ($ojtCountByCampus[$cid] ?? 0),
                'ocfs' => (int) ($bannerCountByCampus[$cid] ?? 0),
            ];
            $index++;
        }

        $roleName = (string) session('user.role');
        $normalizedRole = strtolower($this->normalizedRoleName($roleName));
        $canViewAllDmerTabs = in_array($normalizedRole, ['admin sistem', 'super admin', 'admin', 'dmer'], true)
            || $this->isGlobalMarkomCampus();

        $userCampusId = (int) session('user.campus_id');
        if ($userCampusId <= 0 && (int) session('crmUser.campus_id') > 0) {
            $userCampusId = (int) session('crmUser.campus_id');
        }
        if ($userCampusId <= 0 && (int) session('user.id') > 0) {
            $userRow = (new UserModel())->find((int) session('user.id'));
            if ($userRow && (int) ($userRow['campus_id'] ?? 0) > 0) {
                $userCampusId = (int) $userRow['campus_id'];
            }
        }
        if ($userCampusId <= 0 && ! $canViewAllDmerTabs) {
            foreach ($rawEvents as $ev) {
                if ((int) ($ev['created_by'] ?? 0) === (int) session('user.id') && (int) ($ev['campus_id'] ?? 0) > 0) {
                    $userCampusId = (int) $ev['campus_id'];
                    break;
                }
            }
        }

        $defaultCampusNo = $dmerCampuses[0]['no'] ?? 1;
        $userCampusName = $dmerCampuses[0]['kampus'] ?? 'Kampus';
        if ($userCampusId > 0) {
            foreach ($dmerCampuses as $row) {
                if ((int) $row['campus_id'] === $userCampusId) {
                    $defaultCampusNo = (int) $row['no'];
                    $userCampusName = (string) $row['kampus'];
                    break;
                }
            }
        }

        $requestedCampusNo = (int) $this->request->getGet('dmer_campus');
        if ($canViewAllDmerTabs && $requestedCampusNo > 0) {
            foreach ($dmerCampuses as $row) {
                if ((int) $row['no'] === $requestedCampusNo) {
                    $defaultCampusNo = $requestedCampusNo;
                    break;
                }
            }
        }

        if ($selectedYear === 'all' && $selectedMonth === 'all') {
            $periodLabel = 'Semua Periode (Akumulasi Real)';
        } elseif ($selectedYear !== 'all' && $selectedMonth === 'all') {
            $periodLabel = 'Tahun ' . $selectedYear . ' (Semua Bulan)';
        } elseif ($selectedYear === 'all' && $selectedMonth !== 'all') {
            $periodLabel = 'Bulan ' . ($fullMonthNames[$selectedMonth] ?? $selectedMonth) . ' (Semua Tahun)';
        } else {
            $periodLabel = ($fullMonthNames[$selectedMonth] ?? $selectedMonth) . ' ' . $selectedYear;
        }

        return [
            'dmerCampuses' => $dmerCampuses,
            'canViewAllDmerTabs' => $canViewAllDmerTabs,
            'dmerDefaultCampusNo' => $defaultCampusNo,
            'dmerUserCampusName' => $userCampusName,
            'dmerSelectedYear' => $selectedYear,
            'dmerSelectedMonth' => $selectedMonth,
            'dmerYearOptions' => $yearList,
            'dmerMonthOptions' => $fullMonthNames,
            'dmerPeriodLabel' => $periodLabel,
        ];
    }

    private function buildSchoolInteractionAiRecommendations(): array
    {
        $roleName = (string) session('user.role');
        $normRole = strtolower($this->normalizedRoleName($roleName));
        $isSuperAdmin = in_array($normRole, ['admin sistem', 'super admin', 'dmer'], true);

        $campusScope = null;
        $scopedCampusName = null;

        if (! $isSuperAdmin) {
            // Kepala Kampus atau peran berbasis kampus tertentu
            $campusScope = $this->currentOneCampusScope();
            if ($campusScope === null) {
                $campusScope = $this->currentEventCampusScope();
            }
            if ($campusScope === null) {
                $cId = (int) session('user.campus_id');
                if ($cId > 0) {
                    $campusScope = $cId;
                }
            }
        }

        $campuses = (new \App\Models\CampusModel())->findAll();
        if ($campusScope !== null && $campusScope > 0) {
            foreach ($campuses as $c) {
                if ((int) $c['id'] === $campusScope) {
                    $scopedCampusName = $c['name'];
                    break;
                }
            }
        }

        $schoolModel = new \App\Models\OneCampusSchoolReportModel();
        $schools = $schoolModel->withCampus()->orderBy('pmb_count', 'DESC')->findAll();
        $events = (new \App\Models\EventModel())->findAll();

        // Jika Kepala Kampus: saring hanya sekolah dan event milik kampusnya
        if ($campusScope !== null && $campusScope > 0) {
            $schools = array_values(array_filter(
                $schools,
                fn (array $sch): bool => (int) ($sch['campus_id'] ?? 0) === $campusScope
            ));
            $events = array_values(array_filter(
                $events,
                fn (array $ev): bool => (int) ($ev['campus_id'] ?? 0) === $campusScope
            ));
        }

        $totalSchools = count($schools);
        $needsMouUrgently = 0;
        $champions = 0;
        $needsEvaluation = 0;
        $recommendations = [];

        foreach ($schools as $sch) {
            $name = (string) ($sch['school_name'] ?? '');
            if ($name === '') continue;

            $pmbCount = (int) ($sch['pmb_count'] ?? 0);
            $hasMou = (! empty($sch['mou_file'])) || (! empty($sch['mou_drive_link']));
            $campusName = (string) ($sch['campus_name'] ?? 'Semua Kampus');
            $headmaster = (string) ($sch['headmaster_name'] ?? 'Kepala Sekolah');
            $contact = (string) ($sch['contact_name'] ?? ($sch['contact_phone'] ?? 'PIC Sekolah'));

            // Search related events (kunjungan / visit / sosialisasi / edufair di sekolah)
            $visitCount = 0;
            $nameLower = strtolower($name);
            $shortName = trim(preg_replace('/^(sman?|smkn?|mas?|smpn?)\s*\d*\s*/i', '', $nameLower));
            foreach ($events as $ev) {
                $evTitle = strtolower((string) ($ev['title'] ?? ''));
                $evLoc = strtolower((string) ($ev['location'] ?? ''));
                if (
                    str_contains($evTitle, $nameLower) ||
                    str_contains($evLoc, $nameLower) ||
                    ($shortName !== '' && strlen($shortName) > 4 && (str_contains($evTitle, $shortName) || str_contains($evLoc, $shortName)))
                ) {
                    $visitCount++;
                }
            }

            // Hitung Engagement Score (0 - 100)
            $score = min(100, ($pmbCount * 10) + ($visitCount * 15) + ($hasMou ? 30 : 5));

            // Klasifikasi Strategis AI
            if ($pmbCount >= 5 && ! $hasMou) {
                $needsMouUrgently++;
                $priority = 'Tinggi';
                $badgeClass = 'bg-rose-100 text-rose-800 border-rose-300';
                $category = 'Peluang MoU Kunci';
                $categoryKey = 'mou';
                $aiAdvice = "Sekolah ini menyumbang {$pmbCount} mahasiswa baru namun belum memiliki ikatan MoU resmi. Sangat disarankan segera mengajukan draf MoU Beasiswa BJS ke {$headmaster} untuk mengunci kemitraan eksklusif.";
                $actionType = 'mou';
            } elseif ($pmbCount >= 5 && $hasMou) {
                $champions++;
                $priority = 'Sinergi Kuat';
                $badgeClass = 'bg-emerald-100 text-emerald-800 border-emerald-300';
                $category = 'Mitra Unggulan (Champion)';
                $categoryKey = 'champion';
                $aiAdvice = "Kemitraan sangat solid dengan perolehan {$pmbCount} mahasiswa baru dan MoU aktif. Pertahankan hubungan dengan mengundang Guru BK ke gathering kampus atau apresiasi penghargaan.";
                $actionType = 'view';
            } elseif ($visitCount >= 2 && $pmbCount <= 1) {
                $needsEvaluation++;
                $priority = 'Evaluasi';
                $badgeClass = 'bg-amber-100 text-amber-800 border-amber-300';
                $category = 'Evaluasi Sosialisasi';
                $categoryKey = 'eval';
                $aiAdvice = "Telah terlaksana {$visitCount} kegiatan sosialisasi namun konversi PMB masih minim ({$pmbCount} siswa). Rekomendasi: Evaluasi materi presentasi, libatkan testimoni alumni, dan tawarkan beasiswa khusus.";
                $actionType = 'visit';
            } elseif ($hasMou && $visitCount === 0) {
                $priority = 'Aktivasi';
                $badgeClass = 'bg-sky-100 text-sky-800 border-sky-300';
                $category = 'Aktivasi MoU';
                $categoryKey = 'aktivasi';
                $aiAdvice = "MoU telah aktif namun belum ada agenda kunjungan/event tahun ini. Agendakan kunjungan silaturahmi atau workshop teknologi untuk siswa kelas XII.";
                $actionType = 'visit';
            } else {
                $priority = 'Peluang';
                $badgeClass = 'bg-slate-100 text-slate-800 border-slate-300';
                $category = 'Prospek Baru';
                $categoryKey = 'prospek';
                $aiAdvice = "Sekolah berstatus aktif namun belum tersentuh event atau kunjungan. Hubungi kontak PIC ({$contact}) untuk penjadwalan presentasi pengenalan kampus.";
                $actionType = 'view';
            }

            $recommendations[] = [
                'id' => (int) $sch['id'],
                'school_name' => $name,
                'npsn' => (string) ($sch['npsn'] ?? '-'),
                'school_type' => (string) ($sch['school_type'] ?? 'SMA/SMK'),
                'city' => (string) ($sch['city'] ?? '-'),
                'campus_name' => $campusName,
                'pmb_count' => $pmbCount,
                'visit_count' => $visitCount,
                'has_mou' => $hasMou,
                'mou_drive_link' => (string) ($sch['mou_drive_link'] ?? ''),
                'mou_file' => (string) ($sch['mou_file'] ?? ''),
                'headmaster_name' => $headmaster,
                'contact_name' => (string) ($sch['contact_name'] ?? '-'),
                'contact_phone' => (string) ($sch['contact_phone'] ?? '-'),
                'score' => $score,
                'priority' => $priority,
                'badge_class' => $badgeClass,
                'category' => $category,
                'category_key' => $categoryKey,
                'ai_advice' => $aiAdvice,
                'action_type' => $actionType,
            ];
        }

        // Sort: Priority weight first, then score
        usort($recommendations, function ($a, $b) {
            $pOrder = ['Tinggi' => 1, 'Evaluasi' => 2, 'Aktivasi' => 3, 'Sinergi Kuat' => 4, 'Peluang' => 5];
            $diff = ($pOrder[$a['priority']] ?? 99) <=> ($pOrder[$b['priority']] ?? 99);
            if ($diff !== 0) return $diff;
            return $b['score'] <=> $a['score'];
        });

        return [
            'total_schools' => $totalSchools,
            'needs_mou_urgently' => $needsMouUrgently,
            'champions' => $champions,
            'needs_evaluation' => $needsEvaluation,
            'top_recommendations' => array_slice($recommendations, 0, 6),
            'all_recommendations' => $recommendations,
            'is_scoped' => ($campusScope !== null && $campusScope > 0),
            'scoped_campus_name' => $scopedCampusName,
            'scoped_campus_id' => $campusScope,
            'is_super_admin' => $isSuperAdmin,
        ];
    }

    public function crmRecommendationReport(): string
    {
        $roleName = (string) session('user.role');
        $normalizedRole = strtolower($this->normalizedRoleName($roleName));
        $canViewAllCrmCampuses = in_array($normalizedRole, ['admin sistem', 'super admin', 'admin', 'dmer'], true)
            || $this->isGlobalMarkomCampus();

        $userCampusId = (int) session('user.campus_id');
        if ($userCampusId <= 0 && (int) session('crmUser.campus_id') > 0) {
            $userCampusId = (int) session('crmUser.campus_id');
        }
        if ($userCampusId <= 0 && (int) session('user.id') > 0) {
            $userRow = (new UserModel())->find((int) session('user.id'));
            if ($userRow && (int) ($userRow['campus_id'] ?? 0) > 0) {
                $userCampusId = (int) $userRow['campus_id'];
            }
        }

        $userCampusFullName = '';
        if ($userCampusId > 0) {
            $campusRow = (new CampusModel())->find($userCampusId);
            if ($campusRow && ! empty($campusRow['name'])) {
                $userCampusFullName = strtoupper(trim((string) $campusRow['name']));
            }
        }
        if ($userCampusFullName === '' && ! $canViewAllCrmCampuses && (int) session('user.id') > 0) {
            $userEvents = (new EventModel())->withCreator()->orderBy('event_date', 'DESC')->findAll();
            foreach ($userEvents as $ev) {
                if ((int) ($ev['created_by'] ?? 0) === (int) session('user.id') && ! empty($ev['campus_name'])) {
                    $userCampusFullName = strtoupper(trim((string) $ev['campus_name']));
                    break;
                }
            }
        }
        if ($userCampusFullName === '') {
            $userCampusFullName = 'UBSI KAMPUS YOGYAKARTA';
        }

        $requestedCampusParam = trim((string) $this->request->getGet('campus'));
        $requestedPmbPeriod = trim((string) ($this->request->getGet('pmb_period') ?? 'all'));
        if ($requestedPmbPeriod === '') {
            $requestedPmbPeriod = 'all';
        }
        $realtimePayload = (new \App\Services\CrmRealtimeReportService())->getReportData(
            $requestedCampusParam,
            $canViewAllCrmCampuses,
            $userCampusFullName,
            $requestedPmbPeriod
        );

        return $this->render('pages/crm_report', array_merge([
            'title' => 'Laporan & Rekomendasi Hasil CRM',
            'active' => 'crm-report',
            'canViewAllCrmCampuses' => $canViewAllCrmCampuses,
            'userCampusFullName' => $userCampusFullName,
            'requestedCampusParam' => $requestedCampusParam,
        ], $realtimePayload));
    }

    public function crmRealtimeReportData(): \Illuminate\Http\JsonResponse
    {
        $roleName = (string) session('user.role');
        $normalizedRole = strtolower($this->normalizedRoleName($roleName));
        $canViewAllCrmCampuses = in_array($normalizedRole, ['admin sistem', 'super admin', 'admin', 'dmer'], true)
            || $this->isGlobalMarkomCampus();

        $userCampusId = (int) session('user.campus_id');
        if ($userCampusId <= 0 && (int) session('crmUser.campus_id') > 0) {
            $userCampusId = (int) session('crmUser.campus_id');
        }
        $userCampusFullName = '';
        if ($userCampusId > 0) {
            $campusRow = (new CampusModel())->find($userCampusId);
            if ($campusRow && ! empty($campusRow['name'])) {
                $userCampusFullName = strtoupper(trim((string) $campusRow['name']));
            }
        }
        if ($userCampusFullName === '') {
            $userCampusFullName = 'UBSI KAMPUS YOGYAKARTA';
        }

        $requestedCampusParam = trim((string) $this->request->getGet('campus'));
        $requestedPmbPeriod = trim((string) ($this->request->getGet('pmb_period') ?? 'all'));
        if ($requestedPmbPeriod === '') {
            $requestedPmbPeriod = 'all';
        }
        $realtimePayload = (new \App\Services\CrmRealtimeReportService())->getReportData(
            $requestedCampusParam,
            $canViewAllCrmCampuses,
            $userCampusFullName,
            $requestedPmbPeriod
        );

        return response()->json($realtimePayload);
    }

    public function crmReportLeadDetail(int $id): \Illuminate\Http\JsonResponse
    {
        $lead = \Illuminate\Support\Facades\DB::table('crm_leads as l')
            ->leftJoin('events as e', 'l.event_id', '=', 'e.id')
            ->leftJoin('campuses as c', 'e.campus_id', '=', 'c.id')
            ->leftJoin('crm_users as u', 'l.agent_id', '=', 'u.id')
            ->select([
                'l.id', 'l.student_name', 'l.school_origin', 'l.whatsapp', 'l.email',
                'l.stage', 'l.label', 'l.notes', 'l.rejection_reason', 'l.pmb_period',
                'e.code as event_code', 'e.title as event_title', 'e.campus_id as event_campus_id',
                'c.name as campus_name', 'u.full_name as agent_name',
            ])
            ->where('l.id', $id)
            ->first();

        if (! $lead || ! $this->canViewCrmLeadInReport((int) ($lead->event_campus_id ?? 0))) {
            return response()->json(['ok' => false, 'message' => 'Data prospek tidak ditemukan atau akses ditolak.'], 404);
        }

        $messages = [];
        try {
            $msgRows = \Illuminate\Support\Facades\DB::table('crm_chat_messages')
                ->where('lead_id', $id)
                ->orderBy('created_at', 'ASC')
                ->orderBy('id', 'ASC')
                ->limit(100)
                ->get();
            foreach ($msgRows as $m) {
                $createdAt = (string) ($m->created_at ?? '');
                $messages[] = [
                    'id' => (int) ($m->id ?? 0),
                    'sender_type' => (string) ($m->sender_type ?? 'agent'),
                    'message' => (string) ($m->message ?? ''),
                    'created_at' => $createdAt,
                    'formatted_date' => $createdAt !== '' ? date('d M Y, H:i', strtotime($createdAt)) : '',
                ];
            }
        } catch (\Throwable $e) {
            $messages = [];
        }

        $logs = [];
        try {
            $logRows = \Illuminate\Support\Facades\DB::table('crm_lead_logs as lg')
                ->leftJoin('crm_users as u', 'lg.user_id', '=', 'u.id')
                ->select(['lg.id', 'lg.action', 'lg.new_stage', 'lg.new_label', 'lg.summary', 'lg.follow_up_image', 'lg.created_at', 'u.full_name as actor_name'])
                ->where('lg.lead_id', $id)
                ->orderByDesc('lg.created_at')
                ->orderByDesc('lg.id')
                ->limit(20)
                ->get();
            foreach ($logRows as $lg) {
                $createdAt = (string) ($lg->created_at ?? '');
                $relImg = str_replace('\\', '/', trim((string) ($lg->follow_up_image ?? '')));
                $imgExists = false;
                if ($relImg !== '' && str_starts_with($relImg, 'uploads/crm_follow_up/') && ! str_contains($relImg, '..')) {
                    $imgFullPath = WRITEPATH . str_replace('/', DIRECTORY_SEPARATOR, $relImg);
                    $imgExists = is_file($imgFullPath);
                }
                $logs[] = [
                    'id' => (int) ($lg->id ?? 0),
                    'action' => (string) ($lg->action ?? 'update'),
                    'new_stage' => (string) ($lg->new_stage ?? ''),
                    'new_label' => (string) ($lg->new_label ?? ''),
                    'summary' => (string) ($lg->summary ?? ''),
                    'actor_name' => (string) ($lg->actor_name ?: 'Tim CRM'),
                    'has_image_record' => $relImg !== '',
                    'image_url' => ($relImg !== '' && $imgExists) ? site_url('laporan-crm/log-image/' . $lg->id) : null,
                    'formatted_time' => $createdAt !== '' ? date('d M Y, H:i', strtotime($createdAt)) : '-',
                ];
            }
        } catch (\Throwable $e) {
            $logs = [];
        }

        return response()->json([
            'ok' => true,
            'lead' => [
                'id' => (int) $lead->id,
                'student_name' => (string) ($lead->student_name ?: 'Calon Mahasiswa #' . $lead->id),
                'school_origin' => (string) ($lead->school_origin ?: '-'),
                'whatsapp' => (string) ($lead->whatsapp ?: '-'),
                'stage' => (string) ($lead->stage ?: '-'),
                'label' => (string) ($lead->label ?: '-'),
                'notes' => (string) ($lead->notes ?? ''),
                'rejection_reason' => (string) ($lead->rejection_reason ?? ''),
                'pmb_period' => (string) ($lead->pmb_period ?? ''),
                'event_code' => (string) ($lead->event_code ?: '-'),
                'event_title' => (string) ($lead->event_title ?: '-'),
                'campus_name' => (string) ($lead->campus_name ?: '-'),
                'agent_name' => (string) ($lead->agent_name ?: 'Belum diassign'),
            ],
            'messages' => $messages,
            'logs' => $logs,
        ]);
    }

    public function crmReportLogImage(int $id)
    {
        $log = \Illuminate\Support\Facades\DB::table('crm_lead_logs as lg')
            ->leftJoin('crm_leads as l', 'lg.lead_id', '=', 'l.id')
            ->leftJoin('events as e', 'l.event_id', '=', 'e.id')
            ->select(['lg.follow_up_image', 'e.campus_id as event_campus_id'])
            ->where('lg.id', $id)
            ->first();

        if (! $log || empty($log->follow_up_image) || ! $this->canViewCrmLeadInReport((int) ($log->event_campus_id ?? 0))) {
            abort(404);
        }

        $relativePath = str_replace('\\', '/', trim((string) $log->follow_up_image));
        if (! str_starts_with($relativePath, 'uploads/crm_follow_up/') || str_contains($relativePath, '..')) {
            abort(404);
        }

        $root = realpath(WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'crm_follow_up');
        $path = realpath(WRITEPATH . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
        if ($root === false || $path === false || ! is_file($path)) {
            abort(404);
        }

        $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (! str_starts_with($path, $rootPrefix)) {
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

    private function canViewCrmLeadInReport(int $eventCampusId): bool
    {
        $roleName = (string) session('user.role');
        $normalizedRole = strtolower($this->normalizedRoleName($roleName));
        if (in_array($normalizedRole, ['admin sistem', 'super admin', 'admin', 'dmer'], true) || $this->isGlobalMarkomCampus()) {
            return true;
        }

        $userCampusId = (int) session('user.campus_id');
        if ($userCampusId <= 0 && (int) session('crmUser.campus_id') > 0) {
            $userCampusId = (int) session('crmUser.campus_id');
        }

        return $userCampusId > 0 && $userCampusId === $eventCampusId;
    }

    public function taskManager(): string
    {
        $activeTab = $this->request->getGet('tab') === 'selesai' ? 'selesai' : 'berjalan';
        $search = trim((string) $this->request->getGet('q'));
        $search = mb_substr($search, 0, 120);
        $campusScope = $this->currentEventCampusScope();
        $isTaskAdmin = session('user.role') === 'Admin Sistem';
        $checklistModel = new EventChecklistItemModel();
        $tasks = $isTaskAdmin
            ? $checklistModel->allAssignedTasks($campusScope !== null ? $campusScope : null)
            : $checklistModel->allAssignedToUser(
                (int) session('user.id'),
                $campusScope !== null ? $campusScope : null
            );

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $tasks = array_values(array_filter($tasks, static function (array $task) use ($needle): bool {
                $haystack = mb_strtolower(implode(' ', [
                    (string) ($task['event_title'] ?? ''),
                    (string) ($task['event_code'] ?? ''),
                    (string) ($task['name'] ?? ''),
                    (string) ($task['notes'] ?? ''),
                    (string) ($task['pic_name'] ?? ''),
                ]));

                return str_contains($haystack, $needle);
            }));
        }

        $runningTasks = array_values(array_filter(
            $tasks,
            static fn (array $task): bool => ($task['status'] ?? 'pending') !== 'done'
        ));
        $completedTasks = array_values(array_filter(
            $tasks,
            static fn (array $task): bool => ($task['status'] ?? '') === 'done'
        ));
        $taskCounts = [
            'running' => count($runningTasks),
            'completed' => count($completedTasks),
        ];
        $activeTasks = $activeTab === 'selesai' ? $completedTasks : $runningTasks;
        $perPage = 5;
        $totalTasks = count($activeTasks);
        $totalPages = max(1, (int) ceil($totalTasks / $perPage));
        $currentPage = max(1, (int) $this->request->getGet('page'));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;
        $paginatedTasks = array_slice($activeTasks, $offset, $perPage);

        if ($activeTab === 'selesai') {
            $completedTasks = $paginatedTasks;
        } else {
            $runningTasks = $paginatedTasks;
        }

        if ($this->request->getGet('ack') === '1') {
            (new NotificationModel())
                ->where('user_id', (int) session('user.id'))
                ->where('type', 'checklist')
                ->where('read_at', null)
                ->set(['read_at' => date('Y-m-d H:i:s')])
                ->update();
        }

        return $this->render('pages/task_manager', [
            'title' => 'Task Manager',
            'active' => 'task-manager',
            'activeTab' => $activeTab,
            'search' => $search,
            'runningTasks' => $runningTasks,
            'completedTasks' => $completedTasks,
            'taskCounts' => $taskCounts,
            'isTaskAdmin' => $isTaskAdmin,
            'taskPagination' => [
                'current' => $currentPage,
                'perPage' => $perPage,
                'total' => $totalTasks,
                'totalPages' => $totalPages,
                'from' => $totalTasks === 0 ? 0 : $offset + 1,
                'to' => min($offset + $perPage, $totalTasks),
            ],
        ]);
    }

    public function newTask(): string
    {
        return $this->render('pages/task_form', [
            'title' => 'Buat Tugas',
            'active' => 'task-manager',
            'events' => $this->manageableTaskEvents(),
            'users' => (new UserModel())
                ->where('status', 'Aktif')
                ->orderBy('name', 'ASC')
                ->findAll(),
        ]);
    }

    public function storeTask()
    {
        $eventId = (int) $this->request->getPost('event_id');
        $name = trim((string) $this->request->getPost('name'));
        $phase = (string) $this->request->getPost('phase');
        $picUserId = (int) $this->request->getPost('pic_user_id');
        $deadline = trim((string) $this->request->getPost('deadline'));
        $notes = trim((string) $this->request->getPost('notes'));
        $materialDriveLink = trim((string) $this->request->getPost('material_drive_link'));
        $validPhases = ['Pra Event', 'Event', 'Pasca Event'];

        if ($eventId <= 0 || $name === '' || ! in_array($phase, $validPhases, true) || $picUserId <= 0) {
            return redirect()->back()->withInput()->with('error', 'Event, nama tugas, fase, dan penerima tugas wajib diisi.');
        }

        if ($materialDriveLink !== '' && ! $this->isSafeExternalLink($materialDriveLink)) {
            return redirect()->back()->withInput()->with('error', 'Link bahan tugas wajib berupa URL http/https yang valid.');
        }

        $event = (new EventModel())->find($eventId);
        if (! $event || ! $this->canManageEventChecklist($event)) {
            return redirect()->to(site_url('task-manager'))->with('error', 'Event tidak ditemukan atau Anda tidak memiliki izin membuat tugas untuk event ini.');
        }

        $user = (new UserModel())
            ->where('status', 'Aktif')
            ->where('id', $picUserId)
            ->first();
        if (! $user) {
            return redirect()->back()->withInput()->with('error', 'User penerima tugas tidak valid atau belum aktif.');
        }

        $itemId = (new EventChecklistItemModel())->insert([
            'event_id' => $event['id'],
            'template_id' => null,
            'name' => $name,
            'phase' => $phase,
            'pic_user_id' => $picUserId,
            'is_assigned' => 1,
            'assigned_at' => date('Y-m-d H:i:s'),
            'deadline' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $deadline) === 1 ? $deadline : null,
            'status' => 'pending',
            'notes' => $notes !== '' ? $notes : null,
            'material_drive_link' => $materialDriveLink !== '' ? $materialDriveLink : null,
        ], true);

        if (! $itemId) {
            return redirect()->back()->withInput()->with('error', 'Tugas belum berhasil disimpan. Coba periksa data tugas.');
        }

        (new NotificationModel())->insert([
            'user_id' => $picUserId,
            'type' => 'checklist',
            'message' => $name . ' ditugaskan untuk event ' . $event['title'] . '.',
        ]);

        $this->updateEventProgressFromChecklist((int) $event['id']);

        return redirect()->to(site_url('task-manager'))->with('success', 'Tugas berhasil dibuat dan dikirim ke ' . $user['name'] . '.');
    }

    public function events(): string
    {
        $data = $this->applicationData();
        $eventFilters = $this->selectedEventFilters();
        $eventState = $this->eventState($data['events'], $eventFilters);

        return $this->render('pages/events', [
            'title' => 'Event',
            'active' => 'events',
            'events' => $eventState['events'],
            'eventPagination' => $eventState['pagination'],
            'eventFilters' => $eventFilters,
            'categories' => $data['categories'],
            'isAdminSystem' => session('user.role') === 'Admin Sistem',
        ]);
    }

    public function exportEvents()
    {
        if (session('user.role') !== 'Admin Sistem') {
            return redirect()->to(site_url('events'))->with('error', 'Hanya Admin Sistem yang dapat download data event.');
        }

        $data = $this->applicationData();
        $events = array_values(array_filter($data['events'], static function (array $event): bool {
            return in_array((string) ($event['status'] ?? ''), ['disetujui', 'selesai'], true);
        }));

        usort($events, static function (array $first, array $second): int {
            return strcmp((string) ($second['date'] ?? ''), (string) ($first['date'] ?? ''));
        });

        $filename = 'daftar-event-disetujui-selesai-' . date('Ymd-His') . '.xls';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($this->eventsExcelHtml($events));
    }

    public function downloadEventImportTemplate()
    {
        if (session('user.role') !== 'Admin Sistem') {
            return redirect()->to(site_url('events'))->with('error', 'Hanya Admin Sistem yang dapat download template import event.');
        }

        $campus = (new CampusModel())->orderBy('id', 'ASC')->first();
        $category = (new EventCategoryModel())->orderBy('name', 'ASC')->first();
        $user = (new UserModel())->where('status', 'Aktif')->orderBy('id', 'ASC')->first();
        $currentUserId = (int) session('user.id');
        $rows = [
            array_keys($this->eventImportColumns()),
            [
                '',
                'Seminar Contoh Upload Event',
                (string) ($category['name'] ?? 'Seminar'),
                (string) ($campus['name'] ?? 'Kampus Jakarta'),
                '2026-06-15',
                '',
                '09:00',
                'Aula Kampus',
                'disetujui',
                (string) ($user['id'] ?? $currentUserId),
                '120',
                '5000000',
                '75',
                'Contoh baris template import event.',
                (string) $currentUserId,
                date('Y-m-d H:i:s'),
                '',
            ],
        ];

        $filename = 'template-import-event.xlsx';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($this->xlsxFromRows($rows));
    }

    public function importEvents()
    {
        if (session('user.role') !== 'Admin Sistem') {
            return redirect()->to(site_url('events'))->with('error', 'Hanya Admin Sistem yang dapat upload data event.');
        }

        $file = $this->request->getFile('event_file');
        if (! $file || ! $file->isValid()) {
            return redirect()->to(site_url('events'))->with('error', 'File rekap event belum dipilih.');
        }

        $extension = strtolower($file->getClientExtension() ?: pathinfo($file->getClientName(), PATHINFO_EXTENSION));
        if (! in_array($extension, ['csv', 'xlsx'], true)) {
            return redirect()->to(site_url('events'))->with('error', 'Format file harus Excel .xlsx atau CSV.');
        }

        try {
            $rows = $extension === 'xlsx'
                ? $this->readEventXlsxRows($file->getTempName())
                : $this->readEventCsvRows($file->getTempName());
        } catch (\Throwable $error) {
            log_message('error', 'Gagal membaca file import event: ' . $error->getMessage());

            return redirect()->to(site_url('events'))->with('error', 'File Excel tidak bisa dibaca. Pastikan format file .xlsx valid dan gunakan template terbaru.');
        }

        if ($rows === []) {
            return redirect()->to(site_url('events'))->with('error', 'File tidak berisi data event yang bisa dibaca.');
        }

        $prepared = $this->prepareEventImportRows($rows);
        if ($prepared['errors'] !== []) {
            return redirect()
                ->to(site_url('events'))
                ->with('error', 'Import dibatalkan. ' . implode(' ', array_slice($prepared['errors'], 0, 8)));
        }

        $eventModel = new EventModel();
        $eventModel->skipValidation(true);
        $proposalModel = new ProposalModel();
        $db = db_connect();
        $inserted = 0;
        $db->transStart();

        foreach ($prepared['rows'] as $payload) {
            $eventId = (int) $eventModel->insert($payload, true);
            $proposalModel->insert([
                'code' => $this->nextCode('PRP', 'proposals'),
                'event_id' => $eventId,
                'status' => $this->proposalStatusForEventStatus((string) $payload['status']),
                'content' => 'Proposal otomatis dibuat dari import data event.',
            ]);
            $this->ensureEventChecklist($eventId, (int) $payload['created_by']);
            if ((string) $payload['status'] === 'selesai') {
                $this->ensureReportRecord($eventId);
            }
            $inserted++;
        }

        $db->transComplete();
        if (! $db->transStatus()) {
            return redirect()->to(site_url('events'))->with('error', 'Import event gagal disimpan ke database.');
        }

        return redirect()->to(site_url('events'))->with('success', $inserted . ' event berhasil diimport ke database.');
    }

    public function newEvent(): string
    {
        $data = $this->applicationData();
        $eventDefaults = [];
        $campusScope = $this->currentEventCampusScope();
        if ($campusScope !== null && $campusScope > 0) {
            $eventDefaults['campus_id'] = $campusScope;
        }

        return $this->render('pages/event_form', [
            'title' => 'Buat Event',
            'active' => 'events',
            'categories' => $data['categoryOptions'],
            'users' => $data['users'],
            'campuses' => $data['campuses'],
            'event' => $eventDefaults,
        ]);
    }

    public function storeEvent()
    {
        $rules = [
            'title' => 'required|min_length[5]|max_length[180]',
            'category' => 'required|max_length[80]',
            'campus_id' => 'required|is_natural_no_zero',
            'event_date' => 'required|valid_date',
            'event_end_date' => 'permit_empty|valid_date',
            'event_time' => 'required',
            'location' => 'required|max_length[180]',
            'description' => 'permit_empty|max_length[3000]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $campusId = (int) $this->request->getPost('campus_id');
        $campus = (new CampusModel())->find($campusId);
        if (! $campus) {
            return redirect()->back()->withInput()->with('error', 'Kampus pelaksana tidak valid. Pilih kampus dari daftar yang tersedia.');
        }

        if (! $this->canUseEventCampus($campusId)) {
            return redirect()->back()->withInput()->with('error', 'Anda hanya dapat membuat event untuk kampus pelaksana sendiri.');
        }

        $category = $this->normalizedCategoryName((string) $this->request->getPost('category'));
        if (! (new EventCategoryModel())->where('name', $category)->first()) {
            return redirect()->back()->withInput()->with('error', 'Kategori event tidak valid. Pilih kategori dari daftar yang dibuat admin.');
        }

        $eventDateRange = $this->eventDateRangeInput();
        if ($eventDateRange['error'] !== '') {
            return redirect()->back()->withInput()->with('error', $eventDateRange['error']);
        }

        $eventModel = new EventModel();
        $code = $this->nextCode('EVT', 'events');
        $userId = (int) session('user.id');
        $submitAction = (string) $this->request->getPost('submit_action');
        $status = $submitAction === 'submit' ? 'diajukan' : 'draft';

        $eventId = $eventModel->insert([
            'code' => $code,
            'title' => $this->request->getPost('title'),
            'category' => $category,
            'campus_id' => $campusId,
            'event_date' => $eventDateRange['start'],
            'event_end_date' => $eventDateRange['end'],
            'event_time' => $this->request->getPost('event_time'),
            'location' => $this->request->getPost('location'),
            'status' => $status,
            'created_by' => $userId,
            'participants_count' => (int) $this->request->getPost('participants_count'),
            'budget' => (float) $this->request->getPost('budget'),
            'progress' => $status === 'diajukan' ? 40 : 20,
            'description' => $this->request->getPost('description'),
        ], true);

        (new ProposalModel())->insert([
            'code' => $this->nextCode('PRP', 'proposals'),
            'event_id' => $eventId,
            'status' => $status === 'diajukan' ? 'review admin' : 'draft',
            'content' => 'Proposal otomatis dibuat dari data event.',
        ]);

        $this->ensureEventChecklist((int) $eventId, $userId);
        $calendarSync = $this->syncNewEventToGoogleCalendar((int) $eventId, $userId);
        $this->notifyAdmins($code . ' menunggu approval admin.');

        $message = 'Event berhasil disimpan.';
        if ($calendarSync['status'] === 'synced') {
            $message .= ' Event otomatis masuk ke Google Calendar.';
        } elseif ($calendarSync['status'] === 'pending_connect') {
            $message .= ' Google Calendar belum terhubung, sync otomatis menunggu koneksi.';
        } else {
            $message .= ' Sync Google Calendar otomatis belum berhasil: ' . $calendarSync['message'];
        }

        return redirect()->to(site_url('events/' . $code))->with('success', $message);
    }

    public function editEvent(string $code)
    {
        $event = (new EventModel())->where('code', $code)->first();

        if (! $event) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Event tidak ditemukan.');
        }

        if (! $this->canViewEvent($event)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Event tidak ditemukan.');
        }

        if (! $this->canManageEventChecklist($event)) {
            return redirect()->to(site_url('events/' . $code))->with('error', 'Hanya Admin Sistem atau pembuat event yang dapat mengubah event.');
        }

        $data = $this->applicationData();

        return $this->render('pages/event_form', [
            'title' => 'Update Event',
            'active' => 'events',
            'categories' => $data['categoryOptions'],
            'users' => $data['users'],
            'campuses' => $data['campuses'],
            'event' => $event,
            'formMode' => 'edit',
            'formAction' => site_url('events/' . $code . '/update'),
        ]);
    }

    public function updateEvent(string $code)
    {
        $eventModel = new EventModel();
        $event = $eventModel->where('code', $code)->first();

        if (! $event) {
            return redirect()->to(site_url('events'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canViewEvent($event)) {
            return redirect()->to(site_url('events'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canManageEventChecklist($event)) {
            return redirect()->to(site_url('events/' . $code))->with('error', 'Hanya Admin Sistem atau pembuat event yang dapat mengubah event.');
        }

        $rules = [
            'title' => 'required|min_length[5]|max_length[180]',
            'category' => 'required|max_length[80]',
            'campus_id' => 'required|is_natural_no_zero',
            'event_date' => 'required|valid_date',
            'event_end_date' => 'permit_empty|valid_date',
            'event_time' => 'required',
            'location' => 'required|max_length[180]',
            'description' => 'permit_empty|max_length[3000]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $campusId = (int) $this->request->getPost('campus_id');
        if (! (new CampusModel())->find($campusId)) {
            return redirect()->back()->withInput()->with('error', 'Kampus pelaksana tidak valid. Pilih kampus dari daftar yang tersedia.');
        }

        if (! $this->canUseEventCampus($campusId)) {
            return redirect()->back()->withInput()->with('error', 'Anda hanya dapat menyimpan event untuk kampus pelaksana sendiri.');
        }

        $category = $this->normalizedCategoryName((string) $this->request->getPost('category'));
        if (! (new EventCategoryModel())->where('name', $category)->first()) {
            return redirect()->back()->withInput()->with('error', 'Kategori event tidak valid. Pilih kategori dari daftar yang dibuat admin.');
        }

        $eventDateRange = $this->eventDateRangeInput();
        if ($eventDateRange['error'] !== '') {
            return redirect()->back()->withInput()->with('error', $eventDateRange['error']);
        }

        $updates = [
            'title' => $this->request->getPost('title'),
            'category' => $category,
            'campus_id' => $campusId,
            'event_date' => $eventDateRange['start'],
            'event_end_date' => $eventDateRange['end'],
            'event_time' => $this->request->getPost('event_time'),
            'location' => $this->request->getPost('location'),
            'participants_count' => (int) $this->request->getPost('participants_count'),
            'budget' => (float) $this->request->getPost('budget'),
            'description' => $this->request->getPost('description'),
        ];

        $submitAction = (string) $this->request->getPost('submit_action');
        if ($submitAction === 'submit' && in_array(($event['status'] ?? ''), ['draft', 'ditolak'], true)) {
            $updates['status'] = 'diajukan';
            $updates['progress'] = max((int) ($event['progress'] ?? 0), 40);
            $updates['rejected_reason'] = null;
        }

        $eventModel->update($event['id'], $updates);
        $calendarSync = $this->syncNewEventToGoogleCalendar((int) $event['id'], (int) session('user.id'));

        if (($updates['status'] ?? null) === 'diajukan') {
            $proposal = (new ProposalModel())->where('event_id', $event['id'])->first();
            if ($proposal) {
                (new ProposalModel())->update($proposal['id'], ['status' => 'review admin']);
            }

            $this->notifyAdmins($event['code'] . ' menunggu approval admin.');
        }

        $message = 'Event berhasil diperbarui.';
        if ($calendarSync['status'] === 'synced') {
            $message .= ' Google Calendar ikut diperbarui.';
        } elseif ($calendarSync['status'] === 'pending_connect') {
            $message .= ' Google Calendar belum terhubung, sync menunggu koneksi.';
        } else {
            $message .= ' Sync Google Calendar belum berhasil: ' . $calendarSync['message'];
        }

        return redirect()->to(site_url('events/' . $code))->with('success', $message);
    }

    public function eventDetail(string $code): string
    {
        $this->completePastApprovedEvents();
        $event = (new EventModel())->findByCode($code);

        if (! $event) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Event tidak ditemukan.');
        }

        if (! $this->canViewEvent($event)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Event tidak ditemukan.');
        }

        $this->ensureEventChecklist((int) $event['id'], (int) $event['created_by']);
        $checklistItems = (new EventChecklistItemModel())->forEvent((int) $event['id']);
        $checklistDocumentUploads = $this->checklistDocumentUploads($checklistItems);
        $this->syncChecklistUploadsToDocumentRecords((int) $event['id'], $checklistDocumentUploads);
        $this->updateEventProgressFromChecklist((int) $event['id']);
        $event = (new EventModel())->findByCode($code) ?: $event;
        $normalizedEvent = $this->normalizeEvent($event);
        $canUploadReportDocument = $this->canSubmitPostEventDocuments($normalizedEvent);
        $report = $canUploadReportDocument
            ? $this->normalizeReport($this->ensureCompletedEventReport((int) $event['id']))
            : $this->documentByEvent(new ReportModel(), (int) $event['id']);
        $questionnaire = $this->ensureEventQuestionnaire($normalizedEvent);
        $questionnaireResponses = (new EventQuestionnaireResponseModel())
            ->where('event_id', (int) $event['id'])
            ->orderBy('submitted_at', 'DESC')
            ->findAll();

        return $this->render('pages/event_detail', [
            'title' => $event['title'],
            'active' => 'events',
            'event' => $normalizedEvent,
            'proposal' => $this->documentByEvent(new ProposalModel(), (int) $event['id']),
            'report' => $report,
            'checklistDocumentUploads' => $checklistDocumentUploads,
            'checklistGroups' => $this->groupChecklistItems($checklistItems),
            'checklistSummary' => $this->checklistSummary($checklistItems),
            'checklistUsers' => (new UserModel())->orderBy('name', 'ASC')->findAll(),
            'canManageChecklist' => $this->canManageEventChecklist($event),
            'canSubmitDraftEvent' => ($event['status'] ?? '') === 'draft' && $this->canManageEventChecklist($event),
            'canReportChecklist' => $this->canReportAnyChecklist($checklistItems),
            'canUploadReportDocument' => $canUploadReportDocument,
            'calendarIntegration' => (new CalendarIntegrationModel())->where('event_id', $event['id'])->where('provider', 'google_calendar')->first(),
            'googleCalendar' => (new GoogleCalendarService())->tokenStatus((int) session('user.id')),
            'questionnaire' => $questionnaire,
            'questionnaireResponses' => $questionnaireResponses,
        ]);
    }

    private function ensureEventQuestionnaire(array $event): array
    {
        $eventId = (int) ($event['db_id'] ?? $event['id'] ?? 0);
        $eventCode = (string) ($event['code'] ?? $event['id'] ?? '');
        $model = new EventQuestionnaireModel();
        $row = $model->where('event_id', $eventId)->first();

        $defaultQuestions = [
            [
                'id' => 'q_minat_prodi',
                'label' => 'Program Studi / Jurusan yang Diminati di UBSI',
                'type' => 'select',
                'required' => true,
                'placeholder' => 'Pilih program studi minat Anda',
                'options' => [
                    'Sistem Informasi',
                    'Teknologi Informasi',
                    'Rekayasa Perangkat Lunak',
                    'Ilmu Komunikasi',
                    'Manajemen',
                    'Akuntansi',
                    'Belum Menentukan / Ingin Konsultasi',
                ],
            ],
            [
                'id' => 'q_rencana_kuliah',
                'label' => 'Rencana Melanjutkan Kuliah Setelah Lulus',
                'type' => 'radio',
                'required' => true,
                'placeholder' => '',
                'options' => [
                    'Ya, Tahun Ini / Gelombang Terdekat',
                    'Ya, Masih Mencari Informasi Beasiswa / Biaya',
                    'Kuliah Sambil Kerja (Kelas Karyawan)',
                    'Masih Dipertimbangkan Bersama Orang Tua',
                ],
            ],
            [
                'id' => 'q_kesan_pertanyaan',
                'label' => 'Pertanyaan atau Kesan & Pesan Mengikuti Event Ini',
                'type' => 'textarea',
                'required' => false,
                'placeholder' => 'Tuliskan kesan, pesan, atau hal yang ingin ditanyakan kepada tim PMB...',
                'options' => [],
            ],
        ];

        if (! $row) {
            $insertData = [
                'event_id' => $eventId,
                'event_code' => $eventCode,
                'title' => 'Form Kuesioner & Presensi Peserta - ' . (string) ($event['title'] ?? $eventCode),
                'description' => 'Silakan lengkapi data diri dan pertanyaan kuesioner kegiatan di bawah ini.',
                'is_active' => 1,
                'questions_json' => json_encode($defaultQuestions, JSON_UNESCAPED_UNICODE),
                'crm_batch_id' => null,
                'created_by' => is_numeric($event['created_by'] ?? null) ? (int) $event['created_by'] : ((int) session('user.id') ?: 1),
            ];
            $id = $model->insert($insertData, true);
            $row = $model->find($id) ?: array_merge(['id' => $id], $insertData);
        }

        $questions = json_decode((string) ($row['questions_json'] ?? '[]'), true);
        if (! is_array($questions)) {
            $questions = $defaultQuestions;
        }

        $row['questions'] = array_values($questions);

        return $row;
    }

    public function saveEventQuestionnaire(string $code)
    {
        $event = (new EventModel())->findByCode($code);
        if (! $event || ! $this->canViewEvent($event)) {
            return redirect()->to(site_url('events'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canManageEventChecklist($event)) {
            return redirect()->to(site_url('events/' . $code))->with('error', 'Hanya Admin Sistem atau pembuat event yang dapat mengubah form kuesioner.');
        }

        $questionnaire = $this->ensureEventQuestionnaire($this->normalizeEvent($event));
        $title = trim((string) $this->request->getPost('title'));
        $description = trim((string) $this->request->getPost('description'));
        $isActive = (int) ($this->request->getPost('is_active') ? 1 : 0);
        $rawQuestionsJson = (string) $this->request->getPost('questions_json');

        if ($title === '') {
            $title = 'Form Kuesioner & Daftar Hadir - ' . (string) $event['title'];
        }

        $decoded = json_decode($rawQuestionsJson, true);
        $cleanQuestions = [];
        if (is_array($decoded)) {
            foreach (array_values($decoded) as $idx => $q) {
                if (! is_array($q)) {
                    continue;
                }
                $label = trim((string) ($q['label'] ?? ''));
                if ($label === '') {
                    continue;
                }
                $type = strtolower(trim((string) ($q['type'] ?? 'text')));
                if (! in_array($type, ['text', 'textarea', 'select', 'radio', 'checkbox'], true)) {
                    $type = 'text';
                }
                $rawOptions = $q['options'] ?? [];
                if (is_string($rawOptions)) {
                    $rawOptions = preg_split('/\r\n|\r|\n|,/', $rawOptions) ?: [];
                }
                $options = [];
                if (is_array($rawOptions)) {
                    foreach ($rawOptions as $opt) {
                        $optStr = trim((string) $opt);
                        if ($optStr !== '') {
                            $options[] = $optStr;
                        }
                    }
                }
                $cleanQuestions[] = [
                    'id' => ! empty($q['id']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $q['id']) : ('q_custom_' . ($idx + 1)),
                    'label' => mb_substr($label, 0, 240),
                    'type' => $type,
                    'required' => ! empty($q['required']),
                    'placeholder' => mb_substr(trim((string) ($q['placeholder'] ?? '')), 0, 180),
                    'options' => $options,
                ];
            }
        }

        (new EventQuestionnaireModel())->update((int) $questionnaire['id'], [
            'title' => mb_substr($title, 0, 200),
            'description' => mb_substr($description, 0, 1500),
            'is_active' => $isActive,
            'questions_json' => json_encode($cleanQuestions, JSON_UNESCAPED_UNICODE),
        ]);

        return redirect()->to(site_url('events/' . $code) . '#event-questionnaire-section')
            ->with('success', 'Form Kuesioner Event, Link Responden & QR Code berhasil disimpan dan siap dibagikan.');
    }

    public function publicQuestionnaire(string $code)
    {
        $event = (new EventModel())->findByCode($code);
        if (! $event) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Form Kuesioner Event tidak ditemukan.');
        }

        $normalizedEvent = $this->normalizeEvent($event);
        $questionnaire = $this->ensureEventQuestionnaire($normalizedEvent);

        return view('pages/public_questionnaire', [
            'title' => $questionnaire['title'] ?? ('Kuesioner - ' . $normalizedEvent['title']),
            'event' => $normalizedEvent,
            'questionnaire' => $questionnaire,
            'submitted' => (string) $this->request->getGet('submitted') === '1',
        ]);
    }

    public function submitPublicQuestionnaire(string $code)
    {
        $event = (new EventModel())->findByCode($code);
        if (! $event) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Form Kuesioner Event tidak ditemukan.');
        }

        $normalizedEvent = $this->normalizeEvent($event);
        $questionnaire = $this->ensureEventQuestionnaire($normalizedEvent);

        if ((int) ($questionnaire['is_active'] ?? 1) !== 1) {
            return redirect()->back()->withInput()->with('error', 'Mohon maaf, pengisian kuesioner untuk event ini sedang ditutup.');
        }

        $studentName = trim((string) $this->request->getPost('student_name'));
        $email = trim((string) $this->request->getPost('email'));
        $schoolOrigin = trim((string) $this->request->getPost('school_origin'));
        $rawWhatsapp = trim((string) $this->request->getPost('whatsapp'));
        $whatsapp = $this->normalizeQuestionnaireWhatsapp($rawWhatsapp);

        $participantStatus = trim((string) $this->request->getPost('participant_status'));
        if (! in_array($participantStatus, ['Siswa', 'Umum', 'Guru'], true)) {
            $participantStatus = 'Siswa';
        }
        $studentClass = trim((string) $this->request->getPost('student_class'));

        if ($studentName === '' || $schoolOrigin === '' || $whatsapp === '' || $email === '') {
            return redirect()->back()->withInput()->with('error', 'Nama Lengkap, Email Aktif, Asal Sekolah, dan Nomor WhatsApp wajib diisi.');
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect()->back()->withInput()->with('error', 'Format alamat email tidak valid.');
        }

        if ($participantStatus === 'Siswa') {
            if (! in_array($studentClass, ['X', 'XI', 'XII'], true)) {
                return redirect()->back()->withInput()->with('error', 'Untuk status peserta Siswa, mohon pilih kelas (X, XI, atau XII).');
            }
        } else {
            $studentClass = null;
        }

        $questions = is_array($questionnaire['questions'] ?? null) ? $questionnaire['questions'] : [];
        $submittedAnswers = $this->request->getPost('custom_answers') ?: $this->request->getPost('answers');
        $submittedAnswers = is_array($submittedAnswers) ? $submittedAnswers : [];

        $savedAnswers = [];
        $notesParts = [];

        foreach ($questions as $idx => $q) {
            $qId = (string) ($q['id'] ?? ('q_' . ($idx + 1)));
            $qLabel = (string) ($q['label'] ?? ('Pertanyaan ' . ($idx + 1)));
            $isRequired = ! empty($q['required']);
            $rawVal = $submittedAnswers[$qId] ?? '';

            if (is_array($rawVal)) {
                $cleanVals = array_values(array_filter(array_map(static fn ($v) => trim((string) $v), $rawVal), static fn ($v) => $v !== ''));
                $answerText = implode(', ', $cleanVals);
            } else {
                $answerText = trim((string) $rawVal);
            }

            if ($isRequired && $answerText === '') {
                return redirect()->back()->withInput()->with('error', 'Pertanyaan wajib diisi: "' . $qLabel . '".');
            }

            $savedAnswers[] = [
                'id' => $qId,
                'label' => $qLabel,
                'answer' => $answerText,
            ];

            if ($answerText !== '') {
                $notesParts[] = $qLabel . ': ' . $answerText;
            }
        }

        $activeCrmPmbPeriod = \App\Models\SystemSettingModel::getSetting('crm_default_pmb_period', 'September 2025 - September 2026');
        $batchModel = new CrmUploadBatchModel();
        $batchId = (int) ($questionnaire['crm_batch_id'] ?? 0);
        $batch = $batchId > 0 ? $batchModel->find($batchId) : null;

        if (! $batch) {
            $batchCode = 'QST-' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $event['code'])) . '-' . (int) $event['id'];
            $existingBatch = $batchModel->where('batch_code', $batchCode)->first();
            if ($existingBatch) {
                $batchId = (int) $existingBatch['id'];
            } else {
                $batchId = (int) $batchModel->insert([
                    'batch_code' => $batchCode,
                    'file_name' => 'Kuesioner QR: ' . mb_substr((string) $event['title'], 0, 180),
                    'event_id' => (int) $event['id'],
                    'pmb_period' => $activeCrmPmbPeriod,
                    'total_rows' => 0,
                    'uploaded_by' => null,
                    'uploaded_at' => date('Y-m-d H:i:s'),
                ], true);
            }

            (new EventQuestionnaireModel())->update((int) $questionnaire['id'], [
                'crm_batch_id' => $batchId,
            ]);
        } elseif (trim((string) ($batch['pmb_period'] ?? '')) === '') {
            $batchModel->update($batchId, ['pmb_period' => $activeCrmPmbPeriod]);
        }

        $prospectStatus = $this->evaluateQuestionnaireProspectStatus($savedAnswers, $participantStatus, $studentClass ?? '');
        $prospectPrefix = $prospectStatus === 'priority'
            ? '[⭐ PROSPEK PRIORITAS (Chat di Awal)]'
            : '[🕒 FOLLOW UP LANJUTAN (Setelah Prospek Selesai)]';

        $statusSummary = $participantStatus === 'Siswa' ? ('Siswa Kelas ' . $studentClass) : $participantStatus;
        $notesSummary = $prospectPrefix . ' [' . $statusSummary . ' | Email: ' . $email . '] [Kuesioner QR Event ' . $event['code'] . ']';
        if ($notesParts !== []) {
            $notesSummary .= ' ' . implode(' | ', $notesParts);
        }
        $notesSummary = mb_substr($notesSummary, 0, 1950);

        $leadModel = new CrmLeadModel();
        $existingLead = $leadModel
            ->where('event_id', (int) $event['id'])
            ->where('whatsapp', $whatsapp)
            ->first();

        if ($existingLead) {
            $crmLeadId = (int) $existingLead['id'];
            $leadModel->update($crmLeadId, [
                'pmb_period' => $activeCrmPmbPeriod,
                'student_name' => mb_substr($studentName, 0, 160),
                'email' => mb_substr($email, 0, 160),
                'participant_status' => mb_substr($participantStatus, 0, 60),
                'student_class' => $studentClass !== null ? mb_substr($studentClass, 0, 30) : null,
                'school_origin' => mb_substr($schoolOrigin, 0, 180),
                'prospect_status' => $prospectStatus,
                'label' => $existingLead['label'] ?? null,
                'notes' => $notesSummary,
            ]);
        } else {
            $crmLeadId = (int) $leadModel->insert([
                'batch_id' => $batchId > 0 ? $batchId : null,
                'event_id' => (int) $event['id'],
                'pmb_period' => $activeCrmPmbPeriod,
                'student_name' => mb_substr($studentName, 0, 160),
                'email' => mb_substr($email, 0, 160),
                'participant_status' => mb_substr($participantStatus, 0, 60),
                'student_class' => $studentClass !== null ? mb_substr($studentClass, 0, 30) : null,
                'school_origin' => mb_substr($schoolOrigin, 0, 180),
                'whatsapp' => $whatsapp,
                'stage' => 'Tahap 1',
                'prospect_status' => $prospectStatus,
                'label' => null,
                'agent_id' => null,
                'notes' => $notesSummary,
                'rejection_reason' => null,
                'responded_at' => null,
            ], true);
        }

        if ($batchId > 0) {
            $totalLeadsInBatch = $leadModel->where('batch_id', $batchId)->countAllResults();
            $batchModel->update($batchId, [
                'total_rows' => max(1, (int) $totalLeadsInBatch),
                'uploaded_at' => date('Y-m-d H:i:s'),
            ]);
        }

        (new EventQuestionnaireResponseModel())->insert([
            'questionnaire_id' => (int) $questionnaire['id'],
            'event_id' => (int) $event['id'],
            'crm_lead_id' => $crmLeadId > 0 ? $crmLeadId : null,
            'prospect_status' => $prospectStatus,
            'student_name' => mb_substr($studentName, 0, 160),
            'email' => mb_substr($email, 0, 160),
            'participant_status' => mb_substr($participantStatus, 0, 60),
            'student_class' => $studentClass !== null ? mb_substr($studentClass, 0, 30) : null,
            'school_origin' => mb_substr($schoolOrigin, 0, 180),
            'whatsapp' => $whatsapp,
            'answers_json' => json_encode($savedAnswers, JSON_UNESCAPED_UNICODE),
            'submitted_at' => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to(site_url('kuesioner/' . $code) . '?submitted=1')
            ->with('success', 'Terima kasih, ' . $studentName . '! Jawaban kuesioner Anda telah berhasil disimpan.');
    }

    public function evaluateQuestionnaireProspectStatus(array $savedAnswers, string $participantStatus = '', string $studentClass = ''): string
    {
        $priorityScore = 0;

        // Kelas XII adalah target utama penerimaan mahasiswa baru tahun ini
        if (strtoupper($studentClass) === 'XII') {
            $priorityScore += 3;
        } elseif ($participantStatus === 'Siswa') {
            $priorityScore += 1;
        }

        $highKeywords = [
            'daftar', 'mendaftar', 'pendaftaran', 'biaya', 'beasiswa', 'potongan',
            'gelombang', 'syarat', 'formulir', 'tes', 'jadwal', 'pmb', 'registrasi',
            'brosur', 'sangat minat', 'tertarik', 'mau kuliah', 'ingin masuk', 'tahun ini',
            'segera', 'karyawan', 'sambil kerja'
        ];

        $lowKeywords = [
            'tidak berminat', 'belum berminat', 'hanya hadir', 'tidak kuliah', 'belum tahu',
            'ragu', 'tidak tertarik', 'belum ada', 'tidak ada', 'hanya ikut'
        ];

        foreach ($savedAnswers as $key => $item) {
            if (is_array($item)) {
                $lbl = mb_strtolower(trim((string) ($item['label'] ?? $item['question'] ?? $key)));
                $ans = mb_strtolower(trim((string) ($item['answer'] ?? $item['value'] ?? '')));
            } else {
                $lbl = mb_strtolower(trim((string) $key));
                $ans = mb_strtolower(trim((string) $item));
            }

            if ($ans === '') {
                continue;
            }

            // Check if specific answer indicates high or low intent
            foreach ($highKeywords as $kw) {
                if (str_contains($ans, $kw)) {
                    $priorityScore += 2;
                }
            }

            foreach ($lowKeywords as $lkw) {
                if (str_contains($ans, $lkw)) {
                    $priorityScore -= 2;
                }
            }

            // Specific check for study plan
            if (str_contains($lbl, 'rencana') || str_contains($lbl, 'kuliah') || str_contains($lbl, 'setelah lulus')) {
                if (
                    str_contains($ans, 'tahun ini')
                    || str_contains($ans, 'gelombang')
                    || str_contains($ans, 'segera')
                    || str_contains($ans, 'karyawan')
                    || str_contains($ans, 'sambil kerja')
                    || str_contains($ans, 'beasiswa')
                    || (str_starts_with($ans, 'ya') && ! str_contains($ans, 'tidak'))
                ) {
                    $priorityScore += 3;
                } elseif (str_contains($ans, 'ragu') || str_contains($ans, 'belum') || str_contains($ans, 'tidak')) {
                    $priorityScore -= 2;
                }
            }

            // Specific check for study program selection
            if (str_contains($lbl, 'prodi') || str_contains($lbl, 'jurusan')) {
                if ($ans !== '' && ! str_contains($ans, 'belum') && ! str_contains($ans, 'tidak ada')) {
                    $priorityScore += 2;
                }
            }
        }

        return $priorityScore > 0 ? 'priority' : 'nurture';
    }

    public function exportQuestionnaireResponses(string $code)
    {
        $event = (new EventModel())->findByCode($code);
        if (! $event || ! $this->canViewEvent($event)) {
            return redirect()->to(site_url('events'))->with('error', 'Event tidak ditemukan.');
        }

        $normalizedEvent = $this->normalizeEvent($event);
        $questionnaire = $this->ensureEventQuestionnaire($normalizedEvent);
        $questions = is_array($questionnaire['questions'] ?? null) ? $questionnaire['questions'] : [];
        $responses = (new EventQuestionnaireResponseModel())
            ->where('event_id', (int) $event['id'])
            ->orderBy('submitted_at', 'DESC')
            ->findAll();

        $header = [
            'No',
            'Nama Lengkap',
            'Email',
            'Status Peserta',
            'Kelas (Siswa)',
            'Asal Sekolah / Instansi',
            'No. WhatsApp',
            'Klasifikasi Prospek CRM',
        ];
        foreach ($questions as $q) {
            $header[] = (string) ($q['label'] ?? 'Pertanyaan');
        }
        $header[] = 'ID Lead CRM';
        $header[] = 'Waktu Mengisi';

        $rows = [$header];

        foreach (array_values($responses) as $idx => $resp) {
            $ansList = json_decode((string) ($resp['answers_json'] ?? '[]'), true);
            $ansMap = [];
            if (is_array($ansList)) {
                foreach ($ansList as $item) {
                    if (is_array($item)) {
                        $keyId = (string) ($item['id'] ?? '');
                        $keyLabel = (string) ($item['label'] ?? '');
                        $val = (string) ($item['answer'] ?? '');
                        if ($keyId !== '') {
                            $ansMap[$keyId] = $val;
                        }
                        if ($keyLabel !== '') {
                            $ansMap[$keyLabel] = $val;
                        }
                    }
                }
            }

            $isPriority = ($resp['prospect_status'] ?? '') === 'priority';
            $prospectLabel = $isPriority ? 'Prospek Prioritas (Chat di Awal)' : 'Follow-up Lanjutan (Setelah Prospek)';

            $row = [
                (string) ($idx + 1),
                (string) ($resp['student_name'] ?? '-'),
                (string) ($resp['email'] ?? '-'),
                (string) ($resp['participant_status'] ?? 'Siswa'),
                (string) ($resp['student_class'] ? ('Kelas ' . $resp['student_class']) : '-'),
                (string) ($resp['school_origin'] ?? '-'),
                (string) ($resp['whatsapp'] ?? '-'),
                $prospectLabel,
            ];

            foreach ($questions as $q) {
                $qId = (string) ($q['id'] ?? '');
                $qLabel = (string) ($q['label'] ?? '');
                $row[] = (string) ($ansMap[$qId] ?? $ansMap[$qLabel] ?? '-');
            }

            $row[] = ! empty($resp['crm_lead_id']) ? ('CRM #' . (int) $resp['crm_lead_id']) : 'Tersinkron';
            $row[] = (string) ($resp['submitted_at'] ?? '-');

            $rows[] = $row;
        }

        $filename = 'hasil-kuesioner-crm-' . strtolower((string) $event['code']) . '-' . date('Ymd-His') . '.xlsx';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($this->xlsxFromRows($rows, 'Hasil Kuesioner'));
    }

    private function normalizeQuestionnaireWhatsapp(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62' . $digits;
        }

        return strlen($digits) >= 9 ? substr($digits, 0, 25) : '';
    }

    public function deleteEvent(string $code)
    {
        $eventModel = new EventModel();
        $event = $eventModel->where('code', $code)->first();

        if (! $event) {
            return redirect()->to(site_url('dashboard'))->with('error', 'Event tidak ditemukan atau sudah dihapus.');
        }

        if (! $this->canDeleteEvent($event)) {
            return redirect()->to(site_url('events'))->with('error', 'Anda tidak memiliki izin untuk menghapus event ini.');
        }

        $calendarIntegration = (new CalendarIntegrationModel())
            ->where('event_id', $event['id'])
            ->where('provider', 'google_calendar')
            ->first();
        $externalEventId = trim((string) ($calendarIntegration['external_event_id'] ?? ''));
        $calendarWarning = '';

        if ($externalEventId !== '') {
            try {
                $google = new GoogleCalendarService();
                if ($google->isConfigured() && ($google->tokenStatus((int) session('user.id'))['connected'] ?? false)) {
                    $google->deleteEvent((int) session('user.id'), $externalEventId);
                }
            } catch (\Throwable $error) {
                $calendarWarning = ' Namun event Google Calendar belum bisa dihapus otomatis: ' . $error->getMessage();
            }

            (new GoogleCalendarEventModel())->deleteByGoogleEventId($externalEventId);
        }

        (new CalendarIntegrationModel())
            ->where('event_id', $event['id'])
            ->where('provider', 'google_calendar')
            ->delete();

        $eventModel->delete($event['id']);

        return redirect()->to(site_url('dashboard'))->with('success', 'Event ' . $code . ' berhasil dihapus dari dashboard dan kalender.' . $calendarWarning);
    }

    public function submitDraftEvent(string $code)
    {
        $eventModel = new EventModel();
        $event = $eventModel->where('code', $code)->first();

        if (! $event) {
            return redirect()->to(site_url('events'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canViewEvent($event)) {
            return redirect()->to(site_url('events'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canManageEventChecklist($event)) {
            return redirect()->to(site_url('events/' . $code))->with('error', 'Hanya Admin Sistem atau pembuat event yang dapat mengajukan event.');
        }

        if (($event['status'] ?? '') !== 'draft') {
            return redirect()->to(site_url('events/' . $code))->with('error', 'Hanya event berstatus draft yang dapat diajukan.');
        }

        $eventModel->update($event['id'], [
            'status' => 'diajukan',
            'progress' => max((int) ($event['progress'] ?? 0), 40),
            'rejected_reason' => null,
        ]);

        $proposal = (new ProposalModel())->where('event_id', $event['id'])->first();
        if ($proposal) {
            (new ProposalModel())->update($proposal['id'], ['status' => 'review admin']);
        }

        $this->notifyAdmins($event['code'] . ' menunggu approval admin.');

        return redirect()->to(site_url('events/' . $code))->with('success', 'Event berhasil diajukan ke Admin Sistem.');
    }

    public function updateChecklist(string $code)
    {
        $event = (new EventModel())->where('code', $code)->first();

        if (! $event) {
            return redirect()->to(site_url('events'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canViewEvent($event)) {
            return redirect()->to(site_url('events'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canManageEventChecklist($event)) {
            return redirect()->to(site_url('events/' . $code))->with('error', 'Hanya Admin Sistem atau pembuat event yang dapat mengubah checklist.');
        }

        $this->ensureEventChecklist((int) $event['id'], (int) $event['created_by']);
        $submittedItems = $this->request->getPost('items');
        $submittedItems = is_array($submittedItems) ? $submittedItems : [];
        $doneItems = $this->request->getPost('done');
        $doneItems = is_array($doneItems) ? array_map('intval', $doneItems) : [];
        $assignedItems = $this->request->getPost('assigned');
        $assignedItems = is_array($assignedItems) ? array_map('intval', $assignedItems) : [];
        $validUserIds = array_map(
            static fn (array $user): int => (int) $user['id'],
            (new UserModel())->findAll()
        );
        $model = new EventChecklistItemModel();
        $existing = $model->where('event_id', $event['id'])->findAll();

        foreach ($existing as $item) {
            $itemId = (int) $item['id'];
            $payload = is_array($submittedItems[$itemId] ?? null) ? $submittedItems[$itemId] : [];
            $picUserId = (int) ($payload['pic_user_id'] ?? 0);
            $deadline = trim((string) ($payload['deadline'] ?? ''));
            $notes = trim((string) ($payload['notes'] ?? ''));
            $materialDriveLink = trim((string) ($payload['material_drive_link'] ?? ''));
            if ($materialDriveLink !== '' && ! $this->isSafeExternalLink($materialDriveLink)) {
                return redirect()->to(site_url('events/' . $code))->with('error', 'Link bahan event untuk ' . $item['name'] . ' wajib berupa URL http/https yang valid.');
            }

            $isDone = in_array($itemId, $doneItems, true);
            $isAssigned = in_array($itemId, $assignedItems, true) && in_array($picUserId, $validUserIds, true);
            $status = $isDone ? 'done' : ((($item['status'] ?? '') === 'submitted') ? 'submitted' : 'pending');
            $wasAssigned = (int) ($item['is_assigned'] ?? 0) === 1;
            $picChanged = (int) ($item['pic_user_id'] ?? 0) !== $picUserId;

            $model->update($itemId, [
                'pic_user_id' => in_array($picUserId, $validUserIds, true) ? $picUserId : null,
                'is_assigned' => $isAssigned ? 1 : 0,
                'assigned_at' => $isAssigned ? ($item['assigned_at'] ?: date('Y-m-d H:i:s')) : null,
                'deadline' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $deadline) === 1 ? $deadline : null,
                'status' => $status,
                'notes' => $notes !== '' ? $notes : null,
                'material_drive_link' => $materialDriveLink !== '' ? $materialDriveLink : null,
                'completed_at' => $isDone ? ($item['completed_at'] ?: date('Y-m-d H:i:s')) : null,
            ]);

            if ($isAssigned && (! $wasAssigned || $picChanged)) {
                (new NotificationModel())->insert([
                    'user_id' => $picUserId,
                    'type' => 'checklist',
                    'message' => $item['name'] . ' ditugaskan untuk event ' . $event['title'] . '.',
                ]);
            }
        }

        $this->updateEventProgressFromChecklist((int) $event['id']);

        return redirect()->to(site_url('events/' . $code))->with('success', 'Checklist kelengkapan berhasil diperbarui.');
    }

    public function storeChecklistItem(string $code)
    {
        $event = (new EventModel())->where('code', $code)->first();
        if (! $event) {
            return redirect()->to(site_url('events'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canViewEvent($event)) {
            return redirect()->to(site_url('events'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canManageEventChecklist($event)) {
            return redirect()->to(site_url('events/' . $code))->with('error', 'Hanya Admin Sistem atau pembuat event yang dapat menetapkan checklist.');
        }

        $name = trim((string) $this->request->getPost('name'));
        $phase = (string) $this->request->getPost('phase');
        $picUserId = (int) $this->request->getPost('pic_user_id');
        $deadline = trim((string) $this->request->getPost('deadline'));
        $notes = trim((string) $this->request->getPost('notes'));
        $materialDriveLink = trim((string) $this->request->getPost('material_drive_link'));
        $validPhases = ['Pra Event', 'Event', 'Pasca Event'];

        if ($name === '' || ! in_array($phase, $validPhases, true)) {
            return redirect()->to(site_url('events/' . $code))->with('error', 'Nama dan fase checklist wajib valid.');
        }

        if ($materialDriveLink !== '' && ! $this->isSafeExternalLink($materialDriveLink)) {
            return redirect()->to(site_url('events/' . $code))->with('error', 'Link bahan event wajib berupa URL http/https yang valid.');
        }

        $user = $picUserId > 0 ? (new UserModel())->find($picUserId) : null;

        (new EventChecklistItemModel())->insert([
            'event_id' => $event['id'],
            'template_id' => null,
            'name' => $name,
            'phase' => $phase,
            'pic_user_id' => $user ? $picUserId : null,
            'is_assigned' => $user && (bool) $this->request->getPost('is_assigned') ? 1 : 0,
            'assigned_at' => $user && (bool) $this->request->getPost('is_assigned') ? date('Y-m-d H:i:s') : null,
            'deadline' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $deadline) === 1 ? $deadline : null,
            'status' => 'pending',
            'notes' => $notes !== '' ? $notes : null,
            'material_drive_link' => $materialDriveLink !== '' ? $materialDriveLink : null,
        ]);

        if ($user && (bool) $this->request->getPost('is_assigned')) {
            (new NotificationModel())->insert([
                'user_id' => $picUserId,
                'type' => 'checklist',
                'message' => $name . ' ditugaskan untuk event ' . $event['title'] . '.',
            ]);
        }

        return redirect()->to(site_url('events/' . $code))->with('success', 'Item checklist berhasil ditambahkan.');
    }

    public function deleteChecklistItem(string $code, int $itemId)
    {
        $event = (new EventModel())->where('code', $code)->first();
        if (! $event) {
            return redirect()->to(site_url('events'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canViewEvent($event)) {
            return redirect()->to(site_url('events'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canManageEventChecklist($event)) {
            return redirect()->to(site_url('events/' . $code))->with('error', 'Hanya Admin Sistem atau pembuat event yang dapat menghapus checklist.');
        }

        $item = (new EventChecklistItemModel())->where('event_id', $event['id'])->where('id', $itemId)->first();
        if (! $item) {
            return redirect()->to(site_url('events/' . $code))->with('error', 'Item checklist tidak ditemukan.');
        }

        (new EventChecklistItemModel())->delete($itemId);
        $this->updateEventProgressFromChecklist((int) $event['id']);

        return redirect()->to(site_url('events/' . $code))->with('success', 'Item checklist berhasil dihapus.');
    }

    public function reportChecklistTask(int $itemId)
    {
        $model = new EventChecklistItemModel();
        $item = $model->find($itemId);
        if (! $item) {
            return redirect()->to(site_url('task-manager'))->with('error', 'Tugas checklist tidak ditemukan.');
        }

        $event = (new EventModel())->find((int) $item['event_id']);
        if (! $event) {
            return redirect()->to(site_url('task-manager'))->with('error', 'Event tugas tidak ditemukan.');
        }

        if (! $this->canViewEvent($event)) {
            return redirect()->to(site_url('task-manager'))->with('error', 'Event tugas tidak ditemukan.');
        }

        if (! $this->canReportChecklistItem($item, $event)) {
            return redirect()->to(site_url('task-manager'))->with('error', 'Anda bukan PIC untuk tugas checklist ini.');
        }

        $driveLink = trim((string) $this->request->getPost('drive_link'));
        $isDone = (bool) $this->request->getPost('is_done');

        if ($isDone && ! $this->isSafeExternalLink($driveLink)) {
            return redirect()->back()->with('error', 'Link hasil wajib berupa URL http/https yang valid saat tugas ditandai terpenuhi.');
        }

        $model->update($itemId, [
            'drive_link' => $driveLink !== '' ? $driveLink : null,
            'submitted_by' => (int) session('user.id'),
            'submitted_at' => date('Y-m-d H:i:s'),
            'status' => $isDone ? 'done' : 'submitted',
            'completed_at' => $isDone ? date('Y-m-d H:i:s') : null,
        ]);

        $this->updateEventProgressFromChecklist((int) $item['event_id']);

        return redirect()->back()->with('success', 'Laporan hasil checklist berhasil disimpan.');
    }

    public function calendar(): string
    {
        $data = $this->applicationData();
        $month = $this->selectedCalendarMonth();
        $calendarState = $this->calendarState($month, $data['events']);
        $googleCalendarService = new GoogleCalendarService();
        $userId = (int) session('user.id');
        $googleCalendar = $googleCalendarService->tokenStatus($userId);
        $isAdminSystem = session('user.role') === 'Admin Sistem';

        return $this->render('pages/calendar', [
            'title' => 'Kalender',
            'active' => 'calendar',
            'events' => $data['events'],
            'calendarMonth' => $calendarState,
            'visibleEvents' => $calendarState['visibleEvents'],
            'googleEvents' => $calendarState['googleEvents'],
            'calendarIntegrations' => $data['calendarIntegrations'],
            'googleCalendar' => $googleCalendar,
            'googleCalendarConfigured' => $googleCalendarService->isConfigured(),
            'canDownloadGoogleCalendar' => ($googleCalendar['connected'] ?? false)
                || ($isAdminSystem && $googleCalendarService->adminDownloadTokenUserId($userId) !== null),
        ]);
    }

    public function approvals(): string
    {
        $data = $this->applicationData();
        $approvalState = $this->approvalState($data['events']);

        return $this->render('pages/approvals', [
            'title' => 'Approval',
            'active' => 'approvals',
            'events' => $approvalState['events'],
            'approvalPagination' => $approvalState['pagination'],
            'approvalStatusCounts' => $approvalState['statusCounts'],
        ]);
    }

    public function approveEvent(string $code)
    {
        $event = (new EventModel())->where('code', $code)->first();

        if (! $event) {
            return redirect()->back()->with('error', 'Event tidak ditemukan.');
        }

        (new EventModel())->update($event['id'], [
            'status' => 'disetujui',
            'progress' => max((int) $event['progress'], 70),
            'approved_by' => (int) session('user.id'),
            'approved_at' => date('Y-m-d H:i:s'),
            'rejected_reason' => null,
        ]);
        $this->updateEventProgressFromChecklist((int) $event['id']);

        $calendarIntegration = (new CalendarIntegrationModel())->where('event_id', $event['id'])->where('provider', 'google_calendar')->first();
        if (($calendarIntegration['sync_status'] ?? '') !== 'synced') {
            $this->upsertCalendarIntegration((int) $event['id'], null, null, 'pending_sync');
        }

        (new NotificationModel())->insert([
            'user_id' => $event['created_by'],
            'type' => 'approval',
            'message' => $event['title'] . ' disetujui dan masuk kalender.',
        ]);

        return redirect()->to(site_url('approvals'))->with('success', 'Event berhasil disetujui.');
    }

    public function rejectEvent(string $code)
    {
        $event = (new EventModel())->where('code', $code)->first();

        if (! $event) {
            return redirect()->back()->with('error', 'Event tidak ditemukan.');
        }

        (new EventModel())->update($event['id'], [
            'status' => 'ditolak',
            'rejected_reason' => $this->request->getPost('rejected_reason') ?: 'Perlu revisi data event.',
        ]);

        (new NotificationModel())->insert([
            'user_id' => $event['created_by'],
            'type' => 'approval',
            'message' => $event['title'] . ' ditolak dan perlu revisi.',
        ]);

        return redirect()->to(site_url('approvals'))->with('success', 'Event berhasil ditolak.');
    }

    public function documents(string $type = 'all'): string
    {
        $data = $this->applicationData();
        $roleName = (string) session('user.role');
        $normRole = strtolower($this->normalizedRoleName($roleName));
        $isAdmin = in_array($normRole, ['admin sistem', 'super admin', 'dmer'], true);
        $isAdminSystem = $normRole === 'admin sistem' || $isAdmin;
        $queryType = trim((string) $this->request->getGet('type'));
        $type = $this->normalizeManagedDocumentType($queryType !== '' ? $queryType : $type) ?? 'all';
        $reports = array_map(fn (array $item) => $this->normalizeReport($item), (new ReportModel())->findAll());
        $documentState = $this->eventDocumentState($data['events'], $data['proposals'], $reports, $type);

        // Ambil peta dokumen yang sudah terdaftar akreditasi
        $accreditedDocs = (new \App\Models\AccreditationDocumentModel())->findAll();
        $accreditedMap = [];
        foreach ($accreditedDocs as $ad) {
            $evId = (int) $ad['event_id'];
            $accreditedMap[$evId] = [
                'id' => (int) $ad['id'],
                'standard' => $ad['accreditation_standard'],
                'status' => $ad['status'],
                'title' => $ad['title'],
            ];
        }

        $accreditationStandards = $this->accreditationStandardsList();

        return $this->render('pages/documents', [
            'title' => 'Dokumen Event',
            'active' => 'documents',
            'documentRows' => $documentState['rows'],
            'documentNotifications' => $documentState['notifications'],
            'documentPagination' => $documentState['pagination'],
            'documentStats' => $documentState['stats'] ?? [],
            'documentFilters' => $documentState['filters'] ?? [],
            'documentCampusOptions' => $documentState['campusOptions'],
            'selectedDocumentCampus' => $documentState['selectedCampus'],
            'selectedDocumentType' => $type,
            'documentStructureFields' => $this->documentStructureFields($type),
            'isAdminSystem' => $isAdminSystem,
            'isAdmin' => $isAdmin,
            'accreditedMap' => $accreditedMap,
            'accreditationStandards' => $accreditationStandards,
        ]);
    }

    public function openDocumentNotification()
    {
        $key = trim((string) $this->request->getGet('key'));
        $code = trim((string) $this->request->getGet('event'));
        $type = $this->normalizeManagedDocumentType((string) $this->request->getGet('type'));

        if ($key === '' || $code === '' || ! in_array($type, ['proposal', 'report'], true)) {
            return redirect()->to(site_url('documents'))->with('error', 'Notifikasi dokumen tidak valid.');
        }

        $event = (new EventModel())->findByCode($code);
        if (! $event || ! $this->canViewEvent($event)) {
            return redirect()->to(site_url('documents'))->with('error', 'Event dokumen tidak ditemukan.');
        }

        $this->dismissDocumentNotification($key);
        $documentLink = $this->documentLinkForNotification((int) $event['id'], $type);
        if ($documentLink === '') {
            return redirect()->to(site_url('documents'))->with('error', 'Dokumen tidak ditemukan.');
        }

        if ($this->isExternalDocumentLink($documentLink)) {
            return redirect()->to($documentLink);
        }

        return redirect()->to(site_url('events/' . $code . '/documents/' . $type . '/file'));
    }

    public function accreditationDocuments()
    {
        $roleName = (string) session('user.role');
        $normRole = strtolower($this->normalizedRoleName($roleName));
        $isAdmin = in_array($normRole, ['admin sistem', 'super admin', 'dmer'], true);
        $userCampusId = (int) session('user.campus_id');

        // Scoping per kampus
        $scopedCampusId = null;
        if (! $isAdmin) {
            $scopedCampusId = $userCampusId > 0 ? $userCampusId : ($this->currentEventCampusScope() ?? 0);
        } else {
            $queryCampus = (int) $this->request->getGet('campus_id');
            if ($queryCampus > 0) {
                $scopedCampusId = $queryCampus;
            }
        }

        // Filter parameters
        $selectedYear = (int) $this->request->getGet('year');
        $selectedStatus = trim((string) $this->request->getGet('status'));
        $selectedStandard = trim((string) $this->request->getGet('standard'));
        $search = trim((string) $this->request->getGet('q'));

        $campuses = (new \App\Models\CampusModel())->orderBy('name', 'ASC')->findAll();

        // Cari daftar tahun pelaksanaan
        $allEvents = (new \App\Models\EventModel())->select('event_date')->findAll();
        $years = [(int) date('Y'), (int) date('Y') - 1, (int) date('Y') - 2];
        foreach ($allEvents as $ev) {
            if (! empty($ev['event_date'])) {
                $y = (int) date('Y', strtotime((string) $ev['event_date']));
                if ($y > 2000) {
                    $years[] = $y;
                }
            }
        }
        $availableYears = array_values(array_unique($years));
        rsort($availableYears);

        // Kriteria standar akreditasi resmi
        $accreditationStandards = $this->accreditationStandardsList();

        // Query data dokumen akreditasi
        $model = (new \App\Models\AccreditationDocumentModel())->withDetails();
        if ($scopedCampusId !== null && $scopedCampusId > 0) {
            $model->where('accreditation_documents.campus_id', $scopedCampusId);
        }
        if ($selectedYear > 0) {
            $model->where('accreditation_documents.event_year', $selectedYear);
        }
        if ($selectedStatus !== '') {
            $model->where('accreditation_documents.status', $selectedStatus);
        }
        if ($selectedStandard !== '') {
            $model->where('accreditation_documents.accreditation_standard', $selectedStandard);
        }
        if ($search !== '') {
            $model->groupStart()
                ->like('accreditation_documents.title', $search)
                ->orLike('events.title', $search)
                ->orLike('events.code', $search)
                ->orLike('campuses.name', $search)
                ->orLike('accreditation_documents.admin_notes', $search)
                ->orLike('accreditation_documents.campus_notes', $search)
            ->groupEnd();
        }

        $items = $model->orderBy('accreditation_documents.id', 'DESC')->findAll();

        // Enrich items dengan info berkas dokumen event asli persis seperti di Dokumen Event
        $proposalModel = new \App\Models\ProposalModel();
        $reportModel = new \App\Models\ReportModel();
        $eventModel = new \App\Models\EventModel();

        $evIds = array_values(array_filter(array_map(static fn ($it) => (int) ($it['event_id'] ?? 0), $items)));
        $rawEventsMap = [];
        $rawPropsMap = [];
        $rawRepsMap = [];
        $uploadsByEventId = [];

        if (! empty($evIds)) {
            $eventsFound = $eventModel->whereIn('id', $evIds)->findAll();
            foreach ($eventsFound as $ev) {
                $rawEventsMap[(int) $ev['id']] = $ev;
            }

            $propsFound = $proposalModel->whereIn('event_id', $evIds)->findAll();
            foreach ($propsFound as $pr) {
                $rawPropsMap[(int) $pr['event_id']] = $pr;
            }

            $repsFound = $reportModel->whereIn('event_id', $evIds)->findAll();
            foreach ($repsFound as $rp) {
                $rawRepsMap[(int) $rp['event_id']] = $rp;
            }

            $eventsForUploads = array_map(static fn ($id) => ['db_id' => $id], $evIds);
            $uploadsByEventId = $this->checklistDocumentUploadsForEvents($eventsForUploads);
        }

        $statusClassFn = static function (string $status, bool $hasLink): string {
            $s = mb_strtolower($status);
            if (! $hasLink) {
                return 'dx-chip-slate';
            }
            return match (true) {
                str_contains($s, 'tolak'), str_contains($s, 'revisi'), str_contains($s, 'reject') => 'dx-chip-red',
                str_contains($s, 'setuju'), str_contains($s, 'approved'), str_contains($s, 'selesai'), str_contains($s, 'lengkap'), str_contains($s, 'valid'), str_contains($s, 'terima') => 'dx-chip-green',
                default => 'dx-chip-amber',
            };
        };

        foreach ($items as &$item) {
            $evId = (int) $item['event_id'];
            $ev = $rawEventsMap[$evId] ?? $eventModel->find($evId);
            $prop = $rawPropsMap[$evId] ?? null;
            $rep = $rawRepsMap[$evId] ?? null;
            $uploads = $uploadsByEventId[$evId] ?? [];
            $eventCode = (string) ($ev['code'] ?? $item['event_code'] ?? '');

            $normProp = $prop ? $this->normalizeDocument($prop) : null;
            $normRep = $rep ? $this->normalizeReport($rep) : null;

            $propDoc = $this->managedDocumentItem('proposal', $normProp, $uploads['proposal'] ?? null);
            $repDoc = $this->managedDocumentItem('report', $normRep, $uploads['report'] ?? null);

            // Proposal Link & Display Resolution
            $propLink = trim((string) ($propDoc['link'] ?? ''));
            $propHasLink = $propLink !== '';
            $propIsExternal = preg_match('/^https?:\/\//i', $propLink) === 1;
            $propHref = $propHasLink
                ? (! $propIsExternal ? site_url('events/' . $eventCode . '/documents/proposal/file') : $propLink)
                : (! empty($prop['generated_path']) ? site_url('generate-documents/' . $eventCode . '/proposal/preview') : '');
            $propDisplay = $propHasLink
                ? (! $propIsExternal ? basename(str_replace('\\', '/', $propLink)) : $propLink)
                : (! empty($prop['generated_path']) ? 'Draft AI Preview' : '');
            $propStatusClass = $statusClassFn($propDoc['status'], $propHasLink || ! empty($prop['generated_path']));

            // Report Link & Display Resolution
            $repLink = trim((string) ($repDoc['link'] ?? ''));
            $repHasLink = $repLink !== '';
            $repIsExternal = preg_match('/^https?:\/\//i', $repLink) === 1;
            $repHref = $repHasLink
                ? (! $repIsExternal ? site_url('events/' . $eventCode . '/documents/report/file') : $repLink)
                : (! empty($rep['generated_path']) ? site_url('generate-documents/' . $eventCode . '/report/preview') : '');
            $repDisplay = $repHasLink
                ? (! $repIsExternal ? basename(str_replace('\\', '/', $repLink)) : $repLink)
                : (! empty($rep['generated_path']) ? 'Draft AI Preview' : '');
            $repStatusClass = $statusClassFn($repDoc['status'], $repHasLink || ! empty($rep['generated_path']));

            // Surat Tugas / Assignment Letter Resolution
            $letterPath = trim((string) ($ev['assignment_letter_path'] ?? ''));
            $letterName = trim((string) ($ev['assignment_letter_name'] ?? ''));
            $hasLetter = $letterPath !== '';
            $letterIsExternal = preg_match('/^https?:\/\//i', $letterPath) === 1;
            $letterHref = $hasLetter
                ? ($letterIsExternal ? $letterPath : base_url($letterPath))
                : '';
            $letterDisplay = $hasLetter
                ? ($letterName !== '' ? $letterName : basename(str_replace('\\', '/', $letterPath)))
                : '';

            $item['proposal'] = $prop;
            $item['report'] = $rep;
            $item['event_raw'] = $ev;
            $item['has_proposal'] = $propHasLink || ! empty($prop['generated_path']);
            $item['has_report'] = $repHasLink || ! empty($rep['generated_path']);
            $item['has_assignment_letter'] = $hasLetter;

            $item['proposal_doc'] = array_merge($propDoc, [
                'has_link' => ($propHref !== ''),
                'href' => $propHref,
                'display' => $propDisplay !== '' ? $propDisplay : 'Belum ada dokumen',
                'status_class' => $propStatusClass,
            ]);

            $item['report_doc'] = array_merge($repDoc, [
                'has_link' => ($repHref !== ''),
                'href' => $repHref,
                'display' => $repDisplay !== '' ? $repDisplay : 'Belum ada dokumen',
                'status_class' => $repStatusClass,
            ]);

            $item['assignment_doc'] = [
                'has_link' => $hasLetter,
                'href' => $letterHref,
                'display' => $letterDisplay !== '' ? $letterDisplay : 'Tidak tersedia',
                'status' => $hasLetter ? 'Tersedia' : 'Belum ada',
                'status_class' => $hasLetter ? 'dx-chip-green' : 'dx-chip-slate',
            ];
        }
        unset($item);

        // Statistik kelengkapan akreditasi
        $totalItems = count($items);
        $waitingComplete = 0;
        $waitingVerify = 0;
        $verifiedCount = 0;

        foreach ($items as $doc) {
            $st = (string) ($doc['status'] ?? '');
            if ($st === 'menunggu_kelengkapan') {
                $waitingComplete++;
            } elseif ($st === 'menunggu_verifikasi') {
                $waitingVerify++;
            } elseif (in_array($st, ['terverifikasi', 'lengkap'], true)) {
                $verifiedCount++;
            }
        }

        $completenessPct = $totalItems > 0 ? (int) round(($verifiedCount / $totalItems) * 100) : 0;

        // Ambil daftar event kandidat yang dapat dicari dan dijadikan dokumen akreditasi (Khusus Admin)
        $candidateEvents = [];
        if ($isAdmin) {
            $candidateQuery = (new \App\Models\EventModel())
                ->select('events.id, events.code, events.title, events.category, events.campus_id, events.event_date, events.status, campuses.name AS campus_name, campuses.campus_code')
                ->join('campuses', 'campuses.id = events.campus_id', 'left')
                ->where('events.status !=', 'rejected')
                ->orderBy('events.event_date', 'DESC')
                ->limit(350);
            $rawCandidates = $candidateQuery->findAll();

            $existingAccredIds = array_column(
                (new \App\Models\AccreditationDocumentModel())->select('event_id')->findAll(),
                'event_id'
            );
            $existingAccredSet = array_flip(array_map('intval', $existingAccredIds));

            $propEvents = array_column((new \App\Models\ProposalModel())->select('event_id')->findAll(), 'event_id');
            $propSet = array_flip(array_map('intval', $propEvents));

            $repEvents = array_column((new \App\Models\ReportModel())->select('event_id')->findAll(), 'event_id');
            $repSet = array_flip(array_map('intval', $repEvents));

            foreach ($rawCandidates as $c) {
                $cId = (int) $c['id'];
                $c['has_proposal'] = isset($propSet[$cId]);
                $c['has_report'] = isset($repSet[$cId]);
                $c['is_accredited'] = isset($existingAccredSet[$cId]);
                $c['event_year'] = ! empty($c['event_date']) ? (int) date('Y', strtotime($c['event_date'])) : (int) date('Y');
                $candidateEvents[] = $c;
            }
        }

        return $this->render('pages/accreditation_documents', [
            'title' => 'Dokumen Akreditasi',
            'active' => 'accreditation-documents',
            'items' => $items,
            'campuses' => $campuses,
            'availableYears' => $availableYears,
            'accreditationStandards' => $accreditationStandards,
            'selectedCampusId' => $scopedCampusId,
            'selectedYear' => $selectedYear,
            'selectedStatus' => $selectedStatus,
            'selectedStandard' => $selectedStandard,
            'search' => $search,
            'isAdmin' => $isAdmin,
            'isKepalaKampus' => (! $isAdmin && $userCampusId > 0),
            'candidateEvents' => $candidateEvents,
            'stats' => [
                'total' => $totalItems,
                'waiting_complete' => $waitingComplete,
                'waiting_verify' => $waitingVerify,
                'verified' => $verifiedCount,
                'percentage' => $completenessPct,
            ],
        ]);
    }

    public function designateAccreditationDocument()
    {
        $roleName = (string) session('user.role');
        $normRole = strtolower($this->normalizedRoleName($roleName));
        $isAdmin = in_array($normRole, ['admin sistem', 'super admin', 'dmer'], true);

        if (! $isAdmin) {
            return redirect()->back()->with('error', 'Hanya Admin Sistem / Super Admin yang dapat menetapkan dokumen akreditasi.');
        }

        $eventId = (int) $this->request->getPost('event_id');
        $event = (new \App\Models\EventModel())->find($eventId);
        if (! $event) {
            return redirect()->back()->with('error', 'Event tidak ditemukan.');
        }

        $standard = trim((string) $this->request->getPost('accreditation_standard'));
        $title = trim((string) $this->request->getPost('title'));
        if ($title === '') {
            $title = (string) ($event['title'] ?? 'Dokumen Akreditasi');
        }
        $adminNotes = trim((string) $this->request->getPost('admin_notes'));
        $docType = trim((string) $this->request->getPost('doc_type')) ?: 'all';
        $eventYear = (int) date('Y', strtotime((string) ($event['event_date'] ?? 'now')));

        $model = new \App\Models\AccreditationDocumentModel();
        $model->insert([
            'event_id' => $eventId,
            'campus_id' => (int) ($event['campus_id'] ?? 0),
            'title' => $title,
            'event_year' => $eventYear,
            'accreditation_standard' => $standard ?: 'Kriteria 9 - Luaran & Capaian Tridharma',
            'doc_type' => $docType,
            'status' => 'menunggu_kelengkapan',
            'admin_notes' => $adminNotes,
            'designated_by' => (int) session('user.id'),
            'designated_at' => date('Y-m-d H:i:s'),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to(site_url('documents/accreditation'))->with('success', 'Dokumen event berhasil ditetapkan sebagai Dokumen Akreditasi. Kepala Kampus terkait kini dapat melihat dan melengkapi datanya.');
    }

    public function completeAccreditationDocument($id)
    {
        $item = (new \App\Models\AccreditationDocumentModel())->find((int) $id);
        if (! $item) {
            return redirect()->back()->with('error', 'Dokumen akreditasi tidak ditemukan.');
        }

        $roleName = (string) session('user.role');
        $normRole = strtolower($this->normalizedRoleName($roleName));
        $isAdmin = in_array($normRole, ['admin sistem', 'super admin', 'dmer'], true);
        $userCampusId = (int) session('user.campus_id');

        // Jika bukan admin, pastikan milik kampusnya
        if (! $isAdmin && (int) ($item['campus_id'] ?? 0) !== $userCampusId) {
            return redirect()->back()->with('error', 'Anda tidak memiliki hak akses untuk melengkapi dokumen kampus lain.');
        }

        $campusNotes = trim((string) $this->request->getPost('campus_notes'));
        $externalEvidenceLink = trim((string) $this->request->getPost('external_evidence_link'));
        $submitStatus = trim((string) $this->request->getPost('status'));
        if (! in_array($submitStatus, ['menunggu_kelengkapan', 'menunggu_verifikasi', 'lengkap', 'terverifikasi'], true)) {
            $submitStatus = 'menunggu_verifikasi';
        }

        $updateData = [
            'campus_notes' => $campusNotes,
            'external_evidence_link' => $externalEvidenceLink,
            'status' => $submitStatus,
            'completed_by' => (int) session('user.id'),
            'completed_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        // Handle File Upload Bukti Tambahan Akreditasi
        $file = $this->request->getFile('additional_evidence');
        if ($file && $file->isValid() && ! $file->hasMoved()) {
            $ext = strtolower($file->getClientExtension() ?: pathinfo($file->getClientName(), PATHINFO_EXTENSION));
            if (! in_array($ext, ['pdf', 'doc', 'docx', 'zip', 'png', 'jpg', 'jpeg'], true)) {
                return redirect()->back()->with('error', 'Format file bukti harus berupa PDF, Word (doc/docx), ZIP, atau Gambar (png/jpg).');
            }

            if ($file->getSize() > 25 * 1024 * 1024) {
                return redirect()->back()->with('error', 'Ukuran file bukti maksimal 25 MB.');
            }

            $targetDir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'accreditation_documents';
            if (! is_dir($targetDir)) {
                mkdir($targetDir, 0775, true);
            }

            $safeFileName = 'akreditasi-' . (int) $item['id'] . '-' . date('YmdHis') . '.' . $ext;
            $file->move($targetDir, $safeFileName, true);

            $updateData['additional_evidence_path'] = 'uploads/accreditation_documents/' . $safeFileName;
            $updateData['additional_evidence_name'] = $file->getClientName();
        }

        (new \App\Models\AccreditationDocumentModel())->update((int) $id, $updateData);

        return redirect()->to(site_url('documents/accreditation'))->with('success', 'Data kelengkapan dokumen akreditasi berhasil diperbarui.');
    }

    public function verifyAccreditationDocument($id)
    {
        $roleName = (string) session('user.role');
        $normRole = strtolower($this->normalizedRoleName($roleName));
        $isAdmin = in_array($normRole, ['admin sistem', 'super admin', 'dmer'], true);

        if (! $isAdmin) {
            return redirect()->back()->with('error', 'Hanya Admin yang dapat memverifikasi dokumen akreditasi.');
        }

        $item = (new \App\Models\AccreditationDocumentModel())->find((int) $id);
        if (! $item) {
            return redirect()->back()->with('error', 'Dokumen akreditasi tidak ditemukan.');
        }

        $action = trim((string) $this->request->getPost('action'));
        $verifyNotes = trim((string) $this->request->getPost('admin_notes'));

        $updateData = [
            'updated_at' => date('Y-m-d H:i:s'),
            'verified_by' => (int) session('user.id'),
            'verified_at' => date('Y-m-d H:i:s'),
        ];

        if ($verifyNotes !== '') {
            $updateData['admin_notes'] = $verifyNotes;
        }

        if ($action === 'reject') {
            $updateData['status'] = 'menunggu_kelengkapan';
            $msg = 'Status dokumen dikembalikan ke Kepala Kampus untuk dilengkapi/revisi.';
        } else {
            $updateData['status'] = 'terverifikasi';
            $msg = 'Dokumen akreditasi berhasil diverifikasi dan ditandai Lengkap.';
        }

        (new \App\Models\AccreditationDocumentModel())->update((int) $id, $updateData);

        return redirect()->to(site_url('documents/accreditation'))->with('success', $msg);
    }

    public function deleteAccreditationDocument($id)
    {
        $roleName = (string) session('user.role');
        $normRole = strtolower($this->normalizedRoleName($roleName));
        $isAdmin = in_array($normRole, ['admin sistem', 'super admin', 'dmer'], true);

        if (! $isAdmin) {
            return redirect()->back()->with('error', 'Hanya Admin yang dapat menghapus dokumen akreditasi.');
        }

        (new \App\Models\AccreditationDocumentModel())->delete((int) $id);

        return redirect()->to(site_url('documents/accreditation'))->with('success', 'Dokumen berhasil dihapus dari daftar akreditasi.');
    }

    public function downloadAccreditationEvidence($id)
    {
        $item = (new \App\Models\AccreditationDocumentModel())->find((int) $id);
        if (! $item || empty($item['additional_evidence_path'])) {
            return redirect()->back()->with('error', 'File bukti tambahan tidak ditemukan.');
        }

        $fullPath = WRITEPATH . str_replace('/', DIRECTORY_SEPARATOR, (string) $item['additional_evidence_path']);
        if (! is_file($fullPath)) {
            return redirect()->back()->with('error', 'File berkas fisik tidak ditemukan di server.');
        }

        $downloadName = ! empty($item['additional_evidence_name']) ? $item['additional_evidence_name'] : basename($fullPath);

        return $this->response->download($fullPath, null)->setFileName($downloadName);
    }

    private function accreditationStandardsList(): array
    {
        return [
            'Kriteria 1 - Visi, Misi, Tujuan, dan Strategi',
            'Kriteria 2 - Tata Pamong, Tata Kelola, dan Kerjasama',
            'Kriteria 3 - Mahasiswa',
            'Kriteria 4 - Sumber Daya Manusia (SDM)',
            'Kriteria 5 - Keuangan, Sarana, dan Prasarana',
            'Kriteria 6 - Pendidikan',
            'Kriteria 7 - Penelitian',
            'Kriteria 8 - Pengabdian kepada Masyarakat (PkM)',
            'Kriteria 9 - Luaran dan Capaian Tridharma',
        ];
    }

    public function documentTemplates()
    {
        $this->ensureDefaultDocumentTemplates();

        $activeDocType = strtolower(trim((string) ($this->request->getGet('doc_type') ?: $this->request->getGet('type'))));
        if (! in_array($activeDocType, ['proposal', 'report'], true)) {
            $activeDocType = 'proposal';
        }

        $q = trim((string) $this->request->getGet('q'));
        $category = trim((string) $this->request->getGet('category'));
        $status = trim((string) $this->request->getGet('status'));

        $builder = (new DocumentTemplateModel())
            ->where('doc_type', $activeDocType)
            ->orderBy('id', 'ASC');

        if ($category !== '') {
            $builder->where('event_category', $category);
        }
        if ($status !== '') {
            $builder->where('status', $status);
        }

        $templates = $this->enrichDocumentTemplates($builder->findAll());

        if ($q !== '') {
            $qLower = strtolower($q);
            $templates = array_values(array_filter($templates, static function ($item) use ($qLower) {
                return str_contains(strtolower((string) ($item['name'] ?? '')), $qLower)
                    || str_contains(strtolower((string) ($item['description'] ?? '')), $qLower)
                    || str_contains(strtolower((string) ($item['event_category'] ?? '')), $qLower);
            }));
        }

        $eventCategories = ['Sosialisasi', 'Seminar', 'Workshop', 'Lomba', 'Pelatihan', 'Lainnya'];

        return $this->render('pages/document_templates', [
            'title' => 'Template Dokumen',
            'active' => 'document-templates',
            'templates' => $templates,
            'activeDocType' => $activeDocType,
            'filters' => [
                'q' => $q,
                'category' => $category,
                'status' => $status,
            ],
            'eventCategories' => $eventCategories,
            'isAdminSystem' => session('user.role') === 'Admin Sistem',
        ]);
    }

    public function createDocumentTemplate()
    {
        if (session('user.role') !== 'Admin Sistem') {
            return redirect()->to(site_url('document-templates'))->with('error', 'Hanya Admin Sistem yang dapat menambah template dokumen.');
        }

        $name = trim((string) $this->request->getPost('name'));
        $docType = trim((string) $this->request->getPost('doc_type'));
        $eventCategory = trim((string) $this->request->getPost('event_category'));
        $description = trim((string) $this->request->getPost('description'));
        $status = trim((string) $this->request->getPost('status')) ?: 'active';
        if (strtolower($status) === 'aktif') {
            $status = 'active';
        } elseif (strtolower($status) === 'nonaktif') {
            $status = 'inactive';
        }

        if ($name === '') {
            return redirect()->back()->withInput()->with('error', 'Nama template wajib diisi.');
        }
        if (! in_array($docType, ['proposal', 'report'], true)) {
            $docType = 'proposal';
        }

        $storageDir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'templates';
        $publicDir = public_path('uploads/templates');
        if (! is_dir($storageDir)) {
            @mkdir($storageDir, 0775, true);
        }
        if (! is_dir($publicDir)) {
            @mkdir($publicDir, 0775, true);
        }

        $format = strtoupper(trim((string) $this->request->getPost('file_format')) ?: 'DOCX');
        $filePath = null;

        $file = $this->request->getFile('template_file');
        if ($file && $file->isValid()) {
            $ext = strtolower($file->getClientExtension() ?: pathinfo($file->getClientName(), PATHINFO_EXTENSION));
            $format = in_array($ext, ['doc', 'docx', 'pdf', 'dotx'], true) ? strtoupper($ext) : 'DOCX';
            $newName = 'template_' . $docType . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $file->move($storageDir, $newName);
            @copy($storageDir . DIRECTORY_SEPARATOR . $newName, $publicDir . DIRECTORY_SEPARATOR . $newName);
            $filePath = 'uploads/templates/' . $newName;
        }

        // Proses upload file .md atau input panduan .md untuk AI
        $mdContent = trim((string) $this->request->getPost('md_content'));
        $mdName = '';
        $mdPath = null;
        $mdFile = $this->request->getFile('md_file');
        if ($mdFile && $mdFile->isValid()) {
            $rawMd = @file_get_contents($mdFile->getTempName());
            if (is_string($rawMd) && trim($rawMd) !== '') {
                $mdContent = trim($rawMd);
            }
            $mdName = $mdFile->getClientName() ?: ('panduan_' . $docType . '.md');
        }
        if ($mdContent === '') {
            $mdContent = $this->defaultTemplateMarkdownGuide($docType, $name, $eventCategory ?: 'Semua', $description);
            $mdName = 'panduan_ai_' . $docType . '.md';
        }
        if ($mdContent !== '') {
            $mdSavedName = 'guide_' . $docType . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.md';
            @file_put_contents($storageDir . DIRECTORY_SEPARATOR . $mdSavedName, $mdContent);
            @file_put_contents($publicDir . DIRECTORY_SEPARATOR . $mdSavedName, $mdContent);
            $mdPath = 'uploads/templates/' . $mdSavedName;
            if ($mdName === '') {
                $mdName = $mdSavedName;
            }
        }

        $structureJson = json_encode([
            'md_path' => $mdPath,
            'md_name' => $mdName,
            'md_content' => $mdContent,
            'updated_at' => date('Y-m-d H:i:s'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $catSlug = strtolower(explode(' ', trim($eventCategory))[0] ?? 'lainnya');
        if (! in_array($catSlug, ['sosialisasi', 'seminar', 'lomba', 'lainnya'], true)) {
            $catSlug = 'lainnya';
        }
        $thumbnailPath = 'assets/img/templates/' . ($docType === 'report' ? 'report_' : 'proposal_') . $catSlug . '.svg';

        $model = new DocumentTemplateModel();
        $model->insert([
            'name' => $name,
            'doc_type' => $docType,
            'event_category' => $eventCategory ?: 'Semua',
            'description' => $description,
            'file_path' => $filePath,
            'file_format' => $format,
            'thumbnail_path' => $thumbnailPath,
            'structure_json' => $structureJson,
            'status' => $status,
            'created_by' => (int) session('user.id'),
        ]);

        return redirect()->to(site_url('document-templates?doc_type=' . $docType))->with('success', 'Template ' . ($docType === 'report' ? 'Laporan (LPJ)' : 'Proposal') . ' beserta panduan AI (.md) berhasil ditambahkan dan terhubung ke Konfigurasi Generate AI.');
    }

    public function updateDocumentTemplate($id)
    {
        if (session('user.role') !== 'Admin Sistem') {
            return redirect()->to(site_url('document-templates'))->with('error', 'Hanya Admin Sistem yang dapat mengedit template dokumen.');
        }

        $model = new DocumentTemplateModel();
        $template = $model->find((int) $id);
        if (! $template) {
            return redirect()->to(site_url('document-templates'))->with('error', 'Template tidak ditemukan.');
        }

        $name = trim((string) $this->request->getPost('name'));
        $docType = trim((string) $this->request->getPost('doc_type'));
        if (! in_array($docType, ['proposal', 'report'], true)) {
            $docType = (string) ($template['doc_type'] ?? 'proposal');
        }
        $eventCategory = trim((string) $this->request->getPost('event_category'));
        $description = trim((string) $this->request->getPost('description'));
        $status = trim((string) $this->request->getPost('status')) ?: ($template['status'] ?? 'active');
        if (strtolower($status) === 'aktif') {
            $status = 'active';
        } elseif (strtolower($status) === 'nonaktif') {
            $status = 'inactive';
        }

        $storageDir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'templates';
        $publicDir = public_path('uploads/templates');
        if (! is_dir($storageDir)) {
            @mkdir($storageDir, 0775, true);
        }
        if (! is_dir($publicDir)) {
            @mkdir($publicDir, 0775, true);
        }

        $updateData = [
            'name' => $name !== '' ? $name : $template['name'],
            'doc_type' => $docType,
            'event_category' => $eventCategory !== '' ? $eventCategory : $template['event_category'],
            'description' => $description,
            'status' => $status,
        ];

        $file = $this->request->getFile('template_file');
        if ($file && $file->isValid()) {
            $ext = strtolower($file->getClientExtension() ?: pathinfo($file->getClientName(), PATHINFO_EXTENSION));
            $updateData['file_format'] = in_array($ext, ['doc', 'docx', 'pdf', 'dotx'], true) ? strtoupper($ext) : 'DOCX';
            $newName = 'template_' . $docType . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $file->move($storageDir, $newName);
            @copy($storageDir . DIRECTORY_SEPARATOR . $newName, $publicDir . DIRECTORY_SEPARATOR . $newName);
            $updateData['file_path'] = 'uploads/templates/' . $newName;
        }

        $existingStruct = json_decode((string) ($template['structure_json'] ?? ''), true);
        if (! is_array($existingStruct)) {
            $existingStruct = [];
        }

        $mdContent = trim((string) $this->request->getPost('md_content'));
        $mdName = (string) ($existingStruct['md_name'] ?? '');
        $mdPath = $existingStruct['md_path'] ?? null;

        $mdFile = $this->request->getFile('md_file');
        if ($mdFile && $mdFile->isValid()) {
            $rawMd = @file_get_contents($mdFile->getTempName());
            if (is_string($rawMd) && trim($rawMd) !== '') {
                $mdContent = trim($rawMd);
            }
            $mdName = $mdFile->getClientName() ?: ('panduan_' . $docType . '.md');
        } elseif ($mdContent === '' && ! empty($existingStruct['md_content'])) {
            $mdContent = (string) $existingStruct['md_content'];
        }

        if ($mdContent !== '') {
            $mdSavedName = 'guide_' . $docType . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.md';
            @file_put_contents($storageDir . DIRECTORY_SEPARATOR . $mdSavedName, $mdContent);
            @file_put_contents($publicDir . DIRECTORY_SEPARATOR . $mdSavedName, $mdContent);
            $mdPath = 'uploads/templates/' . $mdSavedName;
            if ($mdName === '') {
                $mdName = 'panduan_ai_' . $docType . '.md';
            }
            $updateData['structure_json'] = json_encode([
                'md_path' => $mdPath,
                'md_name' => $mdName,
                'md_content' => $mdContent,
                'updated_at' => date('Y-m-d H:i:s'),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $model->update($template['id'], $updateData);

        return redirect()->to(site_url('document-templates?doc_type=' . $docType))->with('success', 'Template beserta panduan AI (.md) berhasil diperbarui.');
    }

    public function templateCoverLogo($id)
    {
        $template = (new DocumentTemplateModel())->find((int) $id);
        $raw = $this->extractTemplateLogoBinary($template);

        return $this->response
            ->setHeader('Content-Type', $raw['mime'])
            ->setHeader('Cache-Control', 'public, max-age=3600')
            ->setBody($raw['bytes']);
    }

    private function extractTemplateLogoBinary(?array $template = null): array
    {
        if (is_array($template) && ! empty($template['file_path']) && class_exists(\ZipArchive::class)) {
            $relPath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim((string) $template['file_path'], '/\\'));
            foreach ([WRITEPATH . $relPath, public_path($relPath)] as $fullPath) {
                if (is_file($fullPath)) {
                    $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
                    if (in_array($ext, ['docx', 'dotx'], true)) {
                        $zip = new \ZipArchive();
                        if ($zip->open($fullPath) === true) {
                            for ($i = 0; $i < $zip->numFiles; $i++) {
                                $entry = (string) $zip->getNameIndex($i);
                                if (preg_match('/^word\/media\/.+\.(png|jpe?g|gif)$/i', $entry, $m) === 1) {
                                    $bytes = $zip->getFromIndex($i);
                                    if (is_string($bytes) && $bytes !== '') {
                                        $zip->close();
                                        $imgExt = strtolower($m[1]);
                                        $mime = $imgExt === 'png' ? 'image/png' : ($imgExt === 'gif' ? 'image/gif' : 'image/jpeg');
                                        return ['bytes' => $bytes, 'mime' => $mime];
                                    }
                                }
                            }
                            $zip->close();
                        }
                    }
                }
            }
        }

        $fallbackLogo = public_path('assets/img/ubsi-logo.png');
        if (is_file($fallbackLogo)) {
            $bytes = (string) @file_get_contents($fallbackLogo);
            if ($bytes !== '') {
                return ['bytes' => $bytes, 'mime' => 'image/png'];
            }
        }

        // 1x1 transparent PNG fallback
        return [
            'bytes' => (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='),
            'mime' => 'image/png',
        ];
    }

    private function getTemplateLogoDataUri(?array $template = null): string
    {
        $raw = $this->extractTemplateLogoBinary($template);
        return 'data:' . $raw['mime'] . ';base64,' . base64_encode($raw['bytes']);
    }

    private function buildDocumentCoverHtml(string $type, array $event, ?array $template = null, string $customTheme = ''): string
    {
        $isProposal = $type === 'proposal';
        $docTitle = $isProposal ? 'PROPOSAL KEGIATAN' : 'LAPORAN PERTANGGUNGJAWABAN (LPJ) KEGIATAN';
        $eventTitle = htmlspecialchars((string) ($event['title'] ?? 'Kegiatan Resmi Kampus UBSI'));
        $campus = trim((string) ($event['campus_name'] ?? $event['campus'] ?? ''));
        if ($campus === '' || $campus === 'Belum ditentukan') {
            $campus = 'UBSI Kampus Pelaksana';
        }
        $campusEsc = htmlspecialchars($campus);
        $dateLabel = htmlspecialchars((string) ($event['date_range_label'] ?? $event['date'] ?? date('d F Y')));
        $location = htmlspecialchars((string) ($event['location'] ?? 'Kampus Pelaksana UBSI'));
        $category = (string) ($event['category'] ?? 'Sosialisasi');
        $themeText = trim($customTheme) !== ''
            ? $customTheme
            : ('Kegiatan ' . $category . ' & Pengembangan Kompetensi Kampus');
        $themeEsc = htmlspecialchars($themeText);
        $year = date('Y', strtotime((string) ($event['date'] ?? 'now'))) ?: date('Y');
        $logoDataUri = $this->getTemplateLogoDataUri($template);

        $html = '<div class="doc-cover-page ai-doc-cover" style="page-break-after:always; border-bottom:2px solid #2563eb; padding:16px 12px 22px; margin-bottom:20px; text-align:center;">';
        $html .= '  <div class="ai-doc-cover-brand" style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px; border-bottom:1.5px solid #2563eb; padding-bottom:8px;">';
        $html .= '    <strong style="font-size:12px; color:#1e3a8a; font-weight:900;">BSI GROUP</strong>';
        $html .= '    <span style="font-size:9.5px; color:#2563eb; font-weight:700;">Kampus Digital Kreatif</span>';
        $html .= '  </div>';
        $html .= '  <div style="font-size:16px; font-weight:900; color:#0f172a; margin:8px 0 4px; text-transform:uppercase; letter-spacing:0.5px;">' . $docTitle . '</div>';
        $html .= '  <div class="ai-doc-cover-event" style="font-size:13.5px; font-weight:800; color:#1d4ed8; margin:0 0 4px; line-height:1.35;">' . $eventTitle . '</div>';
        $html .= '  <div style="font-size:11px; font-weight:700; color:#475569; font-style:italic; margin:0 0 8px;">&ldquo;' . $themeEsc . '&rdquo;</div>';
        $html .= '  <div style="font-size:11px; font-weight:700; color:#0f172a; margin:0 0 14px;">' . $dateLabel . '</div>';
        $html .= '  <div style="margin:14px auto; text-align:center;">';
        $html .= '    <img class="doc-cover-logo-img" src="' . $logoDataUri . '" alt="Logo Cover" width="120" height="120" style="width:120px; height:120px; object-fit:contain; display:inline-block;">';
        $html .= '  </div>';
        $html .= '  <div class="ai-doc-cover-meta" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:8px 14px; display:inline-block; text-align:left; font-size:10.5px; margin:8px auto 14px; min-width:240px;">';
        $html .= '    <table style="width:100%; border-collapse:collapse; border:none;">';
        $html .= '      <tr><td style="border:none; padding:2px 4px; color:#64748b; width:65px;">Tanggal</td><td style="border:none; padding:2px 4px; font-weight:700; color:#0f172a;">: ' . $dateLabel . '</td></tr>';
        $html .= '      <tr><td style="border:none; padding:2px 4px; color:#64748b;">Lokasi</td><td style="border:none; padding:2px 4px; font-weight:700; color:#0f172a;">: ' . $location . '</td></tr>';
        $html .= '      <tr><td style="border:none; padding:2px 4px; color:#64748b;">Kampus</td><td style="border:none; padding:2px 4px; font-weight:700; color:#0f172a;">: ' . $campusEsc . '</td></tr>';
        $html .= '    </table>';
        $html .= '  </div>';
        $html .= '  <div style="margin-top:10px; padding-top:10px; border-top:1px solid #e2e8f0; text-align:center; line-height:1.4;">';
        $html .= '    <div style="font-size:11.5px; font-weight:900; color:#0f172a; text-transform:uppercase;">UNIVERSITAS BINA SARANA INFORMATIKA</div>';
        $html .= '    <div style="font-size:11px; font-weight:800; color:#1e40af; text-transform:uppercase;">' . $campusEsc . '</div>';
        $html .= '    <div style="font-size:10.5px; font-weight:800; color:#475569;">' . htmlspecialchars((string) $year) . '</div>';
        $html .= '  </div>';
        $html .= '</div>';

        return $html;
    }

    private function stripLeadingCoverFromAiMarkdown(string $rawAi): string
    {
        $trimmed = trim($rawAi);
        if ($trimmed === '') {
            return '';
        }

        // If AI output contains KATA PENGANTAR, DAFTAR ISI, or BAB I within the first 1800 characters,
        // strip any redundant plain-text cover block before it since we render the formatted Cover Page + Logo.
        if (preg_match('/^(?:[\s\S]{1,1800}?)(?=(?:^|\R)\s*(?:#{1,3}\s*)?(?:\*\*)?(?:KATA\s+PENGANTAR|DAFTAR\s+ISI|BAB\s+I\b))/iu', $trimmed, $m) === 1) {
            $prefix = $m[0];
            if (preg_match('/\b(?:PROPOSAL|LAPORAN|UNIVERSITAS|BSI|TAHUN|\d{4})\b/iu', $prefix) === 1) {
                $trimmed = ltrim(substr($trimmed, strlen($prefix)));
            }
        }

        return $trimmed;
    }

    private function stripDocumentCoverFromHtml(string $html): string
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return '';
        }

        // Remove leading doc-cover-page div if present
        if (str_contains($trimmed, 'doc-cover-page')) {
            if (preg_match('/<div\s+class="doc-body-page"[^>]*>([\s\S]*)<\/div>\s*$/i', $trimmed, $m) === 1) {
                return trim($m[1]);
            }
            $parts = preg_split('/<div\s+class="doc-body-page"[^>]*>/i', $trimmed, 2);
            if (count($parts) === 2) {
                return trim((string) preg_replace('/<\/div>\s*$/i', '', $parts[1]));
            }
        }

        return $trimmed;
    }

    private function ensureDocumentCoverHtml(string $html, string $type, array $event, ?array $template = null): string
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return $this->buildOfficialDocumentHtml($type, $event, (string) ($template['name'] ?? 'Template Resmi'), '', '', '', [], ['template' => $template]);
        }

        $hasCover = str_contains($trimmed, 'doc-cover-page') || str_contains($trimmed, 'ai-doc-cover');
        if ($hasCover) {
            // Ensure logo data URI is present inside the cover
            if (! str_contains($trimmed, 'doc-cover-logo-img') && ! str_contains($trimmed, '<img')) {
                $logoDataUri = $this->getTemplateLogoDataUri($template);
                $logoTag = '<div style="margin:14px auto; text-align:center;"><img class="doc-cover-logo-img" src="' . $logoDataUri . '" alt="Logo Cover" width="120" height="120" style="width:120px; height:120px; object-fit:contain; display:inline-block;"></div>';
                $trimmed = preg_replace('/(<div[^>]*class="[^"]*ai-doc-cover-meta[^"]*"[^>]*>)/i', $logoTag . '$1', $trimmed, 1) ?? ($logoTag . $trimmed);
            } elseif (preg_match('/<img[^>]*class="[^"]*doc-cover-logo-img[^"]*"[^>]*src="([^"]+)"/i', $trimmed, $m) === 1) {
                // Convert HTTP logo URL to data URI for offline Word/PDF portability
                if (! str_starts_with($m[1], 'data:image/')) {
                    $logoDataUri = $this->getTemplateLogoDataUri($template);
                    $trimmed = str_replace($m[1], $logoDataUri, $trimmed);
                }
            }

            return $trimmed;
        }

        return $this->buildDocumentCoverHtml($type, $event, $template) . "\n" . '<div class="doc-body-page">' . $trimmed . '</div>';
    }

    private function renderDocxTemplateRichHtml(string $docxPath, array $template): string
    {
        if (! class_exists(\ZipArchive::class) || ! is_file($docxPath)) {
            return '';
        }

        $zip = new \ZipArchive();
        if ($zip->open($docxPath) !== true) {
            return '';
        }

        $xml = (string) $zip->getFromName('word/document.xml');
        $relsXml = (string) $zip->getFromName('word/_rels/document.xml.rels');

        $relsMap = [];
        if ($relsXml !== '') {
            $relsDom = new \DOMDocument();
            if (@$relsDom->loadXML($relsXml)) {
                foreach ($relsDom->getElementsByTagName('Relationship') as $relNode) {
                    $rId = $relNode->getAttribute('Id');
                    $target = $relNode->getAttribute('Target');
                    if ($rId !== '' && $target !== '') {
                        $entryPath = 'word/' . ltrim($target, '/');
                        if (preg_match('/\.(png|jpe?g|gif)$/i', $entryPath, $m) === 1) {
                            $imgBytes = $zip->getFromName($entryPath);
                            if (is_string($imgBytes) && $imgBytes !== '') {
                                $ext = strtolower($m[1]);
                                $mime = $ext === 'png' ? 'image/png' : ($ext === 'gif' ? 'image/gif' : 'image/jpeg');
                                $relsMap[$rId] = 'data:' . $mime . ';base64,' . base64_encode($imgBytes);
                            }
                        }
                    }
                }
            }
        }
        $zip->close();

        if ($xml === '') {
            return '';
        }

        $dom = new \DOMDocument();
        if (! @$dom->loadXML($xml)) {
            return '';
        }

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $xpath->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
        $xpath->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');

        $coverItems = [];
        $bodyItems = [];
        $inCover = true;

        foreach ($xpath->query('//w:body/*') as $node) {
            if ($node->nodeName === 'w:p') {
                $texts = [];
                foreach ($xpath->query('.//w:t', $node) as $tNode) {
                    $texts[] = $tNode->nodeValue;
                }
                $line = trim(implode('', $texts));

                if ($inCover && preg_match('/^(?:KATA\s+PENGANTAR|DAFTAR\s+ISI|BAB\s+I\b)/iu', $line) === 1) {
                    $inCover = false;
                }

                $blips = $xpath->query('.//a:blip/@r:embed', $node);
                $imgHtml = '';
                if ($blips && $blips->length > 0) {
                    $rId = (string) $blips->item(0)->nodeValue;
                    $dataUri = $relsMap[$rId] ?? $this->getTemplateLogoDataUri($template);
                    $imgHtml = '<div style="margin:18px auto; text-align:center;"><img src="' . $dataUri . '" alt="Logo Template" width="140" height="140" style="width:140px; height:140px; object-fit:contain; display:inline-block;"></div>';
                }

                if ($line === '' && $imgHtml === '') {
                    continue;
                }

                $jcNode = $xpath->query('.//w:pPr/w:jc/@w:val', $node)->item(0);
                $jc = $jcNode ? (string) $jcNode->nodeValue : '';
                $align = match ($jc) {
                    'center' => 'center',
                    'right' => 'right',
                    'both' => 'justify',
                    default => ($inCover ? 'center' : 'left'),
                };

                $isBold = $xpath->query('.//w:b', $node)->length > 0;
                $szNode = $xpath->query('.//w:sz/@w:val', $node)->item(0);
                $halfPts = $szNode ? (int) $szNode->nodeValue : 24;
                $fontPx = max(12, min(24, (int) round($halfPts * 0.65)));

                $escaped = htmlspecialchars($line);
                $escaped = preg_replace('/(\{\{[^}]+\}\})/', '<span style="background:#fef3c7; color:#92400e; padding:1px 5px; border-radius:4px; font-family:monospace; font-weight:700;">$1</span>', $escaped) ?? $escaped;
                if (str_starts_with($line, '[AI]')) {
                    $escaped = '<span style="display:block; background:#eff6ff; color:#1d4ed8; border-left:3px solid #2563eb; padding:6px 10px; border-radius:6px; font-size:12px;">' . $escaped . '</span>';
                }

                $pHtml = '';
                if ($line !== '') {
                    $style = 'margin:6px 0; text-align:' . $align . '; font-size:' . $fontPx . 'px;' . ($isBold ? ' font-weight:800; color:#0f172a;' : '');
                    $pHtml .= '<p style="' . $style . '">' . $escaped . '</p>';
                }
                if ($imgHtml !== '') {
                    $pHtml .= $imgHtml;
                }

                if ($inCover) {
                    $coverItems[] = $pHtml;
                } else {
                    $bodyItems[] = $pHtml;
                }
            } elseif ($node->nodeName === 'w:tbl') {
                $inCover = false;
                $tblHtml = '<table style="width:100%; border-collapse:collapse; margin:12px 0; font-size:12px;">';
                foreach ($xpath->query('./w:tr', $node) as $rIdx => $tr) {
                    $tblHtml .= '<tr>';
                    foreach ($xpath->query('./w:tc', $tr) as $tc) {
                        $cellLines = [];
                        foreach ($xpath->query('./w:p', $tc) as $cp) {
                            $cTexts = [];
                            foreach ($xpath->query('.//w:t', $cp) as $ct) {
                                $cTexts[] = $ct->nodeValue;
                            }
                            $cLine = trim(implode('', $cTexts));
                            if ($cLine !== '') {
                                $cEsc = htmlspecialchars($cLine);
                                $cEsc = preg_replace('/(\{\{[^}]+\}\})/', '<span style="background:#fef3c7; color:#92400e; padding:1px 4px; border-radius:4px; font-family:monospace; font-weight:700;">$1</span>', $cEsc) ?? $cEsc;
                                $cellLines[] = $cEsc;
                            }
                        }
                        $tag = $rIdx === 0 ? 'th' : 'td';
                        $bg = $rIdx === 0 ? 'background:#f1f5f9; font-weight:700;' : '';
                        $tblHtml .= '<' . $tag . ' style="border:1px solid #cbd5e1; padding:7px 9px; vertical-align:top; ' . $bg . '">' . implode('<br>', $cellLines) . '</' . $tag . '>';
                    }
                    $tblHtml .= '</tr>';
                }
                $tblHtml .= '</table>';
                $bodyItems[] = $tblHtml;
            }
        }

        if ($coverItems === [] && $bodyItems === []) {
            return '';
        }

        $out = '';
        if ($coverItems !== []) {
            $out .= '<div class="doc-cover-page" style="border:2px solid #bfdbfe; background:#ffffff; border-radius:12px; padding:28px 20px; margin-bottom:24px; text-align:center; box-shadow:0 4px 12px rgba(37,99,235,0.06);">';
            $out .= '<div style="font-size:10.5px; font-weight:800; color:#2563eb; text-transform:uppercase; letter-spacing:1px; margin-bottom:14px;">Halaman Cover Template (Format &amp; Logo Dipertahankan)</div>';
            $out .= implode("\n", $coverItems);
            $out .= '</div>';
        }
        $out .= '<div class="doc-body-page">' . implode("\n", $bodyItems) . '</div>';

        return $out;
    }

    public function previewDocumentTemplate($id)
    {
        $template = (new DocumentTemplateModel())->find((int) $id);
        if (! $template) {
            return redirect()->to(site_url('document-templates'))->with('error', 'Template dokumen tidak ditemukan.');
        }

        $enriched = $this->enrichDocumentTemplates([$template])[0];
        $docType = (string) ($enriched['doc_type'] ?? 'proposal');
        $docTypeLabel = $docType === 'report' ? 'Laporan (LPJ)' : 'Proposal';
        $mdContent = (string) ($enriched['md_content'] ?? '');
        if ($mdContent === '') {
            $mdContent = $this->defaultTemplateMarkdownGuide($docType, (string) ($enriched['name'] ?? 'Template'), (string) ($enriched['event_category'] ?? 'Semua'), (string) ($enriched['description'] ?? ''));
        }

        $sampleEvent = [
            'title' => 'Contoh Kegiatan: ' . ($enriched['name'] ?? 'Event Kampus UBSI'),
            'campus' => 'Universitas Bina Sarana Informatika',
            'campus_name' => 'Universitas Bina Sarana Informatika',
            'date_range_label' => date('d F Y'),
            'location' => 'Aula / Auditorium Kampus UBSI',
            'category' => (string) ($enriched['event_category'] ?? 'Sosialisasi'),
            'pic_name' => (string) (session('user.name') ?: 'Koordinator Pelaksana'),
            'pic_phone' => '0812-3456-7890',
        ];

        $richDocxHtml = '';
        $relPath = trim((string) ($enriched['file_path'] ?? ''));
        if ($relPath !== '') {
            $normRel = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($relPath, '/\\'));
            foreach ([WRITEPATH . $normRel, public_path($normRel)] as $candPath) {
                if (is_file($candPath)) {
                    $richDocxHtml = $this->renderDocxTemplateRichHtml($candPath, $enriched);
                    if ($richDocxHtml !== '') {
                        break;
                    }
                }
            }
        }

        if ($richDocxHtml !== '') {
            $previewDocHtml = $richDocxHtml;
        } else {
            $extractedDocText = $this->extractUploadedDocumentTemplateRecord($enriched);
            $previewDocHtml = $extractedDocText !== ''
                ? ($this->buildDocumentCoverHtml($docType, $sampleEvent, $enriched) . $this->markdownToWordHtml($extractedDocText))
                : $this->buildOfficialDocumentHtml($docType, $sampleEvent, (string) ($enriched['name'] ?? 'Template Resmi'), '', '', '', [], ['md_guide' => $mdContent, 'template' => $enriched]);
        }

        $mdHtml = $this->markdownToWordHtml($mdContent);
        $tplNameEsc = htmlspecialchars((string) ($enriched['name'] ?? 'Template Dokumen'));
        $catEsc = htmlspecialchars((string) ($enriched['event_category'] ?? 'Semua'));
        $fmtEsc = htmlspecialchars((string) ($enriched['file_format'] ?? 'DOCX'));
        $downloadUrl = site_url('document-templates/' . (int) $enriched['id'] . '/download');
        $downloadMdUrl = site_url('document-templates/' . (int) $enriched['id'] . '/download-md');
        $generateUrl = site_url('documents/generate?type=' . urlencode($docType) . '&template_id=' . (int) $enriched['id']);
        $backUrl = site_url('document-templates?doc_type=' . urlencode($docType));

        $html = '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8">';
        $html .= '<meta name="viewport" content="width=device-width, initial-scale=1">';
        $html .= '<title>Preview Template: ' . $tplNameEsc . '</title>';
        $html .= '<style>';
        $html .= 'body { font-family: "Segoe UI", Inter, Arial, sans-serif; background:#f1f5f9; color:#0f172a; margin:0; padding:0; }';
        $html .= '.topbar { background:#0f172a; color:#fff; padding:14px 24px; display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:12px; position:sticky; top:0; z-index:50; box-shadow:0 4px 12px rgba(0,0,0,0.15); }';
        $html .= '.btn { display:inline-flex; align-items:center; gap:6px; padding:8px 14px; border-radius:8px; font-size:12.5px; font-weight:700; text-decoration:none; border:1px solid #334155; color:#fff; background:#1e293b; cursor:pointer; }';
        $html .= '.btn:hover { background:#334155; }';
        $html .= '.btn-primary { background:#2563eb; border-color:#2563eb; } .btn-primary:hover { background:#1d4ed8; }';
        $html .= '.btn-emerald { background:#059669; border-color:#059669; } .btn-emerald:hover { background:#047857; }';
        $html .= '.container { max-width:1280px; margin:24px auto; padding:0 20px; display:grid; grid-template-columns: 1.35fr 1fr; gap:20px; align-items:start; }';
        $html .= '@media (max-width: 960px) { .container { grid-template-columns: 1fr; } }';
        $html .= '.panel { background:#fff; border:1px solid #cbd5e1; border-radius:14px; box-shadow:0 4px 16px rgba(15,23,42,0.06); overflow:hidden; }';
        $html .= '.panel-head { background:#f8fafc; border-bottom:1px solid #e2e8f0; padding:14px 20px; display:flex; justify-content:space-between; align-items:center; }';
        $html .= '.panel-body { padding:24px; font-size:13px; line-height:1.65; color:#1e293b; overflow-x:auto; }';
        $html .= '.badge { display:inline-block; padding:3px 9px; border-radius:999px; font-size:11px; font-weight:700; background:#e0e7ff; color:#1e1b4b; }';
        $html .= '.md-pre { background:#0f172a; color:#e2e8f0; padding:14px; border-radius:10px; font-family:monospace; font-size:12px; white-space:pre-wrap; line-height:1.55; margin-top:12px; max-height:360px; overflow-y:auto; }';
        $html .= 'table { width:100%; border-collapse:collapse; margin:10px 0; } th, td { border:1px solid #cbd5e1; padding:6px 8px; font-size:12px; } th { background:#f1f5f9; }';
        $html .= '@media print { .topbar, .md-column { display:none !important; } .container { display:block; margin:0; padding:0; } .panel { border:none; box-shadow:none; } }';
        $html .= '</style></head><body>';
        $html .= '<div class="topbar">';
        $html .= '  <div>';
        $html .= '    <div style="font-size:11px; color:#94a3b8; font-weight:700; text-transform:uppercase;">Preview Template &amp; Panduan AI (.md) • ' . htmlspecialchars($docTypeLabel) . '</div>';
        $html .= '    <div style="font-size:16px; font-weight:800;">' . $tplNameEsc . ' <span class="badge" style="margin-left:6px;">' . $catEsc . ' • ' . $fmtEsc . '</span></div>';
        $html .= '  </div>';
        $html .= '  <div style="display:flex; flex-wrap:wrap; gap:8px;">';
        $html .= '    <a class="btn" href="' . $backUrl . '">&larr; Kembali ke Template</a>';
        $html .= '    <a class="btn" href="' . $downloadUrl . '">⬇ Download Template (' . $fmtEsc . ')</a>';
        $html .= '    <a class="btn" href="' . $downloadMdUrl . '">⬇ Download Panduan (.MD)</a>';
        $html .= '    <button type="button" class="btn" onclick="window.print()">🖨 Cetak / PDF</button>';
        $html .= '    <a class="btn btn-emerald" href="' . $generateUrl . '">✨ Gunakan di Generate AI &rarr;</a>';
        $html .= '  </div>';
        $html .= '</div>';
        $html .= '<div class="container">';
        $html .= '  <div class="panel">';
        $html .= '    <div class="panel-head"><strong style="font-size:14px;">📄 Preview Cover, Logo &amp; Struktur Dokumen (' . htmlspecialchars($docTypeLabel) . ')</strong><span class="badge">' . ($richDocxHtml !== '' ? 'Cover & Logo File .DOCX' : 'Layout Standar Template') . '</span></div>';
        $html .= '    <div class="panel-body">' . $previewDocHtml . '</div>';
        $html .= '  </div>';
        $html .= '  <div class="panel md-column">';
        $html .= '    <div class="panel-head"><strong style="font-size:14px;">🤖 Panduan Instruksi AI (.md)</strong><a class="btn btn-primary" style="padding:4px 10px; font-size:11px;" href="' . $downloadMdUrl . '">⬇ Unduh .MD</a></div>';
        $html .= '    <div class="panel-body">';
        $html .= '      <div style="font-size:12px; color:#475569; margin-bottom:10px;">Panduan <code>.md</code> ini dibaca langsung oleh Gemini AI saat menyusun ' . htmlspecialchars($docTypeLabel) . ' agar memahami aturan pengisian setiap bab, variabel, dan tabel:</div>';
        $html .= '      <div style="border:1px solid #e2e8f0; border-radius:10px; padding:14px; background:#f8fafc;">' . $mdHtml . '</div>';
        $html .= '      <div style="font-size:11.5px; font-weight:700; color:#475569; margin-top:14px;">Raw Markdown (.md):</div>';
        $html .= '      <div class="md-pre">' . htmlspecialchars($mdContent) . '</div>';
        $html .= '    </div>';
        $html .= '  </div>';
        $html .= '</div>';
        $html .= '</body></html>';

        return $this->response
            ->setHeader('Content-Type', 'text/html; charset=utf-8')
            ->setBody($html);
    }

    public function downloadDocumentTemplate($id)
    {
        $template = (new DocumentTemplateModel())->find((int) $id);
        if (! $template) {
            return redirect()->to(site_url('document-templates'))->with('error', 'Template dokumen tidak ditemukan.');
        }

        $relPath = trim((string) ($template['file_path'] ?? ''));
        if ($relPath !== '') {
            $normalizedRel = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($relPath, '/\\'));
            $candidates = [
                WRITEPATH . $normalizedRel,
                public_path($normalizedRel),
            ];
            foreach ($candidates as $fullPath) {
                if (is_file($fullPath)) {
                    $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION)) ?: 'docx';
                    $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) ($template['name'] ?? 'template')) . '.' . $ext;
                    $mime = match ($ext) {
                        'pdf' => 'application/pdf',
                        'doc' => 'application/msword',
                        default => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    };

                    return response()->download($fullPath, $safeName, ['Content-Type' => $mime]);
                }
            }
        }

        // Fallback: generate a downloadable Word (.doc) file from the template structure & .md guide
        $enriched = $this->enrichDocumentTemplates([$template])[0];
        $docType = (string) ($enriched['doc_type'] ?? 'proposal');
        $mdContent = (string) ($enriched['md_content'] ?? '');
        if ($mdContent === '') {
            $mdContent = $this->defaultTemplateMarkdownGuide($docType, (string) ($enriched['name'] ?? 'Template'), (string) ($enriched['event_category'] ?? 'Semua'), (string) ($enriched['description'] ?? ''));
        }
        $sampleEvent = [
            'title' => (string) ($enriched['name'] ?? 'Template Kegiatan UBSI'),
            'campus' => 'Universitas Bina Sarana Informatika',
            'campus_name' => 'Universitas Bina Sarana Informatika',
            'date_range_label' => date('d F Y'),
            'location' => 'Kampus Pelaksana UBSI',
            'category' => (string) ($enriched['event_category'] ?? 'Sosialisasi'),
            'pic_name' => 'Ketua Pelaksana / PIC',
            'pic_phone' => '0812-xxxx-xxxx',
        ];
        $htmlContent = $this->buildOfficialDocumentHtml($docType, $sampleEvent, (string) ($enriched['name'] ?? 'Template Resmi'), '', '', '', [], ['md_guide' => $mdContent]);
        $wordHtml = $this->buildNativeDocxBinary($docType, 'TEMPLATE', $htmlContent, $sampleEvent, $enriched);
        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) ($enriched['name'] ?? 'Template_Dokumen')) . '.docx';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $safeName . '"')
            ->setHeader('Cache-Control', 'max-age=0')
            ->setBody($wordHtml);
    }

    public function downloadDocumentTemplateMd($id)
    {
        $template = (new DocumentTemplateModel())->find((int) $id);
        if (! $template) {
            return redirect()->to(site_url('document-templates'))->with('error', 'Template dokumen tidak ditemukan.');
        }

        $enriched = $this->enrichDocumentTemplates([$template])[0];
        $docType = (string) ($enriched['doc_type'] ?? 'proposal');
        $mdContent = (string) ($enriched['md_content'] ?? '');
        if ($mdContent === '') {
            $mdContent = $this->defaultTemplateMarkdownGuide(
                $docType,
                (string) ($enriched['name'] ?? 'Template Dokumen'),
                (string) ($enriched['event_category'] ?? 'Semua'),
                (string) ($enriched['description'] ?? '')
            );
        }

        $safeName = 'panduan_ai_' . strtolower(preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) ($enriched['name'] ?? $docType))) . '.md';

        return $this->response
            ->setHeader('Content-Type', 'text/markdown; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $safeName . '"')
            ->setHeader('Cache-Control', 'max-age=0')
            ->setBody($mdContent);
    }

    private function ensureDefaultDocumentTemplates(): void
    {
        try {
            $model = new DocumentTemplateModel();
            $existingReport = $model->where('doc_type', 'report')->orderBy('id', 'ASC')->first();
            $mdGuide = $this->defaultTemplateMarkdownGuide(
                'report',
                (string) ($existingReport['name'] ?? 'TEMPLATE LAPORAN (LPJ) EVENT UBSI'),
                'Semua',
                'Standar resmi Laporan Pertanggungjawaban (LPJ) pelaksanaan kegiatan dan realisasi anggaran kampus UBSI.'
            );
            if (! $existingReport) {
                $model->insert([
                    'name' => 'TEMPLATE LAPORAN (LPJ) EVENT UBSI',
                    'doc_type' => 'report',
                    'event_category' => 'Semua',
                    'description' => 'Standar resmi Laporan Pertanggungjawaban (LPJ) pelaksanaan kegiatan dan realisasi anggaran kampus UBSI.',
                    'file_path' => null,
                    'file_format' => 'DOCX',
                    'thumbnail_path' => 'assets/img/templates/report_sosialisasi.svg',
                    'structure_json' => json_encode([
                        'md_path' => null,
                        'md_name' => 'panduan_ai_report.md',
                        'md_content' => $mdGuide,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'status' => 'active',
                    'created_by' => (int) (session('user.id') ?: 1),
                ]);
            } elseif (($existingReport['name'] ?? '') === 'TEMPLATE LAPORAN (LPJ) EVENT UBSI') {
                $struct = json_decode((string) ($existingReport['structure_json'] ?? ''), true);
                if (! is_array($struct)) {
                    $struct = [];
                }
                $oldMd = (string) ($struct['md_content'] ?? '');
                if ($oldMd === '' || (str_contains($oldMd, '## Aturan Pengisian untuk AI') && ! str_contains($oldMd, '{{TEMA_KEGIATAN}}'))) {
                    $struct['md_name'] = $struct['md_name'] ?? 'panduan_ai_report.md';
                    $struct['md_content'] = $mdGuide;
                    $struct['updated_at'] = date('Y-m-d H:i:s');
                    $model->update((int) $existingReport['id'], [
                        'structure_json' => json_encode($struct, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ]);
                }
            }
        } catch (\Throwable) {
            // Ignore if table not migrated yet
        }
    }

    private function enrichDocumentTemplates(array $templates): array
    {
        foreach ($templates as &$tpl) {
            $struct = json_decode((string) ($tpl['structure_json'] ?? ''), true);
            if (! is_array($struct)) {
                $struct = [];
            }
            $mdContent = trim((string) ($struct['md_content'] ?? ''));
            $mdPath = trim((string) ($struct['md_path'] ?? ''));
            if ($mdContent === '' && $mdPath !== '') {
                $normMd = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($mdPath, '/\\'));
                foreach ([WRITEPATH . $normMd, public_path($normMd)] as $cand) {
                    if (is_file($cand)) {
                        $raw = @file_get_contents($cand);
                        if (is_string($raw) && trim($raw) !== '') {
                            $mdContent = trim($raw);
                            break;
                        }
                    }
                }
            }

            $relFile = trim((string) ($tpl['file_path'] ?? ''));
            $hasFile = false;
            if ($relFile !== '') {
                $normFile = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($relFile, '/\\'));
                $hasFile = is_file(WRITEPATH . $normFile) || is_file(public_path($normFile));
            }

            $docType = (string) ($tpl['doc_type'] ?? 'proposal');
            $defaultMd = $this->defaultTemplateMarkdownGuide(
                $docType,
                (string) ($tpl['name'] ?? 'Template'),
                (string) ($tpl['event_category'] ?? 'Semua'),
                (string) ($tpl['description'] ?? '')
            );

            $tpl['has_custom_md'] = $mdContent !== '';
            $tpl['md_content'] = $mdContent !== '' ? $mdContent : $defaultMd;
            $tpl['md_name'] = (string) ($struct['md_name'] ?? ($mdContent !== '' ? ('panduan_' . $docType . '.md') : 'panduan_standar_' . $docType . '.md'));
            $tpl['has_file'] = $hasFile;
            $tpl['cover_logo_url'] = site_url('document-templates/' . (int) ($tpl['id'] ?? 0) . '/logo');
        }
        unset($tpl);

        return $templates;
    }

    private function defaultTemplateMarkdownGuide(string $docType, string $name, string $category, string $description = ''): string
    {
        $isReport = $docType === 'report';
        $typeLabel = $isReport ? 'Laporan Pertanggungjawaban (LPJ) Kegiatan' : 'Proposal Kegiatan';

        if ($isReport) {
            return implode("\n", [
                '# Panduan Pengisian Template Laporan UBSI — ' . $name,
                '',
                'File template: `Template_Laporan_UBSI.docx`',
                'Setiap isian ditandai dengan placeholder berbentuk `{{NAMA_FIELD}}`. Placeholder yang sama (mis. `{{TEMA_KEGIATAN}}`) muncul di beberapa tempat dan harus diisi dengan teks yang sama.',
                '',
                '## Daftar placeholder',
                '',
                '### Data singkat (isi dari input pengguna)',
                '| Placeholder | Isi | Contoh |',
                '|---|---|---|',
                '| `{{TEMA_KEGIATAN}}` | Judul/tema kegiatan (muncul di sampul, kata pengantar, Bab II) | Digitalisasi Pembelajaran untuk Mewujudkan Pembelajaran Interaktif dan Inovatif |',
                '| `{{TANGGAL_KEGIATAN}}` | Tanggal di sampul | 14 Oktober 2026 |',
                '| `{{TAHUN}}` | Tahun (sampul & footer) | 2026 |',
                '| `{{HARI}}` | Hari pelaksanaan | Rabu |',
                '| `{{TANGGAL}}` | Tanggal pelaksanaan | 14 Oktober 2026 |',
                '| `{{TEMPAT}}` | Lokasi | SMA Adisucipto |',
                '| `{{WAKTU}}` | Jam pelaksanaan | 08.00 – 15.00 WIB |',
                '| `{{PESERTA}}` | Deskripsi peserta | siswa dan guru SMA Adisucipto |',
                '| `{{JUMLAH_PESERTA}}` | Angka saja | 8 |',
                '| `{{SUPERVISI}}` | Nama + gelar | Ir. Eri Bayu Pratama, M.Kom, IPP |',
                '| `{{KETUA_PELAKSANA}}` | Nama + gelar | Weiskhy Steven Dharmawan, M.Kom |',
                '| `{{PEMBICARA_1}}`, `{{PEMBICARA_2}}` | Nama + gelar (tambah/hapus baris bila jumlah pembicara berbeda) | Deni Risdiansyah, M.Kom |',
                '| `{{TANGGAL_LAPORAN}}` | Tanggal laporan dibuat (setelah "Pontianak,") | 17 Oktober 2026 |',
                '| `{{NAMA_KEPALA_DICO}}` | Nama penandatangan "Kepala DICO" | Weiskhy Steven Dharmawan, M.Kom |',
                '',
                '### Narasi (dibuat AI berdasarkan tema)',
                '| Placeholder | Isi yang diharapkan |',
                '|---|---|',
                '| `{{LATAR_BELAKANG_1}}` … `_5` | 5 paragraf (4–5 kalimat masing-masing): (1) perkembangan teknologi & konteks tema, (2) masalah/tantangan di lapangan, (3) solusi terkait tema, (4) peran DICO + tema kegiatan, (5) harapan untuk peserta |',
                '| `{{TUJUAN_1}}` … `_5` | 5 poin tujuan, satu kalimat, diawali kata kerja (Meningkatkan, Memberikan, Membantu, ...) |',
                '| `{{MANFAAT_1}}` … `_5` | 5 poin manfaat bagi peserta, 1 kalimat |',
                '| `{{INDIKATOR_A}}` | Indikator pemahaman/keterampilan peserta, diukur melalui post-test/kuesioner |',
                '| `{{INDIKATOR_B}}` | Indikator kepuasan, mis. respons "Baik"/"Sangat Baik" dari minimal 85% peserta |',
                '| `{{PROSES_PELAKSANAAN}}` | 1 paragraf: tanggal/jam/tempat, sesi materi + pemateri, workshop praktik, diskusi/tanya jawab, dokumentasi & evaluasi |',
                '| `{{EVALUASI_1}}` … `_3` | Poin evaluasi/saran (hapus baris yang tidak dipakai) |',
                '| `{{PRESS_RELEASE}}` | Press release 3–5 paragraf (opsional, bisa dibuat AI) |',
                '',
                '### Lampiran (diisi manual)',
                'Teks dalam kurung siku `[Sisipkan ...]` diganti dengan foto dokumentasi, tabel penggunaan dana, dan daftar registrasi peserta.',
                '',
                '### Yang tetap (tidak diubah)',
                'Nama komunitas (DICO), UBSI Kampus Kota Pontianak, Kata Pengantar (kecuali tema), Penutup, nama Kepala Kampus dan Ka. DMER. Tanda tangan dikosongkan; sisakan ruang untuk TTD/stempel.',
                '',
                '## Prompt siap pakai',
                '> Kamu adalah penulis laporan kegiatan resmi. Isi template laporan `Template_Laporan_UBSI.docx` untuk event berikut.',
                '> **Tema/Judul:** …',
                '> **Hari/Tanggal:** …',
                '> **Tempat:** …',
                '> **Waktu:** …',
                '> **Peserta:** … (jumlah: …)',
                '> **Pembicara:** …',
                '> **Supervisi / Ketua Pelaksana:** …',
                '> **Tanggal laporan:** …',
                '> **Catatan evaluasi (opsional):** …',
                '> Aturan: gunakan bahasa Indonesia formal dan baku, sudut pandang "kami", ikuti panjang dan struktur tiap placeholder pada panduan. Jangan mengarang data angka, nama, atau hasil yang tidak saya berikan; jika kurang, tulis `[ISI MANUAL]`. Pertahankan format dokumen (font, spasi, penomoran) dan ganti semua placeholder `{{...}}`.',
                '',
                '## Catatan',
                '- **Daftar Isi** memakai nomor halaman manual. Setelah terisi, periksa dan sesuaikan nomor halamannya.',
                '- Awal setiap bab otomatis mulai di halaman baru, sehingga tidak ada halaman kosong meski isi bertambah.',
            ]);
        }

        return implode("\n", [
            '# Panduan Instruksi AI (.md) — ' . $name,
            '',
            '- **Jenis Dokumen**: ' . $typeLabel,
            '- **Kategori Event**: ' . ($category ?: 'Semua Jenis Event'),
            '- **Deskripsi Template**: ' . ($description ?: 'Standar resmi Proposal pengajuan kegiatan kampus UBSI.'),
            '',
            '## Aturan Pengisian untuk AI',
            '1. **Halaman Cover & Identitas Proposal**: Cantumkan judul proposal, nama kegiatan (`{{judul_event}}`), tanggal (`{{tanggal}}`), lokasi (`{{lokasi}}`), kampus pelaksana (`{{kampus}}`), dan PIC.',
            '2. **BAB I Pendahuluan**:',
            '   - **A. Latar Belakang**: Hubungkan urgensi kegiatan dengan peningkatan kualitas pendidikan tinggi, literasi digital, dan penjaringan mahasiswa baru UBSI.',
            '   - **B. Tujuan Kegiatan** & **C. Manfaat Kegiatan** (Bagi Siswa/Peserta, Bagi Sekolah/Mitra, Bagi Universitas).',
            '   - **D. Sasaran Peserta**: Rincikan target peserta dan estimasi kuota partisipan.',
            '3. **BAB II Konsep, Kepanitiaan & Rundown Acara**:',
            '   - **E. Konsep & Bentuk Kegiatan**: Jelaskan metode pelaksanaan sesuai brief user.',
            '   - **F. Susunan Panitia Pelaksana**: Tabel berisi No, Jabatan, Nama Petugas/PIC, dan Deskripsi Tanggung Jawab.',
            '   - **G. Rundown Susunan Acara**: Tabel berisi Waktu, Durasi, Agenda Kegiatan, dan Keterangan/PIC.',
            '   - **H. Indikator Keberhasilan**: Target kehadiran dan konversi kuisioner/prospek CRM.',
            '4. **BAB III Rencana Anggaran Biaya (RAB)**:',
            '   - **I. Tabel RAB**: No, Pos Anggaran/Item, Volume, Satuan, Harga Satuan, Total (Rp), dan Total Anggaran yang Dibutuhkan.',
            '5. **BAB IV Penutup & Lembar Pengesahan**:',
            '   - **J. Penutup** dan tanda tangan **Ketua Pelaksana / PIC** serta **Kepala Kampus UBSI**.',
        ]);
    }

    public function deleteDocumentTemplate($id)
    {
        if (session('user.role') !== 'Admin Sistem') {
            return redirect()->to(site_url('document-templates'))->with('error', 'Hanya Admin Sistem yang dapat menghapus template dokumen.');
        }

        $model = new DocumentTemplateModel();
        $template = $model->find((int) $id);
        if (! $template) {
            return redirect()->to(site_url('document-templates'))->with('error', 'Template tidak ditemukan.');
        }

        $docType = $template['doc_type'] ?? 'proposal';
        $model->delete($template['id']);

        return redirect()->to(site_url('document-templates?type=' . $docType))->with('success', 'Template berhasil dihapus.');
    }

    public function sharedDocuments()
    {
        $roleName = (string) session('user.role');
        $normRole = strtolower($this->normalizedRoleName($roleName));
        $isAdmin = in_array($normRole, ['admin sistem', 'super admin', 'dmer', 'admin'], true);

        $q = trim((string) $this->request->getGet('q'));
        $category = trim((string) $this->request->getGet('category'));
        $format = strtolower(trim((string) $this->request->getGet('format')));
        $status = trim((string) $this->request->getGet('status'));
        $sort = trim((string) $this->request->getGet('sort')) ?: 'newest';

        $model = new \App\Models\SharedDocumentModel();
        $builder = (new \App\Models\SharedDocumentModel());

        if (! $isAdmin) {
            $builder = $builder->where('status', 'active');
        } elseif ($status !== '') {
            $builder = $builder->where('status', $status);
        }

        if ($category !== '') {
            $builder = $builder->where('category', $category);
        }

        if ($format !== '') {
            if ($format === 'word') {
                $builder = $builder->whereIn('file_extension', ['doc', 'docx', 'dotx']);
            } elseif ($format === 'excel') {
                $builder = $builder->whereIn('file_extension', ['xls', 'xlsx', 'csv']);
            } elseif ($format === 'ppt') {
                $builder = $builder->whereIn('file_extension', ['ppt', 'pptx']);
            } elseif ($format === 'archive') {
                $builder = $builder->whereIn('file_extension', ['zip', 'rar', '7z', 'tar', 'gz']);
            } elseif ($format === 'image') {
                $builder = $builder->whereIn('file_extension', ['jpg', 'jpeg', 'png', 'webp', 'gif']);
            } else {
                $builder = $builder->where('file_extension', $format);
            }
        }

        switch ($sort) {
            case 'popular':
                $builder = $builder->orderBy('download_count', 'DESC')->orderBy('id', 'DESC');
                break;
            case 'oldest':
                $builder = $builder->orderBy('id', 'ASC');
                break;
            case 'name_asc':
                $builder = $builder->orderBy('title', 'ASC');
                break;
            case 'name_desc':
                $builder = $builder->orderBy('title', 'DESC');
                break;
            case 'size_desc':
                $builder = $builder->orderBy('file_size', 'DESC');
                break;
            case 'newest':
            default:
                $builder = $builder->orderBy('id', 'DESC');
                break;
        }

        $allDocs = $builder->findAll();

        if ($q !== '') {
            $qLower = strtolower($q);
            $allDocs = array_values(array_filter($allDocs, static function ($doc) use ($qLower) {
                return str_contains(strtolower((string) ($doc['title'] ?? '')), $qLower)
                    || str_contains(strtolower((string) ($doc['file_name'] ?? '')), $qLower)
                    || str_contains(strtolower((string) ($doc['description'] ?? '')), $qLower)
                    || str_contains(strtolower((string) ($doc['category'] ?? '')), $qLower)
                    || str_contains(strtolower((string) ($doc['uploader_name'] ?? '')), $qLower);
            }));
        }

        // Aggregate statistics
        $allActiveDocs = (new \App\Models\SharedDocumentModel())->where('status', 'active')->findAll();
        $totalActiveCount = count($allActiveDocs);
        $totalDownloads = 0;
        $totalBytes = 0;
        $activeCategories = [];
        foreach ($allActiveDocs as $d) {
            $totalDownloads += (int) ($d['download_count'] ?? 0);
            $totalBytes += (int) ($d['file_size'] ?? 0);
            if (! empty($d['category'])) {
                $activeCategories[$d['category']] = true;
            }
        }

        $availableCategories = [
            'Panduan & SOP',
            'Template & Format',
            'SK & Regulasi',
            'Brosur & Materi Promosi',
            'Dokumen Akreditasi',
            'Formulir & Administrasi',
            'Lainnya',
        ];

        foreach ($allDocs as &$doc) {
            $bytes = (int) ($doc['file_size'] ?? 0);
            if ($bytes >= 1048576) {
                $doc['formatted_size'] = round($bytes / 1048576, 2) . ' MB';
            } elseif ($bytes >= 1024) {
                $doc['formatted_size'] = round($bytes / 1024, 1) . ' KB';
            } else {
                $doc['formatted_size'] = $bytes . ' B';
            }
            $ext = strtolower((string) ($doc['file_extension'] ?? ''));
            $doc['can_preview'] = in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'txt'], true);
        }
        unset($doc);

        return $this->render('pages/shared_documents', [
            'title' => 'Pusat Unduhan & Dokumen',
            'active' => 'shared-documents',
            'documents' => $allDocs,
            'isAdmin' => $isAdmin,
            'stats' => [
                'total_documents' => $totalActiveCount,
                'total_downloads' => $totalDownloads,
                'total_bytes' => $totalBytes,
                'categories_count' => count($activeCategories),
            ],
            'categories' => $availableCategories,
            'filters' => [
                'q' => $q,
                'category' => $category,
                'format' => $format,
                'status' => $status,
                'sort' => $sort,
            ],
        ]);
    }

    public function uploadSharedDocument()
    {
        $roleName = (string) session('user.role');
        $normRole = strtolower($this->normalizedRoleName($roleName));
        $isAdmin = in_array($normRole, ['admin sistem', 'super admin', 'dmer', 'admin'], true);

        if (! $isAdmin) {
            return redirect()->to(site_url('shared-documents'))->with('error', 'Hanya Admin yang berwenang untuk mengupload dokumen.');
        }

        $title = trim((string) $this->request->getPost('title'));
        $category = trim((string) $this->request->getPost('category')) ?: 'Lainnya';
        $description = trim((string) $this->request->getPost('description'));
        $status = in_array($this->request->getPost('status'), ['active', 'archived'], true) ? $this->request->getPost('status') : 'active';

        if ($title === '') {
            return redirect()->back()->withInput()->with('error', 'Judul dokumen wajib diisi.');
        }

        $file = $this->request->getFile('document_file');
        if (! $file || ! $file->isValid() || $file->hasMoved()) {
            return redirect()->back()->withInput()->with('error', 'File dokumen wajib dipilih dan harus valid.');
        }

        $targetDir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'shared_documents';
        if (! is_dir($targetDir)) {
            @mkdir($targetDir, 0775, true);
        }

        $origName = $file->getClientName();
        $ext = strtolower($file->getClientExtension() ?: pathinfo($origName, PATHINFO_EXTENSION));
        $safeSlug = preg_replace('/[^a-zA-Z0-9_-]+/', '-', strtolower($title)) ?: 'dokumen';
        $safeSlug = substr(trim($safeSlug, '-'), 0, 50);
        $fileName = 'shared-' . $safeSlug . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(3)) . '.' . $ext;

        $file->move($targetDir, $fileName, true);
        $fullPath = $targetDir . DIRECTORY_SEPARATOR . $fileName;
        $fileSize = is_file($fullPath) ? filesize($fullPath) : $file->getSize();
        $mimeType = $file->getClientMimeType() ?: 'application/octet-stream';

        $model = new \App\Models\SharedDocumentModel();
        $model->insert([
            'title' => $title,
            'category' => $category,
            'description' => $description,
            'file_path' => 'uploads/shared_documents/' . $fileName,
            'file_name' => $origName,
            'file_size' => $fileSize,
            'file_extension' => $ext,
            'mime_type' => $mimeType,
            'download_count' => 0,
            'status' => $status,
            'uploaded_by' => (int) session('user.id'),
            'uploader_name' => (string) (session('user.name') ?? 'Admin'),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to(site_url('shared-documents'))->with('success', 'Dokumen "' . $title . '" berhasil diunggah dan siap diunduh oleh seluruh user.');
    }

    public function updateSharedDocument($id)
    {
        $roleName = (string) session('user.role');
        $normRole = strtolower($this->normalizedRoleName($roleName));
        $isAdmin = in_array($normRole, ['admin sistem', 'super admin', 'dmer', 'admin'], true);

        if (! $isAdmin) {
            return redirect()->to(site_url('shared-documents'))->with('error', 'Hanya Admin yang berwenang mengubah dokumen.');
        }

        $model = new \App\Models\SharedDocumentModel();
        $doc = $model->find((int) $id);
        if (! $doc) {
            return redirect()->to(site_url('shared-documents'))->with('error', 'Dokumen tidak ditemukan.');
        }

        $title = trim((string) $this->request->getPost('title'));
        $category = trim((string) $this->request->getPost('category')) ?: ($doc['category'] ?? 'Lainnya');
        $description = trim((string) $this->request->getPost('description'));
        $status = in_array($this->request->getPost('status'), ['active', 'archived'], true) ? $this->request->getPost('status') : ($doc['status'] ?? 'active');

        if ($title === '') {
            return redirect()->back()->with('error', 'Judul dokumen tidak boleh kosong.');
        }

        $updateData = [
            'title' => $title,
            'category' => $category,
            'description' => $description,
            'status' => $status,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        $file = $this->request->getFile('document_file');
        if ($file && $file->isValid() && ! $file->hasMoved()) {
            $targetDir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'shared_documents';
            if (! is_dir($targetDir)) {
                @mkdir($targetDir, 0775, true);
            }

            $oldPath = WRITEPATH . str_replace('/', DIRECTORY_SEPARATOR, (string) $doc['file_path']);
            if (is_file($oldPath)) {
                @unlink($oldPath);
            }

            $origName = $file->getClientName();
            $ext = strtolower($file->getClientExtension() ?: pathinfo($origName, PATHINFO_EXTENSION));
            $safeSlug = preg_replace('/[^a-zA-Z0-9_-]+/', '-', strtolower($title)) ?: 'dokumen';
            $safeSlug = substr(trim($safeSlug, '-'), 0, 50);
            $fileName = 'shared-' . $safeSlug . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(3)) . '.' . $ext;

            $file->move($targetDir, $fileName, true);
            $fullPath = $targetDir . DIRECTORY_SEPARATOR . $fileName;

            $updateData['file_path'] = 'uploads/shared_documents/' . $fileName;
            $updateData['file_name'] = $origName;
            $updateData['file_size'] = is_file($fullPath) ? filesize($fullPath) : $file->getSize();
            $updateData['file_extension'] = $ext;
            $updateData['mime_type'] = $file->getClientMimeType() ?: 'application/octet-stream';
        }

        $model->update((int) $id, $updateData);

        return redirect()->to(site_url('shared-documents'))->with('success', 'Data dokumen berhasil diperbarui.');
    }

    public function deleteSharedDocument($id)
    {
        $roleName = (string) session('user.role');
        $normRole = strtolower($this->normalizedRoleName($roleName));
        $isAdmin = in_array($normRole, ['admin sistem', 'super admin', 'dmer', 'admin'], true);

        if (! $isAdmin) {
            return redirect()->to(site_url('shared-documents'))->with('error', 'Hanya Admin yang berwenang menghapus dokumen.');
        }

        $model = new \App\Models\SharedDocumentModel();
        $doc = $model->find((int) $id);
        if (! $doc) {
            return redirect()->to(site_url('shared-documents'))->with('error', 'Dokumen tidak ditemukan.');
        }

        $filePath = WRITEPATH . str_replace('/', DIRECTORY_SEPARATOR, (string) $doc['file_path']);
        if (is_file($filePath)) {
            @unlink($filePath);
        }

        $model->delete((int) $id);

        return redirect()->to(site_url('shared-documents'))->with('success', 'Dokumen "' . $doc['title'] . '" berhasil dihapus.');
    }

    public function toggleSharedDocumentStatus($id)
    {
        $roleName = (string) session('user.role');
        $normRole = strtolower($this->normalizedRoleName($roleName));
        $isAdmin = in_array($normRole, ['admin sistem', 'super admin', 'dmer', 'admin'], true);

        if (! $isAdmin) {
            return redirect()->to(site_url('shared-documents'))->with('error', 'Hanya Admin yang berwenang mengubah status dokumen.');
        }

        $model = new \App\Models\SharedDocumentModel();
        $doc = $model->find((int) $id);
        if (! $doc) {
            return redirect()->to(site_url('shared-documents'))->with('error', 'Dokumen tidak ditemukan.');
        }

        $newStatus = ($doc['status'] ?? 'active') === 'active' ? 'archived' : 'active';
        $model->update((int) $id, ['status' => $newStatus, 'updated_at' => date('Y-m-d H:i:s')]);

        $statusLabel = $newStatus === 'active' ? 'diaktifkan kembali' : 'diarsipkan';
        return redirect()->to(site_url('shared-documents'))->with('success', 'Status dokumen berhasil ' . $statusLabel . '.');
    }

    public function downloadSharedDocument($id)
    {
        $model = new \App\Models\SharedDocumentModel();
        $doc = $model->find((int) $id);
        if (! $doc) {
            return redirect()->to(site_url('shared-documents'))->with('error', 'Dokumen yang diminta tidak ditemukan.');
        }

        $roleName = (string) session('user.role');
        $normRole = strtolower($this->normalizedRoleName($roleName));
        $isAdmin = in_array($normRole, ['admin sistem', 'super admin', 'dmer', 'admin'], true);

        if (($doc['status'] ?? 'active') === 'archived' && ! $isAdmin) {
            return redirect()->to(site_url('shared-documents'))->with('error', 'Dokumen ini sedang diarsipkan oleh Admin.');
        }

        $fullPath = WRITEPATH . str_replace('/', DIRECTORY_SEPARATOR, (string) $doc['file_path']);
        if (! is_file($fullPath)) {
            $publicFallback = FCPATH . str_replace('/', DIRECTORY_SEPARATOR, (string) $doc['file_path']);
            if (is_file($publicFallback)) {
                $fullPath = $publicFallback;
            } else {
                return redirect()->to(site_url('shared-documents'))->with('error', 'Berkas fisik dokumen tidak ditemukan di server.');
            }
        }

        $model->update((int) $id, [
            'download_count' => (int) ($doc['download_count'] ?? 0) + 1,
        ]);

        $downloadName = ! empty($doc['file_name']) ? $doc['file_name'] : basename($fullPath);

        return $this->response->download($fullPath, null)->setFileName($downloadName);
    }

    public function previewSharedDocument($id)
    {
        $model = new \App\Models\SharedDocumentModel();
        $doc = $model->find((int) $id);
        if (! $doc) {
            return redirect()->to(site_url('shared-documents'))->with('error', 'Dokumen tidak ditemukan.');
        }

        $fullPath = WRITEPATH . str_replace('/', DIRECTORY_SEPARATOR, (string) $doc['file_path']);
        if (! is_file($fullPath)) {
            $publicFallback = FCPATH . str_replace('/', DIRECTORY_SEPARATOR, (string) $doc['file_path']);
            if (is_file($publicFallback)) {
                $fullPath = $publicFallback;
            } else {
                return redirect()->to(site_url('shared-documents'))->with('error', 'Berkas fisik tidak ditemukan di server.');
            }
        }

        $ext = strtolower((string) ($doc['file_extension'] ?? pathinfo($fullPath, PATHINFO_EXTENSION)));
        $mimeMap = [
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'txt' => 'text/plain',
        ];

        if (! isset($mimeMap[$ext])) {
            return $this->downloadSharedDocument($id);
        }

        $mimeType = $mimeMap[$ext];
        $downloadName = ! empty($doc['file_name']) ? $doc['file_name'] : basename($fullPath);

        return $this->response
            ->setHeader('Content-Type', $mimeType)
            ->setHeader('Content-Disposition', 'inline; filename="' . addslashes($downloadName) . '"')
            ->setBody(file_get_contents($fullPath));
    }

    public function aiGenerateDocument()
    {
        $this->ensureDefaultDocumentTemplates();

        $eventIdentifier = trim((string) ($this->request->getGet('event') ?: $this->request->getGet('code') ?: $this->request->getGet('event_id')));
        $type = trim((string) $this->request->getGet('type')) ?: 'proposal';
        if (! in_array($type, ['proposal', 'report'], true)) {
            $type = 'proposal';
        }

        $eventModel = new EventModel();
        $event = null;
        if ($eventIdentifier !== '') {
            $event = $eventModel->withCreator()->where('events.code', $eventIdentifier)->first();
            if (! $event && is_numeric($eventIdentifier)) {
                $event = $eventModel->withCreator()->where('events.id', (int) $eventIdentifier)->first();
            }
            if (! $event) {
                $event = $eventModel->findByCode($eventIdentifier);
            }
            if (! $event && is_numeric($eventIdentifier)) {
                $event = $eventModel->find((int) $eventIdentifier);
            }
        }

        if (! $event) {
            $event = $eventModel->withCreator()->orderBy('id', 'DESC')->first();
        }

        if ($event) {
            $event = $this->normalizeEvent($event);
        } else {
            $event = [
                'id' => 'EVT-3835',
                'db_id' => 1,
                'code' => 'EVT-3835',
                'title' => 'Sosialisasi PMB dan BJU di SMAN 1 Sungai Kakap',
                'campus' => 'UBSI Kampus Pontianak',
                'campus_name' => 'UBSI Kampus Pontianak',
                'date_range_label' => '13 Januari 2025',
                'location' => 'SMAN 1 Sungai Kakap',
                'category' => 'Sosialisasi',
                'pic_name' => 'John Doe',
                'pic_phone' => '0812-3456-7890',
            ];
        }

        $templates = (new DocumentTemplateModel())
            ->where('doc_type', $type)
            ->whereIn('status', ['active', 'Aktif', 'aktif'])
            ->orderBy('id', 'DESC')
            ->findAll();

        if (empty($templates)) {
            $templates = (new DocumentTemplateModel())
                ->where('doc_type', $type)
                ->orderBy('id', 'DESC')
                ->findAll();
        }

        $templates = $this->enrichDocumentTemplates($templates);

        $selectedTemplateId = (int) ($this->request->getGet('template_id') ?: ($templates[0]['id'] ?? 0));
        $activeTemplate = $templates[0] ?? null;
        foreach ($templates as $tplItem) {
            if ((int) ($tplItem['id'] ?? 0) === $selectedTemplateId) {
                $activeTemplate = $tplItem;
                break;
            }
        }

        $eventId = (int) ($event['db_id'] ?? $event['id'] ?? 0);
        $existingDocument = null;
        if ($type === 'report') {
            $existingDocument = (new ReportModel())->where('event_id', $eventId)->first();
        } else {
            $existingDocument = (new ProposalModel())->where('event_id', $eventId)->first();
        }

        $rawExisting = trim((string) ($existingDocument['content'] ?? ''));
        if ($rawExisting !== '' && (stripos($rawExisting, 'Proposal otomatis dibuat dari data event') !== false || mb_strlen(strip_tags($rawExisting)) < 100)) {
            $rawExisting = '';
        }

        $coverHtml = $this->buildDocumentCoverHtml($type, $event, $activeTemplate);
        $coverLogoDataUri = $this->getTemplateLogoDataUri($activeTemplate);
        $initialBodyHtml = $rawExisting !== ''
            ? $this->stripDocumentCoverFromHtml($this->markdownToWordHtml($rawExisting))
            : '';

        $allEventsRaw = (new EventModel())->withCreator()->orderBy('id', 'DESC')->findAll();
        $allEvents = array_map(fn ($ev) => $this->normalizeEvent($ev), $allEventsRaw);

        return $this->render('pages/document_ai_generate', [
            'title' => 'Generate ' . ($type === 'proposal' ? 'Proposal' : 'Laporan') . ' dengan AI',
            'active' => 'documents',
            'event' => $event,
            'allEvents' => $allEvents,
            'templates' => $templates,
            'selectedDocType' => $type,
            'selectedTemplateId' => $selectedTemplateId,
            'existingDocument' => $existingDocument,
            'initialContent' => $initialBodyHtml,
            'initialBodyHtml' => $initialBodyHtml,
            'coverHtml' => $coverHtml,
            'coverLogoDataUri' => $coverLogoDataUri,
            'isAdminSystem' => session('user.role') === 'Admin Sistem',
        ]);
    }

    public function aiProcessGenerateDocument()
    {
        $eventId = (int) ($this->request->getPost('event_id') ?: 0);
        $type = trim((string) ($this->request->getPost('type') ?: 'proposal'));
        if (! in_array($type, ['proposal', 'report'], true)) {
            $type = 'proposal';
        }

        $templateId = (int) ($this->request->getPost('template_id') ?: 0);
        $template = $templateId > 0 ? (new DocumentTemplateModel())->find($templateId) : null;
        if (! $template) {
            $template = (new DocumentTemplateModel())
                ->where('doc_type', $type)
                ->whereIn('status', ['active', 'Aktif', 'aktif'])
                ->orderBy('id', 'DESC')
                ->first();
        }
        $templateName = $template['name'] ?? ($type === 'proposal' ? 'Template Proposal Standar' : 'Template Laporan Standar');

        $event = (new EventModel())->withCreator()->find($eventId);
        if (! $event) {
            $event = (new EventModel())->withCreator()->orderBy('id', 'DESC')->first();
        }
        $event = $event ? $this->normalizeEvent($event) : [];

        $postedCampus = trim((string) $this->request->getPost('campus'));
        if ($postedCampus !== '') {
            $event['campus'] = $postedCampus;
            $event['campus_name'] = $postedCampus;
        }

        $goals = trim((string) $this->request->getPost('goals'));
        $target = trim((string) $this->request->getPost('target_participants'));
        $customBrief = trim((string) $this->request->getPost('custom_brief'));
        $sections = (array) ($this->request->getPost('sections') ?: []);

        $resolvedTemplate = $this->resolveDocumentTemplateForAi($type, $event, [], (int) ($template['id'] ?? $templateId));
        if (! empty($resolvedTemplate['name'])) {
            $templateName = $resolvedTemplate['name'];
        }

        $structure = [
            'Tujuan kegiatan' => $goals,
            'Sasaran peserta' => $target,
            'Catatan tambahan' => $customBrief,
        ];
        if (! empty($sections)) {
            $structure['Bagian dokumen yang wajib disertakan'] = implode(', ', $sections);
        }

        $coverHtml = $this->buildDocumentCoverHtml($type, $event, $template);
        $service = new GeminiDocumentService();
        $bodyHtml = '';

        if ($service->isConfigured()) {
            try {
                $rawAi = $service->generateDocument($type, $event, (string) ($resolvedTemplate['content'] ?? ''), $structure, $resolvedTemplate);
                $cleanedAi = $this->stripLeadingCoverFromAiMarkdown($rawAi);
                $bodyHtml = $this->stripDocumentCoverFromHtml($this->markdownToWordHtml($cleanedAi));
            } catch (\Throwable $e) {
                $fullFallback = $this->buildOfficialDocumentHtml($type, $event, $templateName, $goals, $target, $customBrief, $sections, $resolvedTemplate);
                $bodyHtml = $this->stripDocumentCoverFromHtml($fullFallback);
            }
        } else {
            $fullFallback = $this->buildOfficialDocumentHtml($type, $event, $templateName, $goals, $target, $customBrief, $sections, $resolvedTemplate);
            $bodyHtml = $this->stripDocumentCoverFromHtml($fullFallback);
        }

        return $this->response->setJSON([
            'ok' => true,
            'cover_html' => $coverHtml,
            'content_html' => $bodyHtml,
            'template_name' => $templateName,
            'has_md_guide' => ! empty($resolvedTemplate['md_guide']),
            'type' => $type,
        ]);
    }

    public function aiSaveGeneratedDocument()
    {
        $eventId = (int) ($this->request->getPost('event_id') ?: 0);
        $type = trim((string) ($this->request->getPost('type') ?: 'proposal'));
        if (! in_array($type, ['proposal', 'report'], true)) {
            $type = 'proposal';
        }

        $templateId = (int) ($this->request->getPost('template_id') ?: 0);
        $template = $templateId > 0 ? (new DocumentTemplateModel())->find($templateId) : null;
        if (! $template) {
            $template = (new DocumentTemplateModel())
                ->where('doc_type', $type)
                ->whereIn('status', ['active', 'Aktif', 'aktif'])
                ->orderBy('id', 'DESC')
                ->first();
        }
        $templateName = $template['name'] ?? ($type === 'proposal' ? 'Template Proposal Standar' : 'Template Laporan Standar');

        $content = (string) $this->request->getPost('content');
        if (trim($content) === '') {
            return $this->response->setJSON(['ok' => false, 'message' => 'Konten dokumen kosong.']);
        }

        $eventRaw = (new EventModel())->withCreator()->find($eventId);
        if (! $eventRaw) {
            $eventRaw = (new EventModel())->withCreator()->orderBy('id', 'DESC')->first();
        }
        if (! $eventRaw) {
            return $this->response->setJSON(['ok' => false, 'message' => 'Event tidak ditemukan.']);
        }

        $normalizedEvent = $this->normalizeEvent($eventRaw);
        $code = (string) ($eventRaw['code'] ?? 'EVT-' . $eventRaw['id']);

        $fullContent = $this->ensureDocumentCoverHtml($content, $type, $normalizedEvent, $template);
        $generatedPath = $this->writeGeneratedDocument($type, $code, $fullContent, $normalizedEvent, $template);

        if ($type === 'report') {
            $report = $this->ensureReportRecord((int) $eventRaw['id']);
            (new ReportModel())->update($report['id'], [
                'document_link' => $generatedPath,
                'realization_status' => 'Review Admin',
                'notes' => 'Laporan (LPJ) dibuat menggunakan AI dengan ' . $templateName . ' pada ' . date('d M Y H:i'),
            ]);
        } else {
            $doc = $this->ensureDocumentRecord('proposal', (int) $eventRaw['id']);
            (new ProposalModel())->update($doc['id'], [
                'content' => $fullContent,
                'template_name' => $templateName,
                'generated_path' => $generatedPath,
                'document_link' => $generatedPath,
                'generated_at' => date('Y-m-d H:i:s'),
                'ai_model' => 'Gemini Document Generator',
                'ai_notes' => 'Proposal dibuat menggunakan AI dengan ' . $templateName . ' pada ' . date('d M Y H:i'),
                'status' => 'Review Admin',
            ]);
        }

        $this->syncChecklistDocumentUpload((int) $eventRaw['id'], $type, $generatedPath);
        $this->updateEventProgressFromChecklist((int) $eventRaw['id']);

        return $this->response->setJSON([
            'ok' => true,
            'message' => 'Dokumen ' . ($type === 'report' ? 'Laporan (LPJ)' : 'Proposal') . ' (.docx per-halaman beserta cover & logo) berhasil disimpan ke Dokumen Event dengan status "Review Admin".',
            'redirect_url' => site_url('documents?type=' . $type),
        ]);
    }

    public function aiExportWordDocument()
    {
        $eventId = (int) ($this->request->getPost('event_id') ?: $this->request->getGet('event_id') ?: 0);
        $type = trim((string) ($this->request->getPost('type') ?: $this->request->getGet('type') ?: 'proposal'));
        if (! in_array($type, ['proposal', 'report'], true)) {
            $type = 'proposal';
        }
        $templateId = (int) ($this->request->getPost('template_id') ?: $this->request->getGet('template_id') ?: 0);
        $template = $templateId > 0 ? (new DocumentTemplateModel())->find($templateId) : null;
        if (! $template) {
            $template = (new DocumentTemplateModel())
                ->where('doc_type', $type)
                ->whereIn('status', ['active', 'Aktif', 'aktif'])
                ->orderBy('id', 'DESC')
                ->first();
        }

        $eventRaw = (new EventModel())->withCreator()->find($eventId);
        if (! $eventRaw) {
            $eventRaw = (new EventModel())->withCreator()->orderBy('id', 'DESC')->first();
        }
        $normalizedEvent = $eventRaw ? $this->normalizeEvent($eventRaw) : [];
        $code = (string) ($eventRaw['code'] ?? 'EVT-' . $eventId);

        $postedContent = trim((string) ($this->request->getPost('content') ?? ''));
        $content = $postedContent;

        if ($content === '') {
            $doc = $type === 'report'
                ? (new ReportModel())->where('event_id', $eventId)->first()
                : (new ProposalModel())->where('event_id', $eventId)->first();
            $content = (string) ($doc['content'] ?? '');
        }

        if (trim($content) === '' || stripos($content, 'Proposal otomatis dibuat dari data event') !== false) {
            $content = $this->buildOfficialDocumentHtml($type, $normalizedEvent, (string) ($template['name'] ?? 'Template Resmi'), '', '', '', [], ['template' => $template]);
        } else {
            $content = $this->ensureDocumentCoverHtml($this->markdownToWordHtml($content), $type, $normalizedEvent, $template);
        }

        $docxBinary = $this->buildNativeDocxBinary($type, $code, $content, $normalizedEvent, $template);
        $fileName = ucfirst($type) . '_' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $code) . '.docx';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"')
            ->setHeader('Cache-Control', 'max-age=0')
            ->setBody($docxBinary);
    }

    public function aiExportPdfDocument()
    {
        $eventId = (int) ($this->request->getPost('event_id') ?: $this->request->getGet('event_id') ?: 0);
        $type = trim((string) ($this->request->getPost('type') ?: $this->request->getGet('type') ?: 'proposal'));
        if (! in_array($type, ['proposal', 'report'], true)) {
            $type = 'proposal';
        }
        $templateId = (int) ($this->request->getPost('template_id') ?: $this->request->getGet('template_id') ?: 0);
        $template = $templateId > 0 ? (new DocumentTemplateModel())->find($templateId) : null;
        if (! $template) {
            $template = (new DocumentTemplateModel())
                ->where('doc_type', $type)
                ->whereIn('status', ['active', 'Aktif', 'aktif'])
                ->orderBy('id', 'DESC')
                ->first();
        }

        $eventRaw = (new EventModel())->withCreator()->find($eventId);
        if (! $eventRaw) {
            $eventRaw = (new EventModel())->withCreator()->orderBy('id', 'DESC')->first();
        }
        $normalizedEvent = $eventRaw ? $this->normalizeEvent($eventRaw) : [];
        $title = (string) ($normalizedEvent['title'] ?? 'Dokumen Event');

        $postedContent = trim((string) ($this->request->getPost('content') ?? ''));
        $content = $postedContent;

        if ($content === '') {
            $doc = $type === 'report'
                ? (new ReportModel())->where('event_id', $eventId)->first()
                : (new ProposalModel())->where('event_id', $eventId)->first();
            $content = (string) ($doc['content'] ?? '');
        }

        if (trim($content) === '' || stripos($content, 'Proposal otomatis dibuat dari data event') !== false) {
            $content = $this->buildOfficialDocumentHtml($type, $normalizedEvent, (string) ($template['name'] ?? 'Template Resmi'), '', '', '', [], ['template' => $template]);
        } else {
            $content = $this->ensureDocumentCoverHtml($this->markdownToWordHtml($content), $type, $normalizedEvent, $template);
        }

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8">';
        $html .= '<title>' . htmlspecialchars(ucfirst($type) . ' - ' . $title) . '</title>';
        $html .= '<style>';
        $html .= '@page { size: A4; margin: 2.2cm; }';
        $html .= 'body { font-family: "Times New Roman", "Segoe UI", Arial, sans-serif; font-size: 12pt; line-height: 1.6; color: #0f172a; background:#fff; margin:0; padding:20px; }';
        $html .= '.print-bar { background:#2563eb; color:#fff; padding:10px 16px; border-radius:6px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:center; font-family: "Segoe UI", Arial, sans-serif; font-size:13px; }';
        $html .= '.print-btn { background:#fff; color:#2563eb; font-weight:700; border:none; padding:8px 16px; border-radius:4px; cursor:pointer; }';
        $html .= '.doc-cover-page { page-break-after: always; }';
        $html .= '.page-break { page-break-before: always; }';
        $html .= 'h1, h2, h4 { page-break-before: always; page-break-after: avoid; }';
        $html .= '.doc-body-page > h1:first-child, .doc-body-page > h2:first-child, .doc-body-page > h4:first-child { page-break-before: auto; }';
        $html .= 'table { width:100%; border-collapse:collapse; margin:10px 0; } th, td { border:1px solid #94a3b8; padding:6px 8px; } th { background:#eff6ff; }';
        $html .= '@media print { .print-bar { display:none; } body { padding:0; } }';
        $html .= '</style></head><body>';
        $html .= '<div class="print-bar"><span>Dokumen Resmi UBSI - Format Per Halaman A4 (Cover &amp; Logo Dipertahankan)</span><button class="print-btn" onclick="window.print()">Cetak / Simpan PDF</button></div>';
        $html .= $content;
        $html .= '<script>window.onload = function() { setTimeout(function(){ window.print(); }, 600); };</script>';
        $html .= '</body></html>';

        return $this->response
            ->setHeader('Content-Type', 'text/html; charset=utf-8')
            ->setBody($html);
    }

    private function buildOfficialDocumentHtml(string $type, array $event, string $templateName, string $goals = '', string $target = '', string $customBrief = '', array $sections = [], array $resolvedTemplate = []): string
    {
        $isProposal = $type === 'proposal';
        $docTitle = $isProposal ? 'PROPOSAL KEGIATAN' : 'LAPORAN PERTANGGUNGJAWABAN (LPJ) KEGIATAN';
        $eventTitle = htmlspecialchars((string) ($event['title'] ?? 'Sosialisasi PMB dan BJU di SMAN 1 Sungai Kakap'));
        $campus = htmlspecialchars((string) ($event['campus_name'] ?? $event['campus'] ?? 'UBSI Kampus Pontianak'));
        $dateLabel = htmlspecialchars((string) ($event['date_range_label'] ?? $event['date'] ?? date('d F Y')));
        $location = htmlspecialchars((string) ($event['location'] ?? 'SMAN 1 Sungai Kakap'));
        $category = htmlspecialchars((string) ($event['category'] ?? 'Sosialisasi'));
        $picName = htmlspecialchars((string) ($event['pic_name'] ?? 'John Doe'));
        $picPhone = htmlspecialchars((string) ($event['pic_phone'] ?? '0812-3456-7890'));

        $goalsText = htmlspecialchars($goals !== '' ? $goals : 'Menjelaskan program PMB, Beasiswa Jalur Undangan (BJU), dan memperkenalkan kampus UBSI kepada siswa kelas XII.');
        $targetText = htmlspecialchars($target !== '' ? $target : 'Siswa kelas XII, guru BK, dan perwakilan sekolah.');
        $customBriefText = htmlspecialchars($customBrief);

        $shouldInclude = function(string $secKey) use ($sections): bool {
            return empty($sections) || in_array($secKey, $sections, true);
        };

        $html = '';

        // Cover Page (Preserves cover format & logo)
        $tplForCover = $resolvedTemplate['template'] ?? null;
        $html .= $this->buildDocumentCoverHtml($type, $event, is_array($tplForCover) ? $tplForCover : null);

        // Content Pages
        $html .= '<div class="doc-body-page" style="padding:20px 24px; font-size:13px; line-height:1.7; color:#1e293b;">';

        if (! $isProposal) {
            $eventTime = htmlspecialchars((string) ($event['time'] ?? '08.00 – 15.00 WIB'));
            $html .= '<div style="margin-bottom:22px;">';
            $html .= '  <h3 style="font-size:15px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">KATA PENGANTAR</h3>';
            $html .= '  <p style="text-align:justify; margin:0;">Puji syukur kami panjatkan ke hadirat Tuhan Yang Maha Esa atas terselenggaranya kegiatan <strong>' . $eventTitle . '</strong> di ' . $location . ' dengan lancar dan tertib. Laporan kegiatan ini kami susun sebagai bentuk pertanggungjawaban pelaksanaan program serta bahan evaluasi untuk peningkatan kualitas kegiatan berikutnya di lingkungan ' . $campus . '.</p>';
            $html .= '</div>';

            $html .= '<h2 style="font-size:16px; font-weight:800; color:#0f172a; margin:16px 0 12px;">BAB I PENDAHULUAN</h2>';

            if ($shouldInclude('latar_belakang')) {
                $html .= '<div style="margin-bottom:20px;">';
                $html .= '  <h3 style="font-size:14.5px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">1.1 Latar Belakang</h3>';
                $html .= '  <p style="text-align:justify; margin:0 0 8px;">Perkembangan teknologi informasi dan digitalisasi menuntut lembaga pendidikan serta generasi muda untuk terus beradaptasi dengan kompetensi abad ke-21. Transformasi ini mendorong perguruan tinggi berperan aktif memperluas literasi digital sekaligus memperkenalkan peluang pendidikan tinggi yang relevan bagi masyarakat dan sekolah mitra.</p>';
                $html .= '  <p style="text-align:justify; margin:0 0 8px;">Di lapangan, masih banyak calon peserta didik maupun mitra sekolah yang membutuhkan pendampingan teknis, pemaparan terstruktur, serta informasi langsung mengenai jalur studi lanjut dan beasiswa. Tanpa jembatan komunikasi yang efektif, potensi siswa sering kali belum terarah secara optimal sesuai minat dan kebutuhan industri.</p>';
                $html .= '  <p style="text-align:justify; margin:0 0 8px;">Sebagai solusi atas kebutuhan tersebut, kegiatan <strong>' . $eventTitle . '</strong> dirancang untuk menghadirkan pemaparan materi interaktif, diskusi aplikatif, serta sesi konsultasi langsung mengenai program pengembangan diri dan kuliah di Universitas Bina Sarana Informatika (UBSI).</p>';
                $html .= '  <p style="text-align:justify; margin:0 0 8px;">Melalui peran aktif tim pelaksana dan ' . $campus . ', kegiatan ini telah direalisasikan pada ' . $dateLabel . ' bertempat di ' . $location . ' sebagai wujud kontribusi nyata tridarma perguruan tinggi dan penguatan jejaring kemitraan sekolah.</p>';
                $html .= '  <p style="text-align:justify; margin:0;">Kami berharap laporan pelaksanaan ini dapat menjadi dokumentasi resmi, referensi pengukuran capaian KPI Markom, serta pijakan perbaikan berkelanjutan bagi program kemitraan UBSI di masa mendatang.</p>';
                $html .= '</div>';
            }

            if ($shouldInclude('tujuan')) {
                $html .= '<div style="margin-bottom:20px;">';
                $html .= '  <h3 style="font-size:14.5px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">1.2 Tujuan Kegiatan</h3>';
                $html .= '  <ul style="margin:0; padding-left:22px;">';
                $html .= '    <li style="margin-bottom:5px;">Menyampaikan informasi serta mewujudkan capaian utama: ' . $goalsText . '</li>';
                $html .= '    <li style="margin-bottom:5px;">Meningkatkan pemahaman ' . $targetText . ' terhadap materi dan tema kegiatan yang dibawakan.</li>';
                $html .= '    <li style="margin-bottom:5px;">Memberikan pengalaman praktik serta wawasan karier dan teknologi terkini di dunia industri.</li>';
                $html .= '    <li style="margin-bottom:5px;">Memperkuat hubungan kemitraan strategis antara ' . $campus . ' dengan ' . $location . '.</li>';
                $html .= '    <li style="margin-bottom:5px;">Menghimpun data minat peserta dan prospek calon mahasiswa baru secara terstruktur ke CRM Workspace.</li>';
                $html .= '  </ul>';
                $html .= '</div>';
            }

            if ($shouldInclude('manfaat')) {
                $html .= '<div style="margin-bottom:20px;">';
                $html .= '  <h3 style="font-size:14.5px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">1.3 Manfaat Kegiatan</h3>';
                $html .= '  <ul style="margin:0; padding-left:22px;">';
                $html .= '    <li style="margin-bottom:5px;">Peserta memperoleh pengetahuan praktis dan keterampilan baru yang relevan dengan tema kegiatan.</li>';
                $html .= '    <li style="margin-bottom:5px;">Peserta mendapatkan kejelasan informasi mengenai program studi, prospek lulusan, dan program beasiswa UBSI.</li>';
                $html .= '    <li style="margin-bottom:5px;">Peserta termotivasi untuk merencanakan studi lanjut secara matang sesuai minat dan bakatnya.</li>';
                $html .= '    <li style="margin-bottom:5px;">Sekolah atau instansi mitra memperoleh dukungan program edukasi dan pendampingan bagi peserta didik.</li>';
                $html .= '    <li style="margin-bottom:5px;">Kampus memperluas jangkauan promosi serta mempererat sinergi berkelanjutan bersama mitra pendidikan.</li>';
                $html .= '  </ul>';
                $html .= '</div>';
            }

            if ($shouldInclude('indikator')) {
                $html .= '<div style="margin-bottom:20px;">';
                $html .= '  <h3 style="font-size:14.5px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">1.4 Indikator Keberhasilan</h3>';
                $html .= '  <ul style="margin:0; padding-left:22px;">';
                $html .= '    <li style="margin-bottom:6px;"><strong>Indikator A (Pemahaman &amp; Keterampilan):</strong> Peserta memahami materi dan mampu mengikuti sesi praktik/diskusi sesuai topik kegiatan, yang diukur melalui pengisian kuesioner atau evaluasi pascakegiatan.</li>';
                $html .= '    <li style="margin-bottom:6px;"><strong>Indikator B (Kepuasan Peserta):</strong> Minimal 85% peserta memberikan penilaian kategori &ldquo;Baik&rdquo; atau &ldquo;Sangat Baik&rdquo; terhadap penyampaian materi, fasilitator, dan kelancaran pelaksanaan acara.</li>';
                $html .= '  </ul>';
                $html .= '</div>';
            }

            $html .= '<h2 style="font-size:16px; font-weight:800; color:#0f172a; margin:18px 0 12px;">BAB II PELAKSANAAN KEGIATAN</h2>';
            $html .= '<table style="width:100%; border-collapse:collapse; font-size:12px; margin-bottom:16px;">';
            $html .= '  <tbody>';
            $html .= '    <tr><td style="border:1px solid #cbd5e1; padding:6px 8px; width:170px; font-weight:700; background:#f8fafc;">Tema / Judul Kegiatan</td><td style="border:1px solid #cbd5e1; padding:6px 8px;">' . $eventTitle . '</td></tr>';
            $html .= '    <tr><td style="border:1px solid #cbd5e1; padding:6px 8px; font-weight:700; background:#f8fafc;">Hari / Tanggal</td><td style="border:1px solid #cbd5e1; padding:6px 8px;">' . $dateLabel . '</td></tr>';
            $html .= '    <tr><td style="border:1px solid #cbd5e1; padding:6px 8px; font-weight:700; background:#f8fafc;">Tempat</td><td style="border:1px solid #cbd5e1; padding:6px 8px;">' . $location . '</td></tr>';
            $html .= '    <tr><td style="border:1px solid #cbd5e1; padding:6px 8px; font-weight:700; background:#f8fafc;">Waktu</td><td style="border:1px solid #cbd5e1; padding:6px 8px;">' . $eventTime . '</td></tr>';
            $html .= '    <tr><td style="border:1px solid #cbd5e1; padding:6px 8px; font-weight:700; background:#f8fafc;">Peserta</td><td style="border:1px solid #cbd5e1; padding:6px 8px;">' . $targetText . '</td></tr>';
            $html .= '    <tr><td style="border:1px solid #cbd5e1; padding:6px 8px; font-weight:700; background:#f8fafc;">Ketua Pelaksana / PIC</td><td style="border:1px solid #cbd5e1; padding:6px 8px;">' . $picName . '</td></tr>';
            $html .= '  </tbody>';
            $html .= '</table>';

            if ($shouldInclude('proses_pelaksanaan')) {
                $html .= '<div style="margin-bottom:20px;">';
                $html .= '  <h3 style="font-size:14.5px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">2.1 Proses Pelaksanaan Kegiatan</h3>';
                $html .= '  <p style="text-align:justify; margin:0 0 8px;">Kegiatan <strong>' . $eventTitle . '</strong> telah dilaksanakan pada tanggal ' . $dateLabel . ' pukul ' . $eventTime . ' bertempat di ' . $location . '. Rangkaian acara diawali dengan registrasi peserta dan pembukaan resmi, dilanjutkan penyampaian materi oleh narasumber serta sesi praktik dan diskusi tanya jawab yang diikuti secara antusias oleh ' . $targetText . '. Di akhir sesi, panitia melakukan dokumentasi foto/video serta evaluasi melalui pengisian kuesioner peserta untuk mengukur pemahaman dan kepuasan acara.</p>';
                if ($customBriefText !== '') {
                    $html .= '  <p style="margin:0; font-style:italic; background:#eff6ff; padding:8px 12px; border-radius:6px; border-left:3px solid #2563eb;">Catatan Pelaksanaan / Evaluasi: ' . $customBriefText . '</p>';
                }
                $html .= '</div>';
            }

            if ($shouldInclude('evaluasi')) {
                $html .= '<div style="margin-bottom:20px;">';
                $html .= '  <h3 style="font-size:14.5px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">2.2 Evaluasi dan Saran</h3>';
                $html .= '  <ul style="margin:0; padding-left:22px;">';
                $html .= '    <li style="margin-bottom:5px;">Koordinasi teknis perlengkapan dan jadwal registrasi peserta telah berjalan baik dan perlu dipertahankan ketepatan waktunya pada event berikutnya.</li>';
                $html .= '    <li style="margin-bottom:5px;">Alokasi waktu sesi tanya jawab serta pendampingan praktik dapat diperpanjang agar interaksi peserta semakin mendalam.</li>';
                $html .= '    <li style="margin-bottom:5px;">Tindak lanjut hasil kuesioner peserta di CRM Workspace perlu segera dihubungi oleh tim admisi untuk memaksimalkan konversi pendaftar baru.</li>';
                $html .= '  </ul>';
                $html .= '</div>';
            }

            if ($shouldInclude('press_release')) {
                $html .= '<h2 style="font-size:16px; font-weight:800; color:#0f172a; margin:18px 0 10px;">BAB III PRESS RELEASE</h2>';
                $html .= '<div style="margin-bottom:20px;">';
                $html .= '  <p style="text-align:justify; margin:0 0 8px;"><strong>' . $campus . ' Sukses Gelar ' . $eventTitle . ' Bersama ' . $location . '</strong></p>';
                $html .= '  <p style="text-align:justify; margin:0 0 8px;">Universitas Bina Sarana Informatika (' . $campus . ') sukses menyelenggarakan kegiatan <strong>' . $eventTitle . '</strong> yang berlangsung pada ' . $dateLabel . ' di ' . $location . '. Kegiatan ini dihadiri oleh ' . $targetText . ' dengan antusiasme tinggi sepanjang sesi pemaparan materi dan diskusi interaktif.</p>';
                $html .= '  <p style="text-align:justify; margin:0 0 8px;">Melalui program ini, tim narasumber dan pelaksana UBSI membagikan wawasan praktis sekaligus memperkenalkan berbagai peluang pengembangan karier, program studi unggulan, dan fasilitas beasiswa kuliah. Peserta juga berkesempatan berkonsultasi langsung terkait perencanaan studi lanjut.</p>';
                $html .= '  <p style="text-align:justify; margin:0;">Penyelenggaraan kegiatan ini diharapkan semakin mempererat sinergi antara ' . $campus . ' dan mitra pendidikan dalam menyiapkan generasi muda yang adaptif, kreatif, dan siap bersaing di era digital.</p>';
                $html .= '</div>';
            }

            if ($shouldInclude('penutup')) {
                $html .= '<h2 style="font-size:16px; font-weight:800; color:#0f172a; margin:18px 0 10px;">BAB IV PENUTUP &amp; PENGESAHAN</h2>';
                $html .= '<div style="margin-bottom:20px;">';
                $html .= '  <p style="text-align:justify; margin:0 0 22px;">Demikian laporan pelaksanaan kegiatan <strong>' . $eventTitle . '</strong> ini kami susun dengan sebenar-benarnya sebagai bentuk pertanggungjawaban kegiatan serta bahan evaluasi ke depan. Atas dukungan pimpinan, pihak mitra, dan seluruh panitia yang terlibat, kami ucapkan terima kasih.</p>';
                $html .= '  <div style="display:flex; justify-content:space-between; margin-top:24px; font-size:12px; text-align:center;">';
                $html .= '    <div style="width:210px;">';
                $html .= '      <div>Mengetahui,</div>';
                $html .= '      <div style="font-weight:700;">Kepala Kampus UBSI</div>';
                $html .= '      <div style="height:60px;"></div>';
                $html .= '      <div style="font-weight:700; text-decoration:underline;">(............................................)</div>';
                $html .= '    </div>';
                $html .= '    <div style="width:210px;">';
                $html .= '      <div>' . $dateLabel . '</div>';
                $html .= '      <div style="font-weight:700;">Ketua Pelaksana / PIC</div>';
                $html .= '      <div style="height:60px;"></div>';
                $html .= '      <div style="font-weight:700; text-decoration:underline;">' . $picName . '</div>';
                $html .= '    </div>';
                $html .= '  </div>';
                $html .= '</div>';
            }

            if ($shouldInclude('lampiran')) {
                $html .= '<div style="margin-bottom:20px; padding:12px 14px; border:1px dashed #94a3b8; border-radius:8px; background:#f8fafc;">';
                $html .= '  <h3 style="font-size:14.5px; font-weight:700; color:#1e3a8a; margin:0 0 8px;">LAMPIRAN (DIISI MANUAL)</h3>';
                $html .= '  <ul style="margin:0; padding-left:20px;">';
                $html .= '    <li>[Sisipkan Foto Dokumentasi Kegiatan]</li>';
                $html .= '    <li>[Sisipkan Tabel Penggunaan Dana / Realisasi Anggaran]</li>';
                $html .= '    <li>[Sisipkan Daftar Registrasi &amp; Absensi Peserta]</li>';
                $html .= '  </ul>';
                $html .= '</div>';
            }

            $html .= '</div>'; // close doc-body-page

            return $html;
        }

        if ($shouldInclude('latar_belakang')) {
            $html .= '<div style="margin-bottom:24px;">';
            $html .= '  <h3 style="font-size:15px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">A. LATAR BELAKANG</h3>';
            $html .= '  <p style="text-align:justify; margin:0 0 10px;">Pendidikan tinggi memegang peranan strategis dalam mencetak generasi muda yang kompeten dan siap menghadapi era revolusi industri serta transformasi digital. Dalam rangka mendukung peningkatan angka partisipasi pendidikan tinggi dan memberikan akses seluas-luasnya bagi calon mahasiswa, Universitas Bina Sarana Informatika (UBSI) senantiasa proaktif menyelenggarakan program sosialisasi, seminar, dan kemitraan strategis bersama sekolah-sekolah di wilayah sekitar kampus.</p>';
            $html .= '  <p style="text-align:justify; margin:0;">Kegiatan <strong>' . $eventTitle . '</strong> diselenggarakan sebagai wadah edukatif dan komunikatif untuk memberikan pemahaman menyeluruh seputar program studi berbasis teknologi digital, peluang karir masa depan, serta mekanisme pendaftaran melalui jalur beasiswa unggulan UBSI.</p>';
            $html .= '</div>';
        }

        if ($shouldInclude('tujuan')) {
            $html .= '<div style="margin-bottom:24px;">';
            $html .= '  <h3 style="font-size:15px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">B. TUJUAN KEGIATAN</h3>';
            $html .= '  <p style="margin:0 0 8px;">Adapun tujuan diselenggarakannya kegiatan ini adalah sebagai berikut:</p>';
            $html .= '  <ul style="margin:0; padding-left:22px;">';
            $html .= '    <li style="margin-bottom:6px;">' . $goalsText . '</li>';
            $html .= '    <li style="margin-bottom:6px;">Membangun hubungan kelembagaan yang harmonis dan berkelanjutan antara UBSI dengan pihak sekolah mitra.</li>';
            $html .= '    <li style="margin-bottom:6px;">Memberikan wawasan karier dan tren kebutuhan talenta digital di dunia usaha dan dunia industri (DUDI).</li>';
            $html .= '    <li style="margin-bottom:6px;">Memfasilitasi siswa berprestasi agar mendapatkan kemudahan beasiswa kuliah melalui program Beasiswa Juara dan Jalur Undangan.</li>';
            $html .= '  </ul>';
            $html .= '</div>';
        }

        if ($shouldInclude('manfaat')) {
            $html .= '<div style="margin-bottom:24px;">';
            $html .= '  <h3 style="font-size:15px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">C. MANFAAT KEGIATAN</h3>';
            $html .= '  <ul style="margin:0; padding-left:22px;">';
            $html .= '    <li style="margin-bottom:6px;"><strong>Bagi Siswa:</strong> Mendapatkan informasi valid mengenai pemilihan jurusan, peluang beasiswa, dan konsultasi minat bakat pendidikan tinggi.</li>';
            $html .= '    <li style="margin-bottom:6px;"><strong>Bagi Sekolah:</strong> Membantu guru BK dalam membimbing studi lanjut siswa kelas XII secara terarah.</li>';
            $html .= '    <li style="margin-bottom:6px;"><strong>Bagi Universitas:</strong> Meningkatkan brand awareness dan intake mahasiswa baru di lingkungan kampus pelaksana.</li>';
            $html .= '  </ul>';
            $html .= '</div>';
        }

        if ($shouldInclude('sasaran')) {
            $html .= '<div style="margin-bottom:24px;">';
            $html .= '  <h3 style="font-size:15px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">D. SASARAN PESERTA</h3>';
            $html .= '  <p style="margin:0;">Sasaran utama dari kegiatan ini meliputi: ' . $targetText . ' dengan estimasi jumlah partisipan aktif sebanyak 150 hingga 300 orang.</p>';
            $html .= '</div>';
        }

        if ($shouldInclude('konsep')) {
            $html .= '<div style="margin-bottom:24px;">';
            $html .= '  <h3 style="font-size:15px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">E. KONSEP DAN BENTUK KEGIATAN</h3>';
            $html .= '  <p style="margin:0 0 6px;">Kegiatan dilaksanakan secara tatap muka (luring) interaktif dengan format pemaparan presentasi multimedia, sesi tanya jawab, kuis berhadiah merchandise resmi UBSI, serta booth mini pendaftaran on-the-spot.</p>';
            if ($customBriefText !== '') {
                $html .= '  <p style="margin:0; font-style:italic; background:#eff6ff; padding:8px 12px; border-radius:6px; border-left:3px solid #2563eb;">Catatan Khusus: ' . $customBriefText . '</p>';
            }
            $html .= '</div>';
        }

        if ($shouldInclude('panitia')) {
            $html .= '<div style="margin-bottom:24px;">';
            $html .= '  <h3 style="font-size:15px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">F. SUSUNAN PANITIA PELAKSANA</h3>';
            $html .= '  <table style="width:100%; border-collapse:collapse; font-size:12px; margin-top:8px;">';
            $html .= '    <thead><tr style="background:#f1f5f9;"><th style="border:1px solid #cbd5e1; padding:8px; text-align:center; width:40px;">No</th><th style="border:1px solid #cbd5e1; padding:8px; text-align:left; width:180px;">Jabatan</th><th style="border:1px solid #cbd5e1; padding:8px; text-align:left;">Nama Petugas / PIC</th><th style="border:1px solid #cbd5e1; padding:8px; text-align:left;">Deskripsi Tanggung Jawab</th></tr></thead>';
            $html .= '    <tbody>';
            $html .= '      <tr><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">1</td><td style="border:1px solid #cbd5e1; padding:6px; font-weight:600;">Penanggung Jawab</td><td style="border:1px solid #cbd5e1; padding:6px;">Kepala Kampus ' . $campus . '</td><td style="border:1px solid #cbd5e1; padding:6px;">Pengarah kebijakan umum kegiatan</td></tr>';
            $html .= '      <tr><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">2</td><td style="border:1px solid #cbd5e1; padding:6px;">Ketua Pelaksana / PIC</td><td style="border:1px solid #cbd5e1; padding:6px;">' . $picName . '</td><td style="border:1px solid #cbd5e1; padding:6px;">Koordinasi operasional lapangan dan laporan</td></tr>';
            $html .= '      <tr><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">3</td><td style="border:1px solid #cbd5e1; padding:6px;">Sie Acara & Presenter</td><td style="border:1px solid #cbd5e1; padding:6px;">Tim Markom & Dosen UBSI</td><td style="border:1px solid #cbd5e1; padding:6px;">Penyampaian materi dan pemanduan forum</td></tr>';
            $html .= '      <tr><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">4</td><td style="border:1px solid #cbd5e1; padding:6px;">Sie Logistik & Dokumentasi</td><td style="border:1px solid #cbd5e1; padding:6px;">Staf IT & Humas Kampus</td><td style="border:1px solid #cbd5e1; padding:6px;">Perlengkapan, soundsystem, foto & video</td></tr>';
            $html .= '    </tbody>';
            $html .= '  </table>';
            $html .= '</div>';
        }

        if ($shouldInclude('rundown')) {
            $html .= '<div style="margin-bottom:24px;">';
            $html .= '  <h3 style="font-size:15px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">G. RUNDOWN SUSUNAN ACARA</h3>';
            $html .= '  <table style="width:100%; border-collapse:collapse; font-size:12px; margin-top:8px;">';
            $html .= '    <thead><tr style="background:#f1f5f9;"><th style="border:1px solid #cbd5e1; padding:8px; text-align:center; width:100px;">Waktu</th><th style="border:1px solid #cbd5e1; padding:8px; text-align:center; width:60px;">Durasi</th><th style="border:1px solid #cbd5e1; padding:8px; text-align:left;">Agenda Kegiatan</th><th style="border:1px solid #cbd5e1; padding:8px; text-align:left;">Keterangan / PIC</th></tr></thead>';
            $html .= '    <tbody>';
            $html .= '      <tr><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">08.00 - 08.30</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">30 menit</td><td style="border:1px solid #cbd5e1; padding:6px;">Registrasi peserta dan pengisian form kehadiran</td><td style="border:1px solid #cbd5e1; padding:6px;">Sie Kesekretariatan</td></tr>';
            $html .= '      <tr><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">08.30 - 08.45</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">15 menit</td><td style="border:1px solid #cbd5e1; padding:6px;">Pembukaan oleh MC & Sambutan Pihak Sekolah Mitra</td><td style="border:1px solid #cbd5e1; padding:6px;">MC & Kepala Sekolah / Guru BK</td></tr>';
            $html .= '      <tr><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">08.45 - 09.45</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">60 menit</td><td style="border:1px solid #cbd5e1; padding:6px;">Pemaparan Materi Sosialisasi PMB, BJU, & Digital Talent</td><td style="border:1px solid #cbd5e1; padding:6px;">Narasumber UBSI</td></tr>';
            $html .= '      <tr><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">09.45 - 10.15</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">30 menit</td><td style="border:1px solid #cbd5e1; padding:6px;">Sesi Tanya Jawab Interaktif & Kuis Berhadiah</td><td style="border:1px solid #cbd5e1; padding:6px;">Tim Markom</td></tr>';
            $html .= '      <tr><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">10.15 - 10.30</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">15 menit</td><td style="border:1px solid #cbd5e1; padding:6px;">Penyerahan Cinderamata, Foto Bersama, & Penutupan</td><td style="border:1px solid #cbd5e1; padding:6px;">Seluruh Panitia</td></tr>';
            $html .= '    </tbody>';
            $html .= '  </table>';
            $html .= '</div>';
        }

        if ($shouldInclude('indikator')) {
            $html .= '<div style="margin-bottom:24px;">';
            $html .= '  <h3 style="font-size:15px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">H. INDIKATOR KEBERHASILAN</h3>';
            $html .= '  <ul style="margin:0; padding-left:22px;">';
            $html .= '    <li style="margin-bottom:6px;">Tingkat kehadiran peserta mencapai minimal 85% dari target yang ditetapkan.</li>';
            $html .= '    <li style="margin-bottom:6px;">Minimal 30% responden mengisi kuisioner dan form peminatan kampus secara lengkap.</li>';
            $html .= '    <li style="margin-bottom:6px;">Tercapainya database prospek calon mahasiswa baru yang terintegrasi langsung dengan CRM Workspace UBSI.</li>';
            $html .= '  </ul>';
            $html .= '</div>';
        }

        if ($shouldInclude('rab')) {
            $html .= '<div style="margin-bottom:24px;">';
            $html .= '  <h3 style="font-size:15px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">I. RENCANA ANGGARAN BIAYA (RAB)</h3>';
            $html .= '  <table style="width:100%; border-collapse:collapse; font-size:12px; margin-top:8px;">';
            $html .= '    <thead><tr style="background:#f1f5f9;"><th style="border:1px solid #cbd5e1; padding:8px; text-align:center; width:40px;">No</th><th style="border:1px solid #cbd5e1; padding:8px; text-align:left;">Pos Anggaran / Item</th><th style="border:1px solid #cbd5e1; padding:8px; text-align:center; width:60px;">Volume</th><th style="border:1px solid #cbd5e1; padding:8px; text-align:center; width:60px;">Satuan</th><th style="border:1px solid #cbd5e1; padding:8px; text-align:right; width:100px;">Harga Satuan</th><th style="border:1px solid #cbd5e1; padding:8px; text-align:right; width:110px;">Total (Rp)</th></tr></thead>';
            $html .= '    <tbody>';
            $html .= '      <tr><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">1</td><td style="border:1px solid #cbd5e1; padding:6px;">Konsumsi Snack & Minuman Peserta</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">200</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">Paket</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:right;">15.000</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:right;">3.000.000</td></tr>';
            $html .= '      <tr><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">2</td><td style="border:1px solid #cbd5e1; padding:6px;">Merchandise & Hadiah Kuis Siswa</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">10</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">Pcs</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:right;">50.000</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:right;">500.000</td></tr>';
            $html .= '      <tr><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">3</td><td style="border:1px solid #cbd5e1; padding:6px;">Plakat / Cinderamata Sekolah Mitra</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">1</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">Paket</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:right;">250.000</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:right;">250.000</td></tr>';
            $html .= '      <tr><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">4</td><td style="border:1px solid #cbd5e1; padding:6px;">Brosur, Banner, & Media Promosi PMB</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">1</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">Paket</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:right;">750.000</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:right;">750.000</td></tr>';
            $html .= '      <tr><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">5</td><td style="border:1px solid #cbd5e1; padding:6px;">Transportasi & Operasional Tim</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">1</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">Kegiatan</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:right;">500.000</td><td style="border:1px solid #cbd5e1; padding:6px; text-align:right;">500.000</td></tr>';
            $html .= '      <tr style="background:#f8fafc; font-weight:700;"><td colspan="5" style="border:1px solid #cbd5e1; padding:8px; text-align:right;">Total Anggaran yang Dibutuhkan:</td><td style="border:1px solid #cbd5e1; padding:8px; text-align:right; color:#1e3a8a;">Rp 5.000.000</td></tr>';
            $html .= '    </tbody>';
            $html .= '  </table>';
            $html .= '</div>';
        }

        if ($shouldInclude('penutup')) {
            $html .= '<div style="margin-bottom:24px;">';
            $html .= '  <h3 style="font-size:15px; font-weight:700; color:#1e3a8a; border-bottom:1.5px solid #2563eb; padding-bottom:4px; margin-bottom:10px;">J. PENUTUP & LEMBAR PENGESAHAN</h3>';
            $html .= '  <p style="text-align:justify; margin:0 0 24px;">Demikian proposal kegiatan ini kami susun dengan sebaik-baiknya sebagai pedoman pelaksanaan dan bahan pertimbangan bagi pihak pimpinan. Atas perhatian, dukungan, dan kerja sama yang baik dari seluruh pihak terkait, kami ucapkan terima kasih.</p>';

            $html .= '  <div style="display:flex; justify-content:space-between; margin-top:30px; font-size:12px; text-align:center;">';
            $html .= '    <div style="width:200px;">';
            $html .= '      <div>Mengetahui,</div>';
            $html .= '      <div style="font-weight:700;">Kepala Kampus UBSI</div>';
            $html .= '      <div style="height:60px;"></div>';
            $html .= '      <div style="font-weight:700; text-decoration:underline;">(............................................)</div>';
            $html .= '      <div style="color:#64748b; font-size:11px;">NIP. 198204152010121002</div>';
            $html .= '    </div>';

            $html .= '    <div style="width:200px;">';
            $html .= '      <div>Pontianak, ' . $dateLabel . '</div>';
            $html .= '      <div style="font-weight:700;">Ketua Pelaksana / PIC</div>';
            $html .= '      <div style="height:60px;"></div>';
            $html .= '      <div style="font-weight:700; text-decoration:underline;">' . $picName . '</div>';
            $html .= '      <div style="color:#64748b; font-size:11px;">Staf Markom UBSI</div>';
            $html .= '    </div>';
            $html .= '  </div>';
            $html .= '</div>';
        }

        $html .= '</div>'; // close doc-body-page

        return $html;
    }

    public function generateDocuments(string $type = 'proposal'): string
    {
        $data = $this->applicationData();
        $isAdminSystem = session('user.role') === 'Admin Sistem';
        $type = $this->normalizeDocumentType($type) ?? 'proposal';

        $documentTemplates = (new DocumentTemplateModel())
            ->where('doc_type', $type)
            ->whereIn('status', ['active', 'Aktif', 'aktif'])
            ->orderBy('id', 'DESC')
            ->findAll();

        return $this->render('pages/generate_documents', [
            'title' => 'Generate Otomatis',
            'active' => 'generate-documents',
            'events' => $data['events'],
            'proposals' => $data['proposals'],
            'reports' => $data['reports'] ?? [],
            'documentTemplates' => $documentTemplates,
            'selectedDocumentType' => $type,
            'documentStructureFields' => $this->documentStructureFields($type),
            'isAdminSystem' => $isAdminSystem,
            'geminiConfigured' => (new GeminiDocumentService())->isConfigured(),
            'geminiModel' => (new GeminiDocumentService())->model(),
        ]);
    }

    public function uploadDocumentTemplate(string $code, string $type)
    {
        if (session('user.role') !== 'Admin Sistem') {
            return redirect()->to(site_url('documents'))->with('error', 'Hanya Admin Sistem yang dapat upload template Proposal.');
        }

        $event = (new EventModel())->findByCode($code);
        if (! $event) {
            return redirect()->to(site_url('documents'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canViewEvent($event)) {
            return redirect()->to(site_url('documents'))->with('error', 'Event tidak ditemukan.');
        }

        $type = $this->normalizeDocumentType($type);
        if ($type === null) {
            return redirect()->to(site_url('documents'))->with('error', 'Jenis dokumen tidak valid.');
        }

        $file = $this->request->getFile('template_file');
        if (! $file || ! $file->isValid()) {
            return redirect()->to(site_url('documents'))->with('error', 'Template belum dipilih atau gagal diupload.');
        }

        $extension = strtolower($file->getClientExtension());
        if (! in_array($extension, ['pdf', 'doc', 'docx'], true)) {
            return redirect()->to(site_url('documents'))->with('error', 'Template yang didukung saat ini: .pdf, .doc, dan .docx.');
        }

        $targetDir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'document_templates';
        if (! is_dir($targetDir)) {
            mkdir($targetDir, 0775, true);
        }

        $fileName = $type . '-' . $code . '-' . date('YmdHis') . '.' . $extension;
        $file->move($targetDir, $fileName, true);

        $document = $this->ensureDocumentRecord($type, (int) $event['id']);
        $this->documentModel($type)->update($document['id'], [
            'template_name' => $file->getClientName(),
            'template_path' => 'uploads/document_templates/' . $fileName,
            'status' => 'template siap',
            'ai_notes' => 'Template diupload oleh ' . (session('user.name') ?: 'user') . '.',
        ]);

        return redirect()->to(site_url('documents'))->with('success', strtoupper($type) . ' template berhasil diupload.');
    }

    public function generateDocument(string $code, string $type)
    {
        $event = (new EventModel())->findByCode($code);
        if (! $event) {
            return redirect()->to(site_url('documents'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canViewEvent($event)) {
            return redirect()->to(site_url('documents'))->with('error', 'Event tidak ditemukan.');
        }

        $type = $this->normalizeDocumentType($type);
        if ($type === null) {
            return redirect()->to(site_url('documents'))->with('error', 'Jenis dokumen tidak valid.');
        }

        $document = $this->ensureDocumentRecord($type, (int) $event['id']);
        $templateId = (int) $this->request->getPost('template_id');
        $resolvedTemplate = $this->resolveDocumentTemplateForAi($type, $event, $document, $templateId);
        $template = $resolvedTemplate['content'];
        $service = new GeminiDocumentService();
        $structure = $this->submittedDocumentStructure($type);
        $requiredStructureCount = count($this->documentStructureFields($type));
        if (count($structure) < $requiredStructureCount) {
            return redirect()->to(site_url('generate-documents/' . $type))->withInput()->with('error', 'Ringkasan kegiatan wajib diisi sebelum generate otomatis.');
        }

        try {
            $content = $service->generateDocument($type, $event, $template, $structure, $resolvedTemplate);
        } catch (\Throwable $exception) {
            $this->documentModel($type)->update($document['id'], [
                'status' => 'gagal ai',
                'ai_model' => $service->model(),
                'ai_notes' => $exception->getMessage(),
            ]);

            return redirect()->to(site_url('generate-documents/' . $type))->with('error', 'Generate AI gagal: ' . $exception->getMessage());
        }

        $generatedPath = $this->writeGeneratedDocument($type, $code, $content);
        $templateInfo = ! empty($resolvedTemplate['name'])
            ? ('Mengikuti template: ' . $resolvedTemplate['name'])
            : 'Mengikuti struktur standar sistem';
        $this->documentModel($type)->update($document['id'], [
            'content' => $content,
            'generated_path' => $generatedPath,
            'generated_at' => date('Y-m-d H:i:s'),
            'ai_model' => $service->model(),
            'ai_notes' => 'Dokumen Word dibuat dengan Gemini API (' . $templateInfo . ').',
            'status' => 'siap review ai',
        ]);

        return redirect()->to(site_url('generate-documents/' . $code . '/' . $type . '/preview'))->with('success', strtoupper($type) . ' berhasil dibuat dengan AI.');
    }

    public function updateDocumentLink(string $code, string $type)
    {
        if (session('user.role') !== 'Admin Sistem') {
            return redirect()->to(site_url('documents'))->with('error', 'Hanya Admin Sistem yang dapat mengelola dokumen dari halaman Dokumen.');
        }

        $event = (new EventModel())->findByCode($code);
        if (! $event) {
            return redirect()->to(site_url('documents'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canViewEvent($event)) {
            return redirect()->to(site_url('documents'))->with('error', 'Event tidak ditemukan.');
        }

        $type = $this->normalizeManagedDocumentType($type);
        if (! in_array($type, ['proposal', 'report'], true)) {
            return redirect()->to(site_url('documents'))->with('error', 'Jenis dokumen tidak valid.');
        }

        $newDocumentFile = null;
        try {
            $newDocumentFile = $this->uploadedDocumentFromRequest('document_file', $event, $type);
        } catch (\RuntimeException $exception) {
            return redirect()->back()->with('error', $exception->getMessage());
        }

        if ($type === 'report') {
            $report = $this->ensureReportRecord((int) $event['id']);
            $documentLink = $newDocumentFile ?? (string) ($report['document_link'] ?? '');
            $this->reportDocumentData($report, $documentLink);
        } else {
            $document = $this->ensureDocumentRecord($type, (int) $event['id']);
            $documentLink = $newDocumentFile ?? (string) ($document['document_link'] ?? '');
            $this->documentModel($type)->update($document['id'], [
                'document_link' => $documentLink !== '' ? $documentLink : null,
                'status' => trim((string) ($this->request->getPost('status') ?: ($documentLink !== '' ? 'file tersedia' : ($document['status'] ?? 'draft')))),
                'ai_notes' => ($newDocumentFile !== null ? 'File' : 'Data') . ' dokumen diperbarui oleh ' . (session('user.name') ?: 'user') . '.',
            ]);
        }

        if ($newDocumentFile !== null) {
            $this->syncChecklistDocumentUpload((int) $event['id'], $type, $documentLink);
            $this->updateEventProgressFromChecklist((int) $event['id']);
        }

        return redirect()->to($this->documentRedirectUrl($type))->with('success', strtoupper($type) . ' berhasil diperbarui.');
    }

    public function deleteDocumentLink(string $code, string $type)
    {
        if (session('user.role') !== 'Admin Sistem') {
            return redirect()->to(site_url('documents'))->with('error', 'Hanya Admin Sistem yang dapat menghapus dokumen dari halaman Dokumen.');
        }

        $event = (new EventModel())->findByCode($code);
        if (! $event) {
            return redirect()->to(site_url('documents'))->with('error', 'Event tidak ditemukan.');
        }

        $type = $this->normalizeManagedDocumentType($type);
        if (! in_array($type, ['proposal', 'report'], true)) {
            return redirect()->to(site_url('documents'))->with('error', 'Jenis dokumen tidak valid.');
        }

        if ($type === 'report') {
            $report = (new ReportModel())->where('event_id', $event['id'])->first();
            if ($report) {
                (new ReportModel())->update($report['id'], [
                    'document_link' => null,
                    'realization_status' => 'Menunggu laporan',
                ]);
            }
        } else {
            $document = (new ProposalModel())->where('event_id', $event['id'])->first();
            if ($document) {
                (new ProposalModel())->update($document['id'], [
                    'document_link' => null,
                    'status' => 'draft',
                ]);
            }
        }

        $this->clearChecklistDocumentUpload((int) $event['id'], $type);
        $this->updateEventProgressFromChecklist((int) $event['id']);

        return redirect()->to($this->documentRedirectUrl($type))->with('success', $this->eventDocumentLabel($type) . ' berhasil dihapus dari daftar dokumen.');
    }

    public function uploadEventDocument(string $code, string $type)
    {
        $event = (new EventModel())->findByCode($code);
        if (! $event) {
            return redirect()->to(site_url('events'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canViewEvent($event)) {
            return redirect()->to(site_url('events'))->with('error', 'Event tidak ditemukan.');
        }

        $type = $this->normalizeEventDocumentType($type);
        if ($type === null) {
            return redirect()->to(site_url('events/' . $code))->with('error', 'Jenis dokumen tidak valid.');
        }

        if (in_array($type, ['report', 'video', 'foto'], true) && ! $this->canSubmitPostEventDocuments($this->normalizeEvent($event)) && ! $this->canManageEventChecklist($event)) {
            return redirect()->to(site_url('events/' . $code))->with('error', $this->eventDocumentLabel($type) . ' hanya dapat diupload setelah event terlaksana.');
        }

        if (in_array($type, ['proposal', 'report'], true)) {
            try {
                $documentLink = $this->uploadedDocumentFromRequest('document_file', $event, $type);
            } catch (\RuntimeException $exception) {
                return redirect()->back()->with('error', $exception->getMessage());
            }
            if ($documentLink === null) {
                return redirect()->back()->with('error', 'File ' . $this->eventDocumentLabel($type) . ' wajib diupload dengan format doc, docx, atau pdf.');
            }
        } else {
            $documentLink = trim((string) $this->request->getPost('document_link'));
            if ($documentLink === '' || filter_var($documentLink, FILTER_VALIDATE_URL) === false) {
                return redirect()->back()->with('error', 'Link dokumen wajib berupa URL valid.');
            }
        }

        $checklistItem = (new EventChecklistItemModel())
            ->where('event_id', $event['id'])
            ->where('name', $this->eventDocumentChecklistName($type))
            ->first();

        if (! $this->canManageEventChecklist($event) && (! $checklistItem || ! $this->canReportChecklistItem($checklistItem, $event))) {
            return redirect()->to(site_url('events/' . $code))->with('error', 'Anda tidak memiliki akses upload dokumen ini.');
        }

        if ($type === 'report') {
            $report = $this->ensureReportRecord((int) $event['id']);
            $currentStatus = trim((string) ($report['realization_status'] ?? ''));
            (new ReportModel())->update($report['id'], [
                'document_link' => $documentLink,
                'realization_status' => in_array($currentStatus, ['', 'Belum tersedia', 'Menunggu pelaksanaan', 'Menunggu laporan'], true)
                    ? 'Dokumen tersedia'
                    : $currentStatus,
            ]);
        } elseif ($type === 'proposal') {
            $document = $this->ensureDocumentRecord($type, (int) $event['id']);
            $this->documentModel($type)->update($document['id'], [
                'document_link' => $documentLink,
                'status' => 'file tersedia',
                'ai_notes' => 'File dokumen diperbarui dari detail event oleh ' . (session('user.name') ?: 'user') . '.',
            ]);
        }

        $this->syncChecklistDocumentUpload((int) $event['id'], $type, $documentLink);
        $this->updateEventProgressFromChecklist((int) $event['id']);

        return redirect()->to(site_url('events/' . $code))->with('success', $this->eventDocumentLabel($type) . ' berhasil diupload.');
    }

    public function downloadUploadedEventDocument(string $code, string $type)
    {
        $event = (new EventModel())->findByCode($code);
        if (! $event) {
            return redirect()->to(site_url('events'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canViewEvent($event)) {
            return redirect()->to(site_url('events'))->with('error', 'Event tidak ditemukan.');
        }

        $type = $this->normalizeManagedDocumentType($type);
        if (! in_array($type, ['proposal', 'report'], true)) {
            return redirect()->to(site_url('events/' . $code))->with('error', 'Jenis dokumen tidak valid.');
        }

        $document = $type === 'report'
            ? (new ReportModel())->where('event_id', $event['id'])->first()
            : (new ProposalModel())->where('event_id', $event['id'])->first();
        $documentLink = trim((string) ($document['document_link'] ?? ''));

        if ($documentLink === '') {
            return redirect()->to(site_url('events/' . $code))->with('error', 'File dokumen belum diupload.');
        }

        if ($this->isExternalDocumentLink($documentLink)) {
            return redirect()->to($documentLink);
        }

        $path = $this->uploadedDocumentAbsolutePath($documentLink);
        if ($path === null || ! is_file($path)) {
            return redirect()->to(site_url('events/' . $code))->with('error', 'File dokumen tidak ditemukan.');
        }

        return $this->response->download($path, null)->setFileName(basename($path));
    }

    public function previewDocument(string $code, string $type): string
    {
        $event = (new EventModel())->findByCode($code);
        if (! $event) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Event tidak ditemukan.');
        }

        if (! $this->canViewEvent($event)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Event tidak ditemukan.');
        }

        $type = $this->normalizeDocumentType($type);
        if ($type === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Jenis dokumen tidak valid.');
        }

        $document = $this->documentModel($type)->where('event_id', $event['id'])->first();
        if (! $document) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Dokumen belum dibuat.');
        }

        return $this->render('pages/document_preview', [
            'title' => strtoupper($type) . ' ' . $event['code'],
            'active' => 'documents',
            'event' => $this->normalizeEvent($event),
            'document' => $document,
            'documentType' => $type,
        ]);
    }

    public function downloadDocument(string $code, string $type)
    {
        $event = (new EventModel())->findByCode($code);
        if (! $event) {
            return redirect()->to(site_url('generate-documents'))->with('error', 'Event tidak ditemukan.');
        }

        if (! $this->canViewEvent($event)) {
            return redirect()->to(site_url('generate-documents'))->with('error', 'Event tidak ditemukan.');
        }

        $type = $this->normalizeDocumentType($type);
        if ($type === null) {
            return redirect()->to(site_url('generate-documents'))->with('error', 'Jenis dokumen tidak valid.');
        }

        $document = $this->documentModel($type)->where('event_id', $event['id'])->first();
        if (! $document || (empty($document['generated_path']) && empty($document['content']))) {
            return redirect()->to(site_url('generate-documents/' . $type))->with('error', 'Dokumen belum digenerate.');
        }

        if (! empty($document['content'])) {
            $generatedPath = $this->writeGeneratedDocument($type, $code, (string) $document['content']);
            $this->documentModel($type)->update($document['id'], [
                'generated_path' => $generatedPath,
            ]);
            $document['generated_path'] = $generatedPath;
        }

        $path = WRITEPATH . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $document['generated_path']);
        if (! is_file($path)) {
            return redirect()->to(site_url('generate-documents/' . $type))->with('error', 'File hasil generate tidak ditemukan.');
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (! in_array($extension, ['doc', 'docx'], true) && ! empty($document['content'])) {
            $generatedPath = $this->writeGeneratedDocument($type, $code, (string) $document['content']);
            $this->documentModel($type)->update($document['id'], [
                'generated_path' => $generatedPath,
            ]);
            $path = WRITEPATH . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $generatedPath);
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION) ?: 'doc';

        return $this->response->download($path, null)->setFileName(strtoupper($type) . '-' . $code . '.' . $extension);
    }

    public function reports(): string
    {
        $data = $this->applicationData();
        $reportState = $this->reportState($data['reports'], $data['events']);
        $crmFollowUpRows = $this->crmFollowUpRows($data['events']);
        $crmPerformanceState = $this->crmFollowUpPerformanceState($crmFollowUpRows, $reportState);

        return $this->render('pages/reports', [
            'title' => 'Laporan',
            'active' => 'reports',
            'reports' => $reportState['reports'],
            'events' => $data['events'],
            'reportEventMap' => $reportState['eventMap'],
            'reportCampusOptions' => $reportState['campusOptions'],
            'selectedReportCampus' => $reportState['selectedCampus'],
            'selectedReportMonth' => $reportState['selectedMonth'],
            'selectedReportSort' => $reportState['selectedSort'],
            'selectedReportCategoryScope' => $reportState['selectedCategoryScope'],
            'reportPagination' => $reportState['pagination'],
            'reportChecklistLinks' => $this->reportChecklistLinks($reportState['reports'], $data['events']),
            'crmPerformance' => $crmPerformanceState['rows'],
            'crmPerformancePagination' => $crmPerformanceState['pagination'],
            'reportCrmScores' => $this->crmFollowUpRowsByEventCode($crmFollowUpRows),
            'crmReportLogs' => $this->crmReportLogRows((string) ($reportState['selectedCampus'] ?? '')),
            'isAdminSystem' => session('user.role') === 'Admin Sistem',
        ]);
    }

    public function exportReports()
    {
        $data = $this->applicationData();
        $reportState = $this->reportState($data['reports'], $data['events'], false);
        $checklistLinks = $this->reportChecklistLinks($reportState['reports'], $data['events']);
        $rows = $this->reportExportRows($reportState['reports'], $reportState['eventMap'], $checklistLinks);
        $selectedCampus = (string) ($reportState['selectedCampus'] ?? '');
        $selectedMonth = (string) ($reportState['selectedMonth'] ?? '');
        $selectedCategoryScope = (string) ($reportState['selectedCategoryScope'] ?? '');
        $scope = $selectedCampus !== '' ? $this->safeFileSegment($selectedCampus) : 'semua-kampus';
        $period = $selectedMonth !== '' ? $selectedMonth : 'semua-bulan';
        $categoryScope = $selectedCategoryScope !== '' ? '-' . $this->safeFileSegment($this->reportCategoryScopeFilename($selectedCategoryScope)) : '';
        $filename = 'laporan-kegiatan-' . $scope . '-' . $period . $categoryScope . '.xls';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($this->reportsExcelHtml($rows, true));
    }

    public function exportCrmResults()
    {
        $selectedCampus = trim((string) $this->request->getGet('campus'));
        $rows = $this->crmResultsExportRows($selectedCampus);
        $scope = $selectedCampus !== '' ? $this->safeFileSegment($selectedCampus) : 'seluruh-kampus';
        $filename = 'data-hasil-crm-' . $scope . '-' . date('Ymd-His') . '.xls';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($this->crmResultsExcelHtml($rows, $selectedCampus));
    }

    public function updateReport(string $code)
    {
        if (session('user.role') !== 'Admin Sistem') {
            return redirect()->to(site_url('reports'))->with('error', 'Hanya Admin Sistem yang dapat mengedit laporan.');
        }

        $report = (new ReportModel())->where('code', $code)->first();

        if (! $report) {
            return redirect()->back()->with('error', 'Laporan tidak ditemukan.');
        }

        (new ReportModel())->update($report['id'], [
            'realization_status' => $this->request->getPost('realization_status') ?: $report['realization_status'],
            'score' => min(100, max(0, (int) $this->request->getPost('score'))),
            'notes' => $this->request->getPost('notes'),
        ]);

        return redirect()->to(site_url('reports'))->with('success', 'Laporan berhasil diperbarui.');
    }

    public function oneCampus(?string $program = null): string
    {
        $requestedProgram = strtolower(trim((string) ($program ?? $this->request->getGet('program') ?? 'all')));
        if (! in_array($requestedProgram, ['two-event', 'two-hangout', 'ojt', 'school', 'banner', 'all'], true)) {
            $requestedProgram = 'all';
        }

        $campuses = (new CampusModel())->orderBy('name', 'ASC')->findAll();
        $visibleCampuses = $this->visibleOneCampusCampuses($campuses);
        $selectedCampusId = $this->selectedOneCampusId($campuses);
        $campusScope = $this->currentOneCampusScope();
        if ($campusScope !== null) {
            $selectedCampusId = $campusScope > 0 ? $campusScope : null;
        }
        $schoolReports = (new OneCampusSchoolReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll();
        $bannerReports = (new OneCampusBannerReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll();
        $ojtReports = (new OneCampusOjtReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll();

        $defaultPmbPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_pmb_period', 'Agustus 2026 - September 2027');
        $availablePmbPeriods = $this->getAvailablePmbPeriods();
        if (! isset($availablePmbPeriods[$defaultPmbPeriod])) {
            $availablePmbPeriods = [$defaultPmbPeriod => $defaultPmbPeriod] + $availablePmbPeriods;
        }

        $selectedPmbPeriod = trim((string) ($this->request->getGet('pmb_period') ?? ''));
        if ($selectedPmbPeriod === '' || ($selectedPmbPeriod !== 'all' && ! isset($availablePmbPeriods[$selectedPmbPeriod]))) {
            $selectedPmbPeriod = $defaultPmbPeriod;
        }

        // --- Banner / Spanduk Cluster Management ---
        $defaultBannerPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_banner_period', 'Tahun 2026');
        $availableBannerPeriods = $this->getAvailableBannerPeriods();
        if (! isset($availableBannerPeriods[$defaultBannerPeriod])) {
            $availableBannerPeriods = [$defaultBannerPeriod => $defaultBannerPeriod] + $availableBannerPeriods;
        }

        $selectedBannerPeriod = trim((string) ($this->request->getGet('banner_period') ?? ''));
        if ($selectedBannerPeriod === '') {
            $selectedBannerPeriod = $defaultBannerPeriod;
        }

        $campusBannerReports = $this->filterOneCampusReportsByCampus($bannerReports, $selectedCampusId);
        $bannerPeriodCounts = [];
        foreach ($availableBannerPeriods as $bKey => $bLabel) {
            $bannerPeriodCounts[$bKey] = count(array_filter($campusBannerReports, fn (array $b): bool => ($b['banner_period'] ?? 'Tahun 2026') === $bKey));
        }
        $bannerPeriodCounts['all'] = count($campusBannerReports);

        if ($selectedBannerPeriod !== 'all') {
            $filteredBannerReports = array_values(array_filter(
                $campusBannerReports,
                fn (array $b): bool => ($b['banner_period'] ?? 'Tahun 2026') === $selectedBannerPeriod
            ));
        } else {
            $filteredBannerReports = $campusBannerReports;
        }

        // Filter school reports by campus
        $campusSchoolReports = $this->filterOneCampusReportsByCampus($schoolReports, $selectedCampusId);

        // Calculate count for each PMB period
        $pmbPeriodCounts = [];
        foreach ($availablePmbPeriods as $pKey => $pLabel) {
            $pmbPeriodCounts[$pKey] = count(array_filter($campusSchoolReports, fn (array $s): bool => ($s['pmb_period'] ?? $defaultPmbPeriod) === $pKey));
        }
        $pmbPeriodCounts['all'] = count($campusSchoolReports);

        // Filter schools by selected PMB period if not 'all'
        if ($selectedPmbPeriod !== 'all') {
            $filteredSchoolReports = array_values(array_filter(
                $campusSchoolReports,
                fn (array $s): bool => ($s['pmb_period'] ?? $defaultPmbPeriod) === $selectedPmbPeriod
            ));
        } else {
            $filteredSchoolReports = $campusSchoolReports;
        }

        // Hitung & kumpulkan daftar sekolah yang sudah upload dokumen MoU (untuk filter)
        // serta yang belum diverifikasi BJS (untuk banner Notifikasi Dokumen MoU)
        $hasMouFn = static fn (array $s): bool => trim((string) ($s['mou_file'] ?? '')) !== '' || trim((string) ($s['mou_drive_link'] ?? '')) !== '';
        $sortByNewestMouUpload = static function (array $a, array $b): int {
            $tA = strtotime((string) ($a['mou_uploaded_at'] ?: $a['updated_at'] ?: $a['created_at'] ?: '1970-01-01')) ?: 0;
            $tB = strtotime((string) ($b['mou_uploaded_at'] ?: $b['updated_at'] ?: $b['created_at'] ?: '1970-01-01')) ?: 0;
            if ($tB !== $tA) {
                return $tB <=> $tA;
            }
            return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
        };
        $mouUploadedSchools = array_values(array_filter($filteredSchoolReports, $hasMouFn));
        usort($mouUploadedSchools, $sortByNewestMouUpload);
        $mouUploadedCount = count($mouUploadedSchools);
        $mouPendingNotificationSchools = array_values(array_filter(
            $mouUploadedSchools,
            static fn (array $s): bool => ($s['bjs_status'] ?? '') !== 'Aktif'
        ));
        $mouPendingNotificationCount = count($mouPendingNotificationSchools);

        $totalSchoolsCount = count($filteredSchoolReports);
        $revisionSchools = array_values(array_filter(
            $filteredSchoolReports,
            static fn (array $s): bool => ($s['bjs_status'] ?? '') === 'Perlu Revisi'
        ));
        usort($revisionSchools, static function (array $a, array $b): int {
            $tA = strtotime((string) ($a['updated_at'] ?: $a['created_at'] ?: '1970-01-01')) ?: 0;
            $tB = strtotime((string) ($b['updated_at'] ?: $b['created_at'] ?: '1970-01-01')) ?: 0;
            return $tB <=> $tA;
        });
        $inRevisionCount = count($revisionSchools);
        $revisedSchools = array_values(array_filter(
            $filteredSchoolReports,
            static fn (array $s): bool => ($s['bjs_status'] ?? '') === 'Sudah Direvisi'
        ));
        usort($revisedSchools, static function (array $a, array $b): int {
            $tA = strtotime((string) ($a['updated_at'] ?: $a['mou_uploaded_at'] ?: $a['created_at'] ?: '1970-01-01')) ?: 0;
            $tB = strtotime((string) ($b['updated_at'] ?: $b['mou_uploaded_at'] ?: $b['created_at'] ?: '1970-01-01')) ?: 0;
            if ($tB !== $tA) {
                return $tB <=> $tA;
            }
            return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
        });
        $revisedWaitingCount = count($revisedSchools);
        $mouVerifiedActiveCount = count(array_filter(
            $filteredSchoolReports,
            static fn (array $s): bool => ($s['bjs_status'] ?? '') === 'Aktif'
        ));
        $schoolExecutiveSummary = [
            'total_schools' => $totalSchoolsCount,
            'mou_uploaded' => $mouUploadedCount,
            'in_revision' => $inRevisionCount,
            'revised_waiting' => $revisedWaitingCount,
            'mou_verified_active' => $mouVerifiedActiveCount,
            'mou_upload_pct' => $totalSchoolsCount > 0 ? (int) round(($mouUploadedCount / $totalSchoolsCount) * 100) : 0,
            'verified_pct' => $totalSchoolsCount > 0 ? (int) round(($mouVerifiedActiveCount / $totalSchoolsCount) * 100) : 0,
        ];

        // Filter khusus Dokumen MoU & Status BJS
        $selectedMouFilter = trim((string) ($this->request->getGet('mou_filter') ?? ''));
        if ($selectedMouFilter === 'uploaded') {
            $filteredSchoolReports = $mouUploadedSchools;
        } elseif ($selectedMouFilter === 'revision') {
            $filteredSchoolReports = array_values(array_filter(
                $filteredSchoolReports,
                static fn (array $s): bool => ($s['bjs_status'] ?? '') === 'Perlu Revisi'
            ));
        } elseif ($selectedMouFilter === 'revised') {
            $filteredSchoolReports = $revisedSchools;
        } elseif ($selectedMouFilter === 'verified') {
            $filteredSchoolReports = array_values(array_filter(
                $filteredSchoolReports,
                static fn (array $s): bool => ($s['bjs_status'] ?? '') === 'Aktif'
            ));
        } else {
            $selectedMouFilter = '';
        }

        $effectiveStudentCampusFilter = ($campusScope !== null && $campusScope > 0)
            ? $campusScope
            : (($selectedCampusId !== null && $selectedCampusId > 0) ? $selectedCampusId : null);

        $this->reconcileOrphanedOneCampusStudents($selectedPmbPeriod !== 'all' ? $selectedPmbPeriod : null);

        $studentCountsMap = $this->oneCampusStudentCountsBySchool(
            array_map(static fn (array $s): int => (int) ($s['id'] ?? 0), $filteredSchoolReports),
            $effectiveStudentCampusFilter
        );
        foreach ($filteredSchoolReports as &$schoolRow) {
            $sid = (int) ($schoolRow['id'] ?? 0);
            $sc = $studentCountsMap[$sid] ?? ['pendaftar' => 0, 'daftar_ulang' => 0, 'total' => 0];
            $schoolRow['pendaftar_count'] = (int) ($sc['pendaftar'] ?? 0);
            $schoolRow['daftar_ulang_count'] = (int) ($sc['daftar_ulang'] ?? 0);
        }
        unset($schoolRow);

        // Fasilitas sortir: Pendaftar, Mahasiswa Daftar Ulang, total PMB, nama, atau prioritas unggahan MoU
        $selectedSort = trim((string) ($this->request->getGet('sort') ?? ''));
        if ($selectedSort === 'pendaftar_desc') {
            usort($filteredSchoolReports, fn($a, $b) => ((int) ($b['pendaftar_count'] ?? 0)) <=> ((int) ($a['pendaftar_count'] ?? 0)));
        } elseif ($selectedSort === 'pendaftar_asc') {
            usort($filteredSchoolReports, fn($a, $b) => ((int) ($a['pendaftar_count'] ?? 0)) <=> ((int) ($b['pendaftar_count'] ?? 0)));
        } elseif ($selectedSort === 'du_desc') {
            usort($filteredSchoolReports, fn($a, $b) => ((int) ($b['daftar_ulang_count'] ?? 0)) <=> ((int) ($a['daftar_ulang_count'] ?? 0)));
        } elseif ($selectedSort === 'du_asc') {
            usort($filteredSchoolReports, fn($a, $b) => ((int) ($a['daftar_ulang_count'] ?? 0)) <=> ((int) ($b['daftar_ulang_count'] ?? 0)));
        } elseif ($selectedSort === 'pmb_desc') {
            usort($filteredSchoolReports, fn($a, $b) => ((int) ($b['pmb_count'] ?? 0)) <=> ((int) ($a['pmb_count'] ?? 0)));
        } elseif ($selectedSort === 'pmb_asc') {
            usort($filteredSchoolReports, fn($a, $b) => ((int) ($a['pmb_count'] ?? 0)) <=> ((int) ($b['pmb_count'] ?? 0)));
        } elseif ($selectedSort === 'name_asc') {
            usort($filteredSchoolReports, fn($a, $b) => strcasecmp((string) ($a['school_name'] ?? ''), (string) ($b['school_name'] ?? '')));
        } elseif ($selectedSort === 'name_desc') {
            usort($filteredSchoolReports, fn($a, $b) => strcasecmp((string) ($b['school_name'] ?? ''), (string) ($a['school_name'] ?? '')));
        } elseif ($selectedSort === 'mou_uploaded') {
            usort($filteredSchoolReports, static function (array $a, array $b) use ($hasMouFn, $sortByNewestMouUpload): int {
                $aHas = $hasMouFn($a) ? 1 : 0;
                $bHas = $hasMouFn($b) ? 1 : 0;
                if ($bHas !== $aHas) {
                    return $bHas <=> $aHas;
                }
                return $sortByNewestMouUpload($a, $b);
            });
        }

        $folderUrl = \App\Models\SystemSettingModel::getSetting('gdrive_mou_folder_url', 'https://drive.google.com/drive/folders/1MOU-BJS-SEKOLAH-BSI-GROUP');
        $folderId = \App\Libraries\GoogleDriveUploadService::extractFolderId($folderUrl);
        $gdriveSettings = [
            'admin_email' => \App\Models\SystemSettingModel::getSetting('gdrive_admin_email', 'admin.markom@bsi.ac.id'),
            'folder_url' => $folderUrl,
            'folder_name' => \App\Models\SystemSettingModel::getSetting('gdrive_mou_folder_name', 'MOU BJS Sekolah - BSI Group'),
            'webhook_url' => \App\Models\SystemSettingModel::getSetting('gdrive_webhook_url', ''),
            'auto_upload_enabled' => \App\Models\SystemSettingModel::getSetting('gdrive_auto_upload_enabled', '1') === '1',
            'is_configured' => \App\Libraries\GoogleDriveUploadService::isConfigured(),
            'folder_id' => $folderId,
            'apps_script_template' => \App\Libraries\GoogleDriveUploadService::getAppsScriptTemplate($folderId),
        ];

        // Data Event untuk KPI Markom: One Campus Two Event & One Campus Two Hangout (Hanya status Disetujui & Selesai)
        $selectedEventMonth = trim((string) ($this->request->getGet('event_month') ?? ''));
        if (preg_match('/^\d{4}-\d{2}$/', $selectedEventMonth) !== 1) {
            $selectedEventMonth = '';
        }
        $twoEventReports = $this->oneCampusFilteredEventRows('two-event', $selectedCampusId, $selectedEventMonth);
        $twoHangoutReports = $this->oneCampusFilteredEventRows('two-hangout', $selectedCampusId, $selectedEventMonth);

        $activeMap = [
            'two-event' => 'one-campus-two-event',
            'two-hangout' => 'one-campus-two-hangout',
            'ojt' => 'one-campus-ojt',
            'school' => 'one-campus-school',
            'banner' => 'one-campus-banner',
            'all' => 'one-campus',
        ];
        $titleMap = [
            'two-event' => 'One Campus Two Event',
            'two-hangout' => 'One Campus Two Hangout',
            'ojt' => 'One Campus Five OJT',
            'school' => 'One Campus Sixty School',
            'banner' => 'One Campus Five Spanduk',
            'all' => 'KPI Markom - One Campus',
        ];

        return $this->render('pages/one_campus', [
            'title' => $titleMap[$requestedProgram] ?? 'KPI Markom',
            'active' => $activeMap[$requestedProgram] ?? 'one-campus',
            'selectedProgram' => $requestedProgram,
            'campuses' => $visibleCampuses,
            'twoEventReports' => $twoEventReports,
            'twoHangoutReports' => $twoHangoutReports,
            'selectedEventMonth' => $selectedEventMonth,
            'schoolReports' => $filteredSchoolReports,
            'allCampusSchoolReports' => $campusSchoolReports,
            'defaultPmbPeriod' => $defaultPmbPeriod,
            'selectedPmbPeriod' => $selectedPmbPeriod,
            'selectedSort' => $selectedSort,
            'selectedMouFilter' => $selectedMouFilter,
            'mouUploadedSchools' => $mouUploadedSchools,
            'mouUploadedCount' => $mouUploadedCount,
            'mouPendingNotificationSchools' => $mouPendingNotificationSchools,
            'mouPendingNotificationCount' => $mouPendingNotificationCount,
            'revisionSchools' => $revisionSchools,
            'revisedSchools' => $revisedSchools,
            'schoolExecutiveSummary' => $schoolExecutiveSummary,
            'canVerifyBjs' => $this->canVerifyOneCampusBjs(),
            'canUploadPmbData' => $this->canUploadOneCampusPmbData(),
            'availablePmbPeriods' => $availablePmbPeriods,
            'pmbPeriodCounts' => $pmbPeriodCounts,
            'gdriveSettings' => $gdriveSettings,
            'ojtReports' => $this->filterOneCampusReportsByCampus($ojtReports, $selectedCampusId),

            'defaultBannerPeriod' => $defaultBannerPeriod,
            'selectedBannerPeriod' => $selectedBannerPeriod,
            'availableBannerPeriods' => $availableBannerPeriods,
            'bannerPeriodCounts' => $bannerPeriodCounts,
            'bannerReports' => $filteredBannerReports,
            'allCampusBannerReports' => $campusBannerReports,
            'selectedOneCampusId' => $selectedCampusId,
            'selectedOneCampusName' => $this->campusNameById($campuses, $selectedCampusId),
        ]);
    }

    public function oneCampusTwoEvent(): string
    {
        return $this->oneCampus('two-event');
    }

    public function oneCampusTwoHangout(): string
    {
        return $this->oneCampus('two-hangout');
    }

    private function isSuperAdminForKpiPresentation(): bool
    {
        $normRole = strtolower($this->normalizedRoleName((string) session('user.role')));

        return in_array($normRole, ['admin sistem', 'super admin', 'superadmin'], true);
    }

    public function kpiPresentation()
    {
        if (! $this->isSuperAdminForKpiPresentation()) {
            return redirect()->to(site_url('dashboard'))->with('error', 'Fitur Presentasi KPI Markom hanya dapat diakses oleh Super Admin.');
        }

        $rawView = strtolower(trim((string) ($this->request->getGet('view') ?? '')));
        $reqPath = trim((string) request()->path(), '/');
        $viewMode = $rawView !== '' ? $rawView : ($reqPath === 'one-campus/report' ? 'report' : 'slides');
        if (! in_array($viewMode, ['report', 'slides'], true)) {
            $viewMode = 'slides';
        }

        $rawInstitution = strtolower(trim((string) ($this->request->getGet('institution') ?? '')));
        $selectedInstitution = $rawInstitution !== '' ? $rawInstitution : 'all';
        if (! in_array($selectedInstitution, ['ubsi', 'unm', 'cu', 'all'], true)) {
            $selectedInstitution = 'all';
        }

        $endMonth = trim((string) ($this->request->getGet('end_month') ?? date('Y-m')));
        if (preg_match('/^\d{4}-\d{2}$/', $endMonth) !== 1) {
            $endMonth = date('Y-m');
        }
        $endDate = \DateTimeImmutable::createFromFormat('Y-m-d', $endMonth . '-01') ?: new \DateTimeImmutable(date('Y-m-01'));

        $startMonth = trim((string) ($this->request->getGet('start_month') ?? ''));
        if (preg_match('/^\d{4}-\d{2}$/', $startMonth) !== 1) {
            $startMonth = $endDate->modify('-2 months')->format('Y-m');
        }
        $startDate = \DateTimeImmutable::createFromFormat('Y-m-d', $startMonth . '-01') ?: $endDate->modify('-2 months');

        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $diff = $startDate->diff($endDate);
        $totalSpanned = ((int) $diff->y * 12) + (int) $diff->m + 1;
        if ($totalSpanned > 12) {
            $startDate = $endDate->modify('-11 months');
        }

        $fullMonthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $months = [];
        $monthKeys = [];
        $cursor = $startDate;
        while ($cursor <= $endDate && count($months) < 12) {
            $ym = $cursor->format('Y-m');
            $mNum = (int) $cursor->format('n');
            $monthKeys[] = $ym;
            $months[] = [
                'ym' => $ym,
                'year' => $cursor->format('Y'),
                'short' => $this->kpiPresentationIndonesianMonthLabel($cursor, false),
                'label' => $this->kpiPresentationIndonesianMonthLabel($cursor, true),
                'full' => $fullMonthNames[$mNum] ?? $cursor->format('F'),
            ];
            $cursor = $cursor->modify('+1 month');
        }

        $monthCount = count($months);
        $lastMonthIdx = max(0, $monthCount - 1);

        if ($monthCount <= 1) {
            $periodRangeLabel = $months[0]['label'] ?? $endDate->format('M Y');
            $fullPeriodRangeLabel = ($months[0]['full'] ?? $endDate->format('F')) . ' ' . ($months[0]['year'] ?? $endDate->format('Y'));
        } else {
            $periodRangeLabel = $months[0]['year'] === $months[$lastMonthIdx]['year']
                ? ($months[0]['short'] . ' – ' . $months[$lastMonthIdx]['label'])
                : ($months[0]['label'] . ' – ' . $months[$lastMonthIdx]['label']);
            $fullPeriodRangeLabel = $months[0]['year'] === $months[$lastMonthIdx]['year']
                ? ($months[0]['full'] . ' – ' . $months[$lastMonthIdx]['full'] . ' ' . $months[$lastMonthIdx]['year'])
                : ($months[0]['full'] . ' ' . $months[0]['year'] . ' – ' . $months[$lastMonthIdx]['full'] . ' ' . $months[$lastMonthIdx]['year']);
        }

        $brandingAll = $this->kpiPresentationBranding();
        $activeBrandKey = $selectedInstitution === 'all' ? 'ubsi' : $selectedInstitution;
        $activeBrand = $brandingAll[$activeBrandKey] ?? $brandingAll['ubsi'];
        if ($selectedInstitution === 'all') {
            $activeBrand['name'] = 'BSI Grup (UBSI, UNM & Cyber University)';
            $activeBrand['short_name'] = 'BSI Grup';
            $activeBrand['subtitle'] = 'BSI GRUP · DMER (MARKOM)';
        }

        $allCampuses = (new CampusModel())->orderBy('name', 'ASC')->findAll();
        $campusScope = $this->currentOneCampusScope();

        $institutionCounts = ['ubsi' => 0, 'unm' => 0, 'cu' => 0, 'all' => 0];
        $campuses = [];
        foreach ($allCampuses as $campus) {
            $cid = (int) ($campus['id'] ?? 0);
            if ($cid <= 0) {
                continue;
            }
            if ($campusScope !== null && $campusScope > 0 && $cid !== $campusScope) {
                continue;
            }

            $instKey = $this->institutionKeyForCampus($campus);
            $institutionCounts[$instKey]++;
            $institutionCounts['all']++;

            if ($selectedInstitution !== 'all' && $instKey !== $selectedInstitution) {
                continue;
            }

            $campuses[$cid] = [
                'id' => $cid,
                'name' => (string) ($campus['name'] ?? 'Tanpa Kampus'),
                'institution' => $instKey,
                'octe' => array_fill(0, $monthCount, 0),
                'octh' => array_fill(0, $monthCount, 0),
                'ocss' => array_fill(0, $monthCount, 0),
                'ocss_total' => 0,
                'mou_uploaded' => 0,
                'no_mou' => 0,
                'bjs_active' => 0,
                'bjs_revised' => 0,
                'bjs_revision' => 0,
                'bjs_waiting' => 0,
                'bjs_pending' => 0,
                'bjs_monthly_active' => array_fill(0, $monthCount, 0),
                'pmb_total' => 0,
                'ocfo' => array_fill(0, $monthCount, 0),
                'ocfs' => array_fill(0, $monthCount, 0),
                'items' => [
                    'octe' => [],
                    'octh' => [],
                    'ocss' => [],
                    'ocfo' => [],
                    'ocfs' => [],
                    'bjs' => [],
                ],
            ];
        }

        $monthIndexMap = array_flip($monthKeys);
        $twoEvents = $this->oneCampusFilteredEventRows('two-event', null, '');
        $twoHangouts = $this->oneCampusFilteredEventRows('two-hangout', null, '');

        foreach (['octe' => $twoEvents, 'octh' => $twoHangouts] as $stratKey => $eventList) {
            foreach ($eventList as $ev) {
                $cid = (int) ($ev['campus_id'] ?? 0);
                if (! isset($campuses[$cid])) {
                    continue;
                }
                $evMonth = substr((string) ($ev['date'] ?? ''), 0, 7);
                if (! isset($monthIndexMap[$evMonth])) {
                    continue;
                }
                $mIdx = (int) $monthIndexMap[$evMonth];
                $campuses[$cid][$stratKey][$mIdx]++;
                $campuses[$cid]['items'][$stratKey][] = [
                    'title' => (string) ($ev['title'] ?? '-'),
                    'date' => (string) ($ev['date'] ?? '-'),
                    'doc_info' => ((int) ($ev['docs_count'] ?? 0)) . '/4 ' . ((int) ($ev['docs_count'] ?? 0) === 4 ? 'Lengkap' : 'Dokumen'),
                    'status' => ucfirst((string) ($ev['effective_status'] ?? $ev['status'] ?? 'disetujui')),
                ];
            }
        }

        $activePmbPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_pmb_period', 'Agustus 2026 - September 2027');
        $allSchoolReports = (new OneCampusSchoolReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll();
        foreach ($allSchoolReports as $sch) {
            $cid = (int) ($sch['campus_id'] ?? 0);
            if (! isset($campuses[$cid])) {
                continue;
            }
            $rowPeriod = trim((string) ($sch['pmb_period'] ?? '')) ?: $activePmbPeriod;
            if ($rowPeriod !== $activePmbPeriod) {
                continue;
            }

            $campuses[$cid]['ocss_total']++;
            $campuses[$cid]['pmb_total'] += (int) ($sch['pmb_count'] ?? 0);
            $hasMou = trim((string) ($sch['mou_file'] ?? '')) !== '' || trim((string) ($sch['mou_drive_link'] ?? '')) !== '';
            if ($hasMou) {
                $campuses[$cid]['mou_uploaded']++;
            } else {
                $campuses[$cid]['no_mou']++;
            }

            $bjsStatus = (string) ($sch['bjs_status'] ?? 'Belum Aktif');
            if ($bjsStatus === 'Aktif') {
                $campuses[$cid]['bjs_active']++;
                $verifiedYm = substr((string) ($sch['bjs_verified_at'] ?: $sch['updated_at'] ?: $sch['created_at'] ?: ''), 0, 7);
                if (isset($monthIndexMap[$verifiedYm])) {
                    $campuses[$cid]['bjs_monthly_active'][(int) $monthIndexMap[$verifiedYm]]++;
                }
            } elseif ($bjsStatus === 'Perlu Revisi') {
                $campuses[$cid]['bjs_revision']++;
            } elseif ($bjsStatus === 'Sudah Direvisi') {
                $campuses[$cid]['bjs_revised']++;
                $campuses[$cid]['bjs_pending']++;
            } else {
                if ($hasMou) {
                    $campuses[$cid]['bjs_waiting']++;
                }
                $campuses[$cid]['bjs_pending']++;
            }

            $createdYm = substr((string) ($sch['created_at'] ?? ''), 0, 7);
            if (isset($monthIndexMap[$createdYm])) {
                $campuses[$cid]['ocss'][(int) $monthIndexMap[$createdYm]]++;
            }

            $campuses[$cid]['items']['ocss'][] = [
                'title' => (string) ($sch['school_name'] ?? '-'),
                'date' => trim((string) ($sch['created_at'] ?? '')) !== '' ? substr((string) $sch['created_at'], 0, 10) : '-',
                'doc_info' => ($hasMou ? 'MoU Ada' : 'Belum MoU') . ' · PMB ' . ((int) ($sch['pmb_count'] ?? 0)),
                'status' => $bjsStatus,
            ];

            $bjsDateRaw = (string) ($sch['bjs_verified_at'] ?: $sch['updated_at'] ?: $sch['created_at'] ?: '');
            $campuses[$cid]['items']['bjs'][] = [
                'title' => (string) ($sch['school_name'] ?? '-'),
                'date' => trim($bjsDateRaw) !== '' ? substr($bjsDateRaw, 0, 10) : '-',
                'doc_info' => ($hasMou ? 'MoU Ada' : 'Belum MoU') . ' · PMB ' . ((int) ($sch['pmb_count'] ?? 0)),
                'status' => $bjsStatus,
            ];
        }

        $allOjtReports = (new OneCampusOjtReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll();
        foreach ($allOjtReports as $ojt) {
            $cid = (int) ($ojt['campus_id'] ?? 0);
            if (! isset($campuses[$cid])) {
                continue;
            }
            $matchedAnyMonth = false;
            foreach ($monthKeys as $mIdx => $ym) {
                if ($this->isOjtReportActiveInMonth($ojt, $ym)) {
                    $campuses[$cid]['ocfo'][$mIdx]++;
                    $matchedAnyMonth = true;
                }
            }
            if ($matchedAnyMonth) {
                $campuses[$cid]['items']['ocfo'][] = [
                    'title' => (string) ($ojt['participant_name'] ?? ($ojt['company_name'] ?? '-')),
                    'date' => (string) ($ojt['ojt_period'] ?? ($ojt['ojt_start_month'] ?? '-')),
                    'doc_info' => (string) ($ojt['company_name'] ?? ($ojt['school_origin'] ?? '-')),
                    'status' => ucfirst((string) ($ojt['status'] ?? 'Aktif')),
                ];
            }
        }

        $allBannerReports = (new OneCampusBannerReportModel())->withCampus()->orderBy('installed_at', 'DESC')->findAll();
        foreach ($allBannerReports as $ban) {
            $cid = (int) ($ban['campus_id'] ?? 0);
            if (! isset($campuses[$cid])) {
                continue;
            }
            $banYm = substr((string) ($ban['installed_at'] ?? ''), 0, 7);
            if (! isset($monthIndexMap[$banYm])) {
                continue;
            }
            $campuses[$cid]['ocfs'][(int) $monthIndexMap[$banYm]]++;
            $campuses[$cid]['items']['ocfs'][] = [
                'title' => (string) ($ban['location_name'] ?? ($ban['banner_title'] ?? 'Lokasi Spanduk')),
                'date' => trim((string) ($ban['installed_at'] ?? '')) !== '' ? substr((string) $ban['installed_at'], 0, 10) : '-',
                'doc_info' => (string) ($ban['banner_size'] ?? ($ban['pmb_period'] ?? '-')),
                'status' => ucfirst((string) ($ban['status'] ?? 'Terpasang')),
            ];
        }

        $campusList = array_values($campuses);
        $monthlyTotals = [
            'octe' => array_fill(0, $monthCount, 0),
            'octh' => array_fill(0, $monthCount, 0),
            'ocss' => array_fill(0, $monthCount, 0),
            'bjs_active' => array_fill(0, $monthCount, 0),
            'ocfo' => array_fill(0, $monthCount, 0),
            'ocfs' => array_fill(0, $monthCount, 0),
        ];
        $totals = [
            'octe' => 0,
            'octh' => 0,
            'ocss' => 0,
            'mou_uploaded' => 0,
            'no_mou' => 0,
            'ocfo' => 0,
            'ocfs' => 0,
            'bjs_active' => 0,
            'bjs_revised' => 0,
            'bjs_revision' => 0,
            'bjs_waiting' => 0,
            'bjs_pending' => 0,
            'pmb_total' => 0,
        ];

        foreach ($campusList as $cRow) {
            foreach (['octe', 'octh', 'ocss', 'ocfo', 'ocfs'] as $k) {
                for ($i = 0; $i < $monthCount; $i++) {
                    $monthlyTotals[$k][$i] += (int) ($cRow[$k][$i] ?? 0);
                }
            }
            for ($i = 0; $i < $monthCount; $i++) {
                $monthlyTotals['bjs_active'][$i] += (int) ($cRow['bjs_monthly_active'][$i] ?? 0);
            }
            $totals['octe'] += array_sum($cRow['octe']);
            $totals['octh'] += array_sum($cRow['octh']);
            $totals['ocss'] += (int) $cRow['ocss_total'];
            $totals['mou_uploaded'] += (int) ($cRow['mou_uploaded'] ?? 0);
            $totals['no_mou'] += (int) ($cRow['no_mou'] ?? 0);
            $totals['ocfo'] += array_sum($cRow['ocfo']);
            $totals['ocfs'] += array_sum($cRow['ocfs']);
            $totals['bjs_active'] += (int) $cRow['bjs_active'];
            $totals['bjs_revised'] += (int) ($cRow['bjs_revised'] ?? 0);
            $totals['bjs_revision'] += (int) $cRow['bjs_revision'];
            $totals['bjs_waiting'] += (int) ($cRow['bjs_waiting'] ?? 0);
            $totals['bjs_pending'] += (int) $cRow['bjs_pending'];
            $totals['pmb_total'] += (int) ($cRow['pmb_total'] ?? 0);
        }

        $ocssCumulative = [];
        $runningOcss = 0;
        for ($i = 0; $i < $monthCount; $i++) {
            $runningOcss += (int) ($monthlyTotals['ocss'][$i] ?? 0);
            $ocssCumulative[] = $runningOcss;
        }

        $presentationData = [
            'viewMode' => $viewMode,
            'institution' => $selectedInstitution,
            'institutionName' => $activeBrand['name'],
            'institutionShort' => $activeBrand['short_name'],
            'subtitle' => $activeBrand['subtitle'],
            'activePmbPeriod' => $activePmbPeriod,
            'periodLabel' => $periodRangeLabel,
            'fullPeriodRangeLabel' => $fullPeriodRangeLabel,
            'startMonth' => $startDate->format('Y-m'),
            'endMonth' => $endDate->format('Y-m'),
            'monthCount' => $monthCount,
            'months' => $months,
            'targets' => [
                'octe' => 2,
                'octh' => 2,
                'ocss' => 60,
                'ocfo' => 5,
                'ocfs' => 5,
            ],
            'totals' => $totals,
            'monthlyTotals' => $monthlyTotals,
            'ocssMonthlyInputs' => [
                'monthly' => $monthlyTotals['ocss'],
                'cumulative' => $ocssCumulative,
            ],
            'campuses' => $campusList,
        ];

        return $this->render('pages/kpi_presentation', [
            'title' => $viewMode === 'report' ? 'Laporan Capaian KPI 5 Strategi & Aktivasi BJS' : 'Presentasi KPI Markom (16:9)',
            'active' => 'one-campus-presentation',
            'viewMode' => $viewMode,
            'selectedInstitution' => $selectedInstitution,
            'startMonth' => $startDate->format('Y-m'),
            'endMonth' => $endDate->format('Y-m'),
            'monthCount' => $monthCount,
            'institutionCounts' => $institutionCounts,
            'brandingAll' => $brandingAll,
            'activeBrand' => $activeBrand,
            'fullPeriodRangeLabel' => $fullPeriodRangeLabel,
            'presentationData' => $presentationData,
        ]);
    }

    public function saveKpiPresentationBranding()
    {
        if (! $this->isSuperAdminForKpiPresentation()) {
            return redirect()->to(site_url('dashboard'))->with('error', 'Fitur Presentasi KPI Markom hanya dapat diakses oleh Super Admin.');
        }

        $institution = strtolower(trim((string) ($this->request->getPost('institution') ?? 'ubsi')));
        if (! in_array($institution, ['ubsi', 'unm', 'cu'], true)) {
            return redirect()->back()->with('error', 'Kampus/institusi presentasi tidak valid.');
        }

        $endMonth = trim((string) ($this->request->getPost('end_month') ?? date('Y-m')));
        if (preg_match('/^\d{4}-\d{2}$/', $endMonth) !== 1) {
            $endMonth = date('Y-m');
        }
        $startMonth = trim((string) ($this->request->getPost('start_month') ?? ''));
        if (preg_match('/^\d{4}-\d{2}$/', $startMonth) !== 1) {
            $tmpEnd = \DateTimeImmutable::createFromFormat('Y-m-d', $endMonth . '-01') ?: new \DateTimeImmutable(date('Y-m-01'));
            $startMonth = $tmpEnd->modify('-2 months')->format('Y-m');
        }
        $postView = strtolower(trim((string) ($this->request->getPost('view') ?? 'slides')));
        if (! in_array($postView, ['report', 'slides'], true)) {
            $postView = 'slides';
        }
        $brandingRedirectQuery = 'one-campus/presentation?view=' . urlencode($postView)
            . '&institution=' . urlencode($institution)
            . '&start_month=' . urlencode($startMonth)
            . '&end_month=' . urlencode($endMonth);

        $raw = \App\Models\SystemSettingModel::getSetting('kpi_presentation_branding_json', '{}');
        $stored = json_decode((string) $raw, true);
        if (! is_array($stored)) {
            $stored = [];
        }
        $defaults = $this->kpiPresentationDefaults();
        $current = array_merge($defaults[$institution], is_array($stored[$institution] ?? null) ? $stored[$institution] : []);

        $template = trim((string) ($this->request->getPost('template') ?? $current['template']));
        if (! in_array($template, ['executive-navy', 'modern-light', 'midnight-pro'], true)) {
            $template = $defaults[$institution]['template'];
        }

        $sanitizeHex = static function (?string $hex, string $fallback): string {
            $val = strtoupper(trim((string) $hex));
            return preg_match('/^#[0-9A-F]{6}$/', $val) === 1 ? $val : $fallback;
        };

        $primaryColor = $sanitizeHex($this->request->getPost('primary_color'), $current['primary_color']);
        $accentColor = $sanitizeHex($this->request->getPost('accent_color'), $current['accent_color']);
        $darkBg = $sanitizeHex($this->request->getPost('dark_bg'), $current['dark_bg']);
        $colorMode = in_array((string) $this->request->getPost('color_mode'), ['logo', 'custom'], true)
            ? (string) $this->request->getPost('color_mode')
            : ($current['color_mode'] ?? 'custom');

        $logoDir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'kpi_logos';
        if (! is_dir($logoDir)) {
            @mkdir($logoDir, 0775, true);
        }

        $logoFileName = (string) ($current['logo_file'] ?? '');
        if ((string) $this->request->getPost('remove_logo') === '1') {
            if ($logoFileName !== '' && is_file($logoDir . DIRECTORY_SEPARATOR . basename($logoFileName))) {
                @unlink($logoDir . DIRECTORY_SEPARATOR . basename($logoFileName));
            }
            $logoFileName = '';
        }

        $uploadedLogo = $this->request->getFile('logo_file');
        if ($uploadedLogo && $uploadedLogo->isValid() && ! $uploadedLogo->hasMoved()) {
            $ext = strtolower($uploadedLogo->getClientExtension() ?: pathinfo($uploadedLogo->getClientName(), PATHINFO_EXTENSION));
            if (! in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg'], true)) {
                return redirect()->to(site_url($brandingRedirectQuery))
                    ->with('error', 'Format logo harus PNG, JPG, WEBP, atau SVG.');
            }
            if ((int) $uploadedLogo->getSize() > 5 * 1024 * 1024) {
                return redirect()->to(site_url($brandingRedirectQuery))
                    ->with('error', 'Ukuran logo maksimal 5 MB.');
            }

            if ($logoFileName !== '' && is_file($logoDir . DIRECTORY_SEPARATOR . basename($logoFileName))) {
                @unlink($logoDir . DIRECTORY_SEPARATOR . basename($logoFileName));
            }

            $newFileName = 'logo-' . $institution . '-' . date('YmdHis') . '.' . $ext;
            $uploadedLogo->move($logoDir, $newFileName, true);
            $logoFileName = $newFileName;
        }

        $stored[$institution] = [
            'template' => $template,
            'primary_color' => $primaryColor,
            'accent_color' => $accentColor,
            'dark_bg' => $darkBg,
            'color_mode' => $colorMode,
            'logo_file' => $logoFileName,
        ];

        \App\Models\SystemSettingModel::setSetting(
            'kpi_presentation_branding_json',
            json_encode($stored, JSON_UNESCAPED_UNICODE),
            'Konfigurasi logo, tema warna, dan template presentasi KPI Markom untuk 3 kampus (UBSI, UNM, Cyber University)'
        );

        return redirect()->to(site_url($brandingRedirectQuery))
            ->with('success', 'Pengaturan logo, warna, dan template presentasi untuk ' . $defaults[$institution]['short_name'] . ' berhasil disimpan.');
    }

    public function kpiPresentationLogo(string $institution)
    {
        if (! $this->isSuperAdminForKpiPresentation()) {
            return $this->response->setStatusCode(403);
        }

        $key = strtolower(trim($institution));
        if (! in_array($key, ['ubsi', 'unm', 'cu'], true)) {
            return $this->response->setStatusCode(404);
        }

        $branding = $this->kpiPresentationBranding();
        $fileName = basename((string) ($branding[$key]['logo_file'] ?? ''));
        if ($fileName === '') {
            return $this->response->setStatusCode(404);
        }

        $absPath = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'kpi_logos' . DIRECTORY_SEPARATOR . $fileName;
        if (! is_file($absPath)) {
            return $this->response->setStatusCode(404);
        }

        $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => 'image/png',
        };

        return $this->response
            ->setHeader('Content-Type', $mime)
            ->setHeader('Cache-Control', 'public, max-age=86400')
            ->setBody((string) file_get_contents($absPath));
    }

    private function kpiPresentationDefaults(): array
    {
        return [
            'ubsi' => [
                'name' => 'Universitas Bina Sarana Informatika (UBSI)',
                'short_name' => 'UBSI',
                'subtitle' => 'UBSI · DMER (MARKOM)',
                'template' => 'executive-navy',
                'primary_color' => '#1D4ED8',
                'accent_color' => '#F59E0B',
                'dark_bg' => '#0B1120',
                'color_mode' => 'custom',
                'logo_file' => '',
                'logo_url' => '',
            ],
            'unm' => [
                'name' => 'Universitas Nusa Mandiri (UNM)',
                'short_name' => 'Nusa Mandiri',
                'subtitle' => 'UNIVERSITAS NUSA MANDIRI · DMER (MARKOM)',
                'template' => 'modern-light',
                'primary_color' => '#0F766E',
                'accent_color' => '#F59E0B',
                'dark_bg' => '#062825',
                'color_mode' => 'custom',
                'logo_file' => '',
                'logo_url' => '',
            ],
            'cu' => [
                'name' => 'Cyber University',
                'short_name' => 'Cyber University',
                'subtitle' => 'CYBER UNIVERSITY · DMER (MARKOM)',
                'template' => 'midnight-pro',
                'primary_color' => '#B91C1C',
                'accent_color' => '#FBBF24',
                'dark_bg' => '#1A0B0E',
                'color_mode' => 'custom',
                'logo_file' => '',
                'logo_url' => '',
            ],
        ];
    }

    private function kpiPresentationBranding(): array
    {
        $defaults = $this->kpiPresentationDefaults();
        $raw = \App\Models\SystemSettingModel::getSetting('kpi_presentation_branding_json', '{}');
        $stored = json_decode((string) $raw, true);
        if (! is_array($stored)) {
            $stored = [];
        }

        $logoDir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'kpi_logos';
        foreach ($defaults as $key => &$cfg) {
            if (is_array($stored[$key] ?? null)) {
                $cfg = array_merge($cfg, $stored[$key]);
            }
            $fileName = basename((string) ($cfg['logo_file'] ?? ''));
            $absPath = $fileName !== '' ? ($logoDir . DIRECTORY_SEPARATOR . $fileName) : '';
            if ($absPath !== '' && is_file($absPath)) {
                $cfg['logo_url'] = site_url('one-campus/presentation/logo/' . $key) . '?v=' . ((int) @filemtime($absPath));
            } else {
                $cfg['logo_file'] = '';
                $cfg['logo_url'] = '';
            }
        }
        unset($cfg);

        return $defaults;
    }

    private function institutionKeyForCampus(array $campus): string
    {
        $text = strtoupper(trim(implode(' ', [
            (string) ($campus['name'] ?? ''),
            (string) ($campus['kode_ubsi'] ?? ''),
            (string) ($campus['campus_code'] ?? ''),
        ])));

        if (str_contains($text, 'NUSA MANDIRI') || preg_match('/\bUNM\b/', $text) === 1) {
            return 'unm';
        }
        if (str_contains($text, 'CYBER') || preg_match('/\bCU\b/', $text) === 1) {
            return 'cu';
        }

        return 'ubsi';
    }

    private function kpiPresentationIndonesianMonthLabel(\DateTimeInterface $date, bool $withYear): string
    {
        $names = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];
        $m = (int) $date->format('n');
        $label = $names[$m] ?? $date->format('M');

        return $withYear ? ($label . ' ' . $date->format('Y')) : $label;
    }

    public function exportOneCampusTwoEvent()
    {
        return $this->exportOneCampusEventProgram('two-event', 'One Campus Two Event', 'one-campus-two-event');
    }

    public function exportOneCampusTwoHangout()
    {
        return $this->exportOneCampusEventProgram('two-hangout', 'One Campus Two Hangout', 'one-campus-two-hangout');
    }

    private function oneCampusFilteredEventRows(string $programKey, ?int $campusId, string $eventMonth): array
    {
        $allEventsRaw = (new EventModel())->withCreator()->orderBy('event_date', 'DESC')->findAll();
        $normalizedEvents = array_map(fn (array $ev): array => $this->normalizeEvent($ev), $allEventsRaw);
        $campusEvents = $this->filterEventsByCampus($normalizedEvents, $campusId);

        $filtered = array_values(array_filter($campusEvents, function (array $ev) use ($programKey, $eventMonth): bool {
            $status = strtolower(trim((string) ($ev['status'] ?? '')));
            if (! in_array($status, ['disetujui', 'selesai'], true)) {
                return false;
            }
            if ($eventMonth !== '' && substr((string) ($ev['date'] ?? ''), 0, 7) !== $eventMonth) {
                return false;
            }
            $category = (string) ($ev['category'] ?? '');

            return $programKey === 'two-hangout'
                ? $this->isOpenhouseCategory($category)
                : $this->isOneCampusTwoEventCategory($category);
        }));

        if ($filtered === []) {
            return [];
        }

        // Cek kelengkapan 4 dokumen wajib (Proposal, Laporan, Dokumentasi Foto, Dokumentasi Video)
        $eventIds = [];
        $eventCodeById = [];
        foreach ($filtered as $ev) {
            $eid = (int) ($ev['db_id'] ?? 0);
            if ($eid > 0) {
                $eventIds[] = $eid;
                $eventCodeById[$eid] = (string) ($ev['id'] ?? '');
            }
        }
        $eventIds = array_values(array_unique($eventIds));
        $requiredMap = $this->completionReportChecklistNames(); // ['laporan' => 'Laporan', 'proposal' => 'Proposal', 'foto' => 'Link Dokumentasi Foto', 'video' => 'Link Dokumentasi Video']
        $docsByEvent = [];
        $docLinksByEvent = [];
        $checklistUploaderByEvent = [];
        foreach ($eventIds as $eid) {
            $docsByEvent[$eid] = ['proposal' => false, 'laporan' => false, 'foto' => false, 'video' => false];
            $docLinksByEvent[$eid] = ['proposal' => '', 'laporan' => '', 'foto' => '', 'video' => ''];
        }

        $resolveDocUrl = static function (string $raw, string $docKey, string $eventCode): string {
            $trimmed = trim($raw);
            if ($trimmed === '') {
                return '';
            }
            if (preg_match('/^https?:\/\//i', $trimmed) === 1) {
                return $trimmed;
            }
            if ($docKey === 'proposal' && $eventCode !== '') {
                return site_url('events/' . $eventCode . '/documents/proposal/file');
            }
            if ($docKey === 'laporan' && $eventCode !== '') {
                return site_url('events/' . $eventCode . '/documents/report/file');
            }

            return $trimmed;
        };

        if ($eventIds !== []) {
            $checklistNames = array_merge(array_values($requiredMap), ['Link Upload Dokumentasi After Event']);
            $checklistItems = (new EventChecklistItemModel())
                ->select('event_checklist_items.*, submitter.name AS submitter_name')
                ->join('users AS submitter', 'submitter.id = event_checklist_items.submitted_by', 'left')
                ->whereIn('event_checklist_items.event_id', $eventIds)
                ->whereIn('event_checklist_items.name', $checklistNames)
                ->findAll();

            foreach ($checklistItems as $item) {
                $rawLink = trim((string) ($item['drive_link'] ?? ''));
                if ($rawLink === '') {
                    continue;
                }
                $eid = (int) ($item['event_id'] ?? 0);
                if (! isset($docsByEvent[$eid])) {
                    continue;
                }

                $itemNameNorm = strtolower(trim((string) ($item['name'] ?? '')));
                $k = match ($itemNameNorm) {
                    'proposal' => 'proposal',
                    'laporan' => 'laporan',
                    'link dokumentasi foto' => 'foto',
                    'link dokumentasi video' => 'video',
                    'link upload dokumentasi after event' => 'video',
                    default => null,
                };
                if ($k === null) {
                    continue;
                }

                $isLegacyAlias = $itemNameNorm === 'link upload dokumentasi after event';
                if (! $isLegacyAlias) {
                    $docsByEvent[$eid][$k] = true;
                }
                if ($docLinksByEvent[$eid][$k] === '' || ! $isLegacyAlias) {
                    $docLinksByEvent[$eid][$k] = $resolveDocUrl($rawLink, $k, $eventCodeById[$eid] ?? '');
                }

                $submitterName = trim((string) ($item['submitter_name'] ?? ''));
                if ($submitterName !== '' && ! isset($checklistUploaderByEvent[$eid])) {
                    $checklistUploaderByEvent[$eid] = $submitterName;
                }
            }
            foreach ((new ProposalModel())->whereIn('event_id', $eventIds)->findAll() as $p) {
                $eid = (int) ($p['event_id'] ?? 0);
                $rawLink = trim((string) ($p['document_link'] ?? ''));
                if (isset($docsByEvent[$eid]) && $rawLink !== '') {
                    $docsByEvent[$eid]['proposal'] = true;
                    if ($docLinksByEvent[$eid]['proposal'] === '') {
                        $docLinksByEvent[$eid]['proposal'] = $resolveDocUrl($rawLink, 'proposal', $eventCodeById[$eid] ?? '');
                    }
                }
            }
            foreach ((new ReportModel())->whereIn('event_id', $eventIds)->findAll() as $r) {
                $eid = (int) ($r['event_id'] ?? 0);
                $rawLink = trim((string) ($r['document_link'] ?? ''));
                if (isset($docsByEvent[$eid]) && $rawLink !== '') {
                    $docsByEvent[$eid]['laporan'] = true;
                    if ($docLinksByEvent[$eid]['laporan'] === '') {
                        $docLinksByEvent[$eid]['laporan'] = $resolveDocUrl($rawLink, 'laporan', $eventCodeById[$eid] ?? '');
                    }
                }
            }
        }

        foreach ($filtered as &$ev) {
            $eid = (int) ($ev['db_id'] ?? 0);
            $flags = $docsByEvent[$eid] ?? ['proposal' => false, 'laporan' => false, 'foto' => false, 'video' => false];
            $doneCount = count(array_filter($flags));
            $isAllComplete = $doneCount === 4;
            $picName = trim((string) ($ev['created_by'] ?? ''));
            if ($picName === '' || ctype_digit($picName)) {
                $picName = (string) ($checklistUploaderByEvent[$eid] ?? '');
            }
            $ev['pic_name'] = $picName !== '' ? $picName : '-';
            $ev['docs_links'] = $docLinksByEvent[$eid] ?? ['proposal' => '', 'laporan' => '', 'foto' => '', 'video' => ''];
            $ev['docs_complete'] = $isAllComplete;
            $ev['docs_count'] = $doneCount;
            $ev['docs_flags'] = $flags;
            // Event dianggap Selesai hanya jika 4 kebutuhan dokumen (Proposal, Laporan, Foto, Video) sudah terupload
            if ($isAllComplete) {
                $ev['effective_status'] = 'selesai';
            } elseif (strtolower((string) ($ev['status'] ?? '')) === 'selesai') {
                $ev['effective_status'] = 'disetujui';
            } else {
                $ev['effective_status'] = strtolower((string) ($ev['status'] ?? 'disetujui'));
            }
        }
        unset($ev);

        return $filtered;
    }

    private function exportOneCampusEventProgram(string $programKey, string $sheetTitle, string $filePrefix)
    {
        $campuses = (new CampusModel())->orderBy('name', 'ASC')->findAll();
        $selectedCampusId = $this->selectedOneCampusId($campuses);
        $campusScope = $this->currentOneCampusScope();
        if ($campusScope !== null) {
            $selectedCampusId = $campusScope > 0 ? $campusScope : null;
        }
        $eventMonth = trim((string) ($this->request->getGet('event_month') ?? ''));
        if (preg_match('/^\d{4}-\d{2}$/', $eventMonth) !== 1) {
            $eventMonth = '';
        }

        $items = $this->oneCampusFilteredEventRows($programKey, $selectedCampusId, $eventMonth);

        $rows = [
            [
                'No',
                'Kode Event',
                'Kampus',
                'Judul Kegiatan',
                'Kategori',
                'Tanggal Mulai',
                'Tanggal Selesai',
                'Waktu',
                'Lokasi',
                'PIC',
                'Kelengkapan Dokumen',
                'Link Proposal',
                'Link Laporan',
                'Link Dokumentasi Foto',
                'Link Dokumentasi Video',
                'Status',
            ],
        ];
        foreach ($items as $index => $ev) {
            $docsCount = (int) ($ev['docs_count'] ?? 0);
            $effStatus = (string) ($ev['effective_status'] ?? $ev['status'] ?? 'disetujui');
            $picName = trim((string) ($ev['pic_name'] ?? ($ev['created_by'] ?? '')));
            $links = is_array($ev['docs_links'] ?? null) ? $ev['docs_links'] : [];
            $rows[] = [
                (string) ($index + 1),
                (string) ($ev['id'] ?? '-'),
                (string) ($ev['campus'] ?? '-'),
                (string) ($ev['title'] ?? '-'),
                (string) ($ev['category'] ?? '-'),
                (string) ($ev['date'] ?? '-'),
                (string) ($ev['end_date'] ?? $ev['date'] ?? '-'),
                (string) ($ev['time'] ?? '-'),
                (string) ($ev['location'] ?? '-'),
                $picName !== '' ? $picName : '-',
                $docsCount . '/4 ' . ($docsCount === 4 ? 'Lengkap' : 'Dokumen'),
                ($links['proposal'] ?? '') !== '' ? (string) $links['proposal'] : '-',
                ($links['laporan'] ?? '') !== '' ? (string) $links['laporan'] : '-',
                ($links['foto'] ?? '') !== '' ? (string) $links['foto'] : '-',
                ($links['video'] ?? '') !== '' ? (string) $links['video'] : '-',
                ucfirst($effStatus),
            ];
        }

        $suffix = $eventMonth !== '' ? '-' . $eventMonth : '';
        $filename = $filePrefix . $suffix . '-' . date('Ymd-His') . '.xlsx';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($this->xlsxFromRows($rows, $sheetTitle));
    }

    public function oneCampusOjt(): string
    {
        return $this->oneCampus('ojt');
    }

    public function oneCampusSchools(): string
    {
        return $this->oneCampus('school');
    }

    public function oneCampusSchoolsMap(): string
    {
        OneCampusSchoolReportModel::ensureGeoColumnsOnce();
        CampusModel::ensureLocationColumnsOnce();
        CampusModel::seedDefaultCampusLocationsOnce();
        \App\Models\PmbHistoricalSchoolStatModel::ensureTableOnce();
        \App\Models\PmbHistoricalSchoolStatModel::seedPmb2026IfEmptyOnce();

        $campuses = (new CampusModel())->orderBy('name', 'ASC')->findAll();
        $visibleCampuses = $this->visibleOneCampusCampuses($campuses);
        $selectedCampusId = $this->selectedOneCampusId($campuses);
        $campusScope = $this->currentOneCampusScope();
        if ($campusScope !== null) {
            $selectedCampusId = $campusScope > 0 ? $campusScope : null;
        }

        $schoolReports = (new OneCampusSchoolReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll();
        $defaultPmbPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_pmb_period', 'Agustus 2026 - September 2027');
        $availablePmbPeriods = $this->getAvailablePmbPeriods();
        if (! isset($availablePmbPeriods[$defaultPmbPeriod])) {
            $availablePmbPeriods = [$defaultPmbPeriod => $defaultPmbPeriod] + $availablePmbPeriods;
        }

        $selectedPmbPeriod = trim((string) ($this->request->getGet('pmb_period') ?? ''));
        if ($selectedPmbPeriod === '' || ($selectedPmbPeriod !== 'all' && ! isset($availablePmbPeriods[$selectedPmbPeriod]))) {
            $selectedPmbPeriod = $defaultPmbPeriod;
        }

        $campusSchoolReports = $this->filterOneCampusReportsByCampus($schoolReports, $selectedCampusId);
        $pmbPeriodCounts = [];
        foreach ($availablePmbPeriods as $pKey => $pLabel) {
            $pmbPeriodCounts[$pKey] = count(array_filter($campusSchoolReports, fn (array $s): bool => ($s['pmb_period'] ?? $defaultPmbPeriod) === $pKey));
        }
        $pmbPeriodCounts['all'] = count($campusSchoolReports);

        if ($selectedPmbPeriod !== 'all') {
            $filteredSchoolReports = array_values(array_filter(
                $campusSchoolReports,
                fn (array $s): bool => ($s['pmb_period'] ?? $defaultPmbPeriod) === $selectedPmbPeriod
            ));
        } else {
            $filteredSchoolReports = $campusSchoolReports;
        }

        // Batch-load matching national_schools by NPSN for district/address enrichment
        $npsns = [];
        foreach ($filteredSchoolReports as $sch) {
            $n = trim((string) ($sch['npsn'] ?? ''));
            if ($n !== '') {
                $npsns[$n] = true;
            }
        }
        $nationalByNpsn = [];
        if ($npsns !== []) {
            $natRows = (new \App\Models\NationalSchoolModel())
                ->whereIn('npsn', array_keys($npsns))
                ->findAll();
            foreach ($natRows as $nat) {
                $nationalByNpsn[trim((string) ($nat['npsn'] ?? ''))] = $nat;
            }
        }

        // Build campus profiles, institution mapping & coordinates map across ALL campuses (so campus-scoped views also detect cross-campus conflicts)
        $campusCoordById = [];
        $campusProfileById = [];
        $campusInstitutionById = [];
        $campusNameById = [];
        foreach ($campuses as $campusRowAll) {
            $cidAll = (int) ($campusRowAll['id'] ?? 0);
            $cNameAll = (string) ($campusRowAll['name'] ?? '');
            $instAll = \App\Libraries\SchoolMapGeoService::resolveInstitution($cNameAll);
            $campusInstitutionById[$cidAll] = $instAll;
            $campusNameById[$cidAll] = $cNameAll;
            $cProfileAll = \App\Libraries\SchoolMapGeoService::resolveCampusProfile($campusRowAll);
            $campusProfileById[$cidAll] = $cProfileAll;
            if ($cProfileAll['lat'] !== null && $cProfileAll['lng'] !== null) {
                $campusCoordById[$cidAll] = [
                    'lat' => $cProfileAll['lat'],
                    'lng' => $cProfileAll['lng'],
                    'city' => $cProfileAll['city'],
                ];
            }
        }

        $mapCampuses = [];
        foreach ($visibleCampuses as $campusRow) {
            $cid = (int) ($campusRow['id'] ?? 0);
            $cName = (string) ($campusRow['name'] ?? '');
            $cProfile = $campusProfileById[$cid] ?? \App\Libraries\SchoolMapGeoService::resolveCampusProfile($campusRow);
            $instCode = $campusInstitutionById[$cid] ?? \App\Libraries\SchoolMapGeoService::resolveInstitution($cName);
            if ($cProfile['lat'] !== null && $cProfile['lng'] !== null) {
                if ($selectedCampusId === null || $selectedCampusId === $cid) {
                    $mapCampuses[] = [
                        'id' => $cid,
                        'name' => $cName,
                        'code' => (string) ($campusRow['campus_code'] ?? ''),
                        'institution' => $instCode,
                        'institution_label' => \App\Libraries\SchoolMapGeoService::institutionLabel($instCode),
                        'city' => $cProfile['city'],
                        'address' => $cProfile['address'],
                        'coverage_cities' => $cProfile['coverage_cities'],
                        'coverage_districts' => $cProfile['coverage_districts'],
                        'lat' => $cProfile['lat'],
                        'lng' => $cProfile['lng'],
                        'can_edit_pin' => $this->canEditCampusPin($cid),
                        'update_coords_url' => site_url('one-campus/campuses/' . $cid . '/coordinates'),
                    ];
                }
            }
        }

        // Detect same-institution duplicate school claims across ALL campuses in selected PMB period
        $conflictGroups = [];
        foreach ($schoolReports as $repAll) {
            $rowPeriod = trim((string) ($repAll['pmb_period'] ?? '')) ?: $defaultPmbPeriod;
            if ($selectedPmbPeriod !== 'all' && $rowPeriod !== $selectedPmbPeriod) {
                continue;
            }
            $repCid = (int) ($repAll['campus_id'] ?? 0);
            $repInst = $campusInstitutionById[$repCid] ?? 'OTHER';
            if ($repCid <= 0 || in_array($repInst, ['EXCLUDED', 'OTHER'], true)) {
                continue;
            }
            $repNpsn = trim((string) ($repAll['npsn'] ?? ''));
            $repCityKey = \App\Libraries\SchoolMapGeoService::normalizeCityKey((string) ($repAll['city'] ?? ''));
            $schoolKey = $repNpsn !== ''
                ? ('npsn:' . $repNpsn)
                : ('name:' . strtolower(trim((string) ($repAll['school_name'] ?? ''))) . '|' . $repCityKey);
            $groupKey = $repInst . '|' . $rowPeriod . '|' . $schoolKey;

            if (! isset($conflictGroups[$groupKey])) {
                $conflictGroups[$groupKey] = [
                    'campuses' => [],
                    'reports' => [],
                ];
            }
            $conflictGroups[$groupKey]['campuses'][$repCid] = $campusNameById[$repCid] ?? (string) ($repAll['campus_name'] ?? ('Kampus #' . $repCid));
            $conflictGroups[$groupKey]['reports'][] = [
                'id' => (int) ($repAll['id'] ?? 0),
                'campus_id' => $repCid,
            ];
        }

        $conflictMetaByReportId = [];
        $conflictGroupKeyByReportId = [];
        foreach ($conflictGroups as $gKey => $grp) {
            if (count($grp['campuses']) < 2) {
                continue;
            }
            foreach ($grp['reports'] as $gRep) {
                $rid = (int) $gRep['id'];
                $rcid = (int) $gRep['campus_id'];
                $otherNames = [];
                foreach ($grp['campuses'] as $ocid => $ocName) {
                    if ($ocid !== $rcid) {
                        $otherNames[] = $ocName;
                    }
                }
                $conflictMetaByReportId[$rid] = $otherNames;
                $conflictGroupKeyByReportId[$rid] = $gKey;
            }
        }

        // Aggregate national school totals per normalized city key
        $nationalCityTotals = [];
        $nationalCityRows = \Illuminate\Support\Facades\DB::table('national_schools')
            ->select('city', \Illuminate\Support\Facades\DB::raw('COUNT(*) AS total'))
            ->groupBy('city')
            ->get();
        foreach ($nationalCityRows as $ncRow) {
            $rawCity = trim((string) ($ncRow->city ?? ''));
            if ($rawCity === '') {
                continue;
            }
            $nKey = \App\Libraries\SchoolMapGeoService::normalizeCityKey($rawCity);
            if ($nKey === '') {
                continue;
            }
            $nationalCityTotals[$nKey] = ($nationalCityTotals[$nKey] ?? 0) + (int) ($ncRow->total ?? 0);
        }

        $histByInst = [];
        foreach (['UBSI', 'UNM', 'CYBER'] as $hInst) {
            $histByInst[$hInst] = \App\Models\PmbHistoricalSchoolStatModel::fetchInstitutionMap($hInst);
        }

        $mapSchools = [];
        $cityBuckets = [];
        $totalPmbSum = 0;
        $bjsActiveTotal = 0;
        $visibleConflictGroupKeys = [];

        foreach ($filteredSchoolReports as $row) {
            $rowId = (int) ($row['id'] ?? 0);
            $cid = (int) ($row['campus_id'] ?? 0);
            $instCode = $campusInstitutionById[$cid] ?? 'OTHER';
            $isConflict = isset($conflictMetaByReportId[$rowId]);
            if ($isConflict && isset($conflictGroupKeyByReportId[$rowId])) {
                $visibleConflictGroupKeys[$conflictGroupKeyByReportId[$rowId]] = true;
            }
            $npsn = trim((string) ($row['npsn'] ?? ''));
            $natRow = $npsn !== '' ? ($nationalByNpsn[$npsn] ?? null) : null;
            $cCoord = $campusCoordById[$cid] ?? null;

            $geo = \App\Libraries\SchoolMapGeoService::resolveSchoolPoint($row, $natRow, $cCoord);
            $hasMou = trim((string) ($row['mou_file'] ?? '')) !== '' || trim((string) ($row['mou_drive_link'] ?? '')) !== '';
            $bjsStatus = (string) ($row['bjs_status'] ?? 'Belum Aktif');
            $pmbCount = (int) ($row['pmb_count'] ?? 0);
            $totalPmbSum += $pmbCount;
            if ($bjsStatus === 'Aktif') {
                $bjsActiveTotal++;
            }

            $resolvedCity = $geo['resolved_city'] !== '' ? $geo['resolved_city'] : 'LAINNYA';
            $cityKey = \App\Libraries\SchoolMapGeoService::normalizeCityKey($resolvedCity);
            if ($cityKey === '') {
                $cityKey = 'LAINNYA';
            }

            $mapSchools[] = [
                'id' => $rowId,
                'school_name' => (string) ($row['school_name'] ?? '-'),
                'npsn' => $npsn,
                'school_type' => (string) ($row['school_type'] ?? 'SMA'),
                'school_status' => (string) ($row['school_status'] ?? 'Negeri'),
                'campus_id' => $cid,
                'campus_name' => (string) ($row['campus_name'] ?? 'Semua Kampus'),
                'campus_code' => (string) ($row['campus_kode_kampus'] ?? ''),
                'institution' => $instCode,
                'institution_label' => \App\Libraries\SchoolMapGeoService::institutionLabel($instCode),
                'is_conflict' => $isConflict,
                'conflict_campuses' => $conflictMetaByReportId[$rowId] ?? [],
                'city' => $resolvedCity,
                'city_key' => $cityKey,
                'district' => $geo['district'],
                'subdistrict' => $geo['subdistrict'],
                'address' => $geo['address'],
                'bjs_status' => $bjsStatus,
                'has_mou' => $hasMou,
                'mou_url' => ! empty($row['mou_file']) ? site_url('one-campus/schools/' . $row['id'] . '/mou') : '',
                'mou_drive_link' => (string) ($row['mou_drive_link'] ?? ''),
                'pmb_count' => $pmbCount,
                'hist_pmb_2026_campus' => ($npsn !== '' && isset($histByInst[$instCode])) ? (int) ($histByInst[$instCode]['by_npsn_campus'][$npsn][$cid] ?? 0) : 0,
                'hist_pmb_2026_inst' => ($npsn !== '' && isset($histByInst[$instCode])) ? (int) ($histByInst[$instCode]['by_npsn_inst'][$npsn] ?? 0) : 0,
                'lat' => $geo['lat'],
                'lng' => $geo['lng'],
                'precision' => $geo['precision'],
                'edit_url' => site_url('one-campus/schools/' . $row['id'] . '/edit'),
                'geocode_url' => site_url('one-campus/schools/' . $row['id'] . '/coordinates'),
            ];

            if (! isset($cityBuckets[$cityKey])) {
                $cityCenter = \App\Libraries\SchoolMapGeoService::cityCoordinates($resolvedCity)
                    ?? ['lat' => $geo['lat'], 'lng' => $geo['lng']];
                $cityBuckets[$cityKey] = [
                    'city' => $resolvedCity,
                    'city_key' => $cityKey,
                    'partner_count' => 0,
                    'mou_uploaded' => 0,
                    'bjs_active' => 0,
                    'pmb_total' => 0,
                    'npsns' => [],
                    'lat' => $cityCenter['lat'],
                    'lng' => $cityCenter['lng'],
                ];
            }

            $cityBuckets[$cityKey]['partner_count']++;
            if ($hasMou) {
                $cityBuckets[$cityKey]['mou_uploaded']++;
            }
            if ($bjsStatus === 'Aktif') {
                $cityBuckets[$cityKey]['bjs_active']++;
            }
            $cityBuckets[$cityKey]['pmb_total'] += $pmbCount;
            if ($npsn !== '') {
                $cityBuckets[$cityKey]['npsns'][$npsn] = true;
            }
        }

        // When filtered to a specific campus, ensure its coverage cities always appear in Gap Analysis even with 0 partners
        if ($selectedCampusId !== null && isset($campusProfileById[$selectedCampusId])) {
            $covRaw = (string) ($campusProfileById[$selectedCampusId]['coverage_cities'] ?? '');
            foreach (array_filter(array_map('trim', explode(',', $covRaw))) as $covCity) {
                $covKey = \App\Libraries\SchoolMapGeoService::normalizeCityKey($covCity);
                if ($covKey !== '' && ! isset($cityBuckets[$covKey])) {
                    $covCenter = \App\Libraries\SchoolMapGeoService::cityCoordinates($covCity)
                        ?? ['lat' => $campusCoordById[$selectedCampusId]['lat'] ?? -6.2088, 'lng' => $campusCoordById[$selectedCampusId]['lng'] ?? 106.8456];
                    $cityBuckets[$covKey] = [
                        'city' => $covCity,
                        'city_key' => $covKey,
                        'partner_count' => 0,
                        'mou_uploaded' => 0,
                        'bjs_active' => 0,
                        'pmb_total' => 0,
                        'npsns' => [],
                        'lat' => $covCenter['lat'],
                        'lng' => $covCenter['lng'],
                    ];
                }
            }
        }

        $cityCoverage = [];
        foreach ($cityBuckets as $cKey => $bucket) {
            $natTotal = (int) ($nationalCityTotals[$cKey] ?? 0);
            $matchedPartners = count($bucket['npsns']) > 0 ? count($bucket['npsns']) : $bucket['partner_count'];
            $unpartnered = $natTotal > 0 ? max(0, $natTotal - $matchedPartners) : 0;
            $penetrationPct = $natTotal > 0 ? round(min(100, ($matchedPartners / $natTotal) * 100), 1) : null;

            $cityCoverage[] = [
                'city' => $bucket['city'],
                'city_key' => $cKey,
                'partner_count' => $bucket['partner_count'],
                'mou_uploaded' => $bucket['mou_uploaded'],
                'bjs_active' => $bucket['bjs_active'],
                'pmb_total' => $bucket['pmb_total'],
                'national_total' => $natTotal,
                'unpartnered_count' => $unpartnered,
                'penetration_pct' => $penetrationPct,
                'lat' => $bucket['lat'],
                'lng' => $bucket['lng'],
            ];
        }

        usort($cityCoverage, static function (array $a, array $b): int {
            if ($b['partner_count'] !== $a['partner_count']) {
                return $b['partner_count'] <=> $a['partner_count'];
            }
            return strcasecmp($a['city'], $b['city']);
        });

        $selectedRecCampusId = $selectedCampusId ?: (int) (($visibleCampuses[0]['id'] ?? 0));

        return $this->render('pages/one_campus_schools_map', [
            'title' => 'Peta Mitra Sekolah - One Campus Sixty School',
            'active' => 'one-campus-school-map',
            'campuses' => $visibleCampuses,
            'selectedOneCampusId' => $selectedCampusId,
            'selectedRecCampusId' => $selectedRecCampusId,
            'isCampusScopedUser' => $campusScope !== null && $campusScope > 0,
            'selectedOneCampusName' => $this->campusNameById($campuses, $selectedCampusId),
            'defaultPmbPeriod' => $defaultPmbPeriod,
            'selectedPmbPeriod' => $selectedPmbPeriod,
            'availablePmbPeriods' => $availablePmbPeriods,
            'pmbPeriodCounts' => $pmbPeriodCounts,
            'mapSchools' => $mapSchools,
            'mapCampuses' => $mapCampuses,
            'cityCoverage' => $cityCoverage,
            'mapSummary' => [
                'total_schools' => count($mapSchools),
                'bjs_active' => $bjsActiveTotal,
                'city_count' => count($cityCoverage),
                'pmb_total' => $totalPmbSum,
                'conflict_count' => count($visibleConflictGroupKeys),
            ],
        ]);
    }

    public function oneCampusSchoolsMapRecommendations()
    {
        $cityParam = trim((string) ($this->request->getGet('city') ?? ''));
        if ($cityParam === '') {
            return $this->response->setJSON([
                'status' => 'error',
                'message' => 'Parameter kota wajib diisi.',
            ]);
        }

        $targetKey = \App\Libraries\SchoolMapGeoService::normalizeCityKey($cityParam);
        $defaultPmbPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_pmb_period', 'Agustus 2026 - September 2027');
        $selectedPmbPeriod = trim((string) ($this->request->getGet('pmb_period') ?? $defaultPmbPeriod));
        $districtFilter = trim((string) ($this->request->getGet('district') ?? ''));
        $typeFilter = strtoupper(trim((string) ($this->request->getGet('type') ?? '')));
        $searchQ = trim((string) ($this->request->getGet('q') ?? ''));
        $sortBy = strtolower(trim((string) ($this->request->getGet('sort') ?? 'distance')));
        if (! in_array($sortBy, ['distance', 'hist_pmb'], true)) {
            $sortBy = 'distance';
        }

        // Find matching raw city names inside national_schools
        $allNatCities = \Illuminate\Support\Facades\DB::table('national_schools')
            ->select('city')
            ->distinct()
            ->pluck('city')
            ->all();
        $matchingCityNames = [];
        foreach ($allNatCities as $rawCity) {
            $rawCityStr = trim((string) $rawCity);
            if ($rawCityStr !== '' && \App\Libraries\SchoolMapGeoService::normalizeCityKey($rawCityStr) === $targetKey) {
                $matchingCityNames[] = $rawCityStr;
            }
        }

        if ($matchingCityNames === []) {
            return $this->response->setJSON([
                'status' => 'success',
                'city' => $cityParam,
                'total_unpartnered' => 0,
                'districts' => [],
                'items' => [],
            ]);
        }

        // Collect already-partnered NPSNs in active campus/PMB scope
        $schoolReports = (new OneCampusSchoolReportModel())->select('npsn, pmb_period')->findAll();
        $partneredNpsns = [];
        foreach ($schoolReports as $sr) {
            $rowPeriod = trim((string) ($sr['pmb_period'] ?? '')) ?: $defaultPmbPeriod;
            if ($selectedPmbPeriod !== 'all' && $rowPeriod !== $selectedPmbPeriod) {
                continue;
            }
            $n = trim((string) ($sr['npsn'] ?? ''));
            if ($n !== '') {
                $partneredNpsns[$n] = true;
            }
        }
        $partneredList = array_keys($partneredNpsns);

        // Districts in this city for filter dropdown
        $districts = \Illuminate\Support\Facades\DB::table('national_schools')
            ->whereIn('city', $matchingCityNames)
            ->whereNotNull('district')
            ->where('district', '!=', '')
            ->distinct()
            ->orderBy('district', 'ASC')
            ->pluck('district')
            ->all();

        $query = \Illuminate\Support\Facades\DB::table('national_schools')
            ->whereIn('city', $matchingCityNames);
        if ($partneredList !== []) {
            $query->whereNotIn('npsn', $partneredList);
        }
        if ($districtFilter !== '') {
            $query->where('district', $districtFilter);
        }
        if ($typeFilter !== '' && in_array($typeFilter, ['SMA', 'SMK', 'MA'], true)) {
            $query->where('school_type', 'like', '%' . $typeFilter . '%');
        }
        if ($searchQ !== '') {
            $query->where(static function ($q) use ($searchQ) {
                $q->where('name', 'like', '%' . $searchQ . '%')
                    ->orWhere('npsn', 'like', '%' . $searchQ . '%')
                    ->orWhere('district', 'like', '%' . $searchQ . '%');
            });
        }

        $totalUnpartnered = (clone $query)->count();
        $rows = $query->orderBy('name', 'ASC')->limit(80)->get();

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'npsn' => (string) ($row->npsn ?? ''),
                'name' => (string) ($row->name ?? '-'),
                'school_type' => (string) ($row->school_type ?? '-'),
                'school_status' => (string) ($row->school_status ?? '-'),
                'city' => (string) ($row->city ?? ''),
                'district' => (string) ($row->district ?? '-'),
                'subdistrict' => (string) ($row->subdistrict ?? ''),
                'address' => (string) ($row->address ?? '-'),
            ];
        }

        return $this->response->setJSON([
            'status' => 'success',
            'city' => $cityParam,
            'total_unpartnered' => $totalUnpartnered,
            'districts' => $districts,
            'items' => $items,
        ]);
    }

    public function oneCampusCampusRecommendations()
    {
        \App\Models\NationalSchoolModel::ensureGeoColumnsOnce();
        OneCampusSchoolReportModel::ensureGeoColumnsOnce();
        CampusModel::ensureLocationColumnsOnce();
        CampusModel::seedDefaultCampusLocationsOnce();
        \App\Models\PmbHistoricalSchoolStatModel::ensureTableOnce();
        \App\Models\PmbHistoricalSchoolStatModel::seedPmb2026IfEmptyOnce();

        $campusScope = $this->currentOneCampusScope();
        $requestedCampusId = (int) ($this->request->getGet('campus_id') ?? 0);
        if ($campusScope !== null && $campusScope > 0) {
            $requestedCampusId = $campusScope;
        }

        $campus = $requestedCampusId > 0 ? (new CampusModel())->find($requestedCampusId) : null;
        if (! $campus) {
            return $this->response->setStatusCode(404)->setJSON([
                'status' => 'error',
                'message' => 'Kampus tidak ditemukan.',
            ]);
        }

        $defaultPmbPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_pmb_period', 'Agustus 2026 - September 2027');
        $selectedPmbPeriod = trim((string) ($this->request->getGet('pmb_period') ?? $defaultPmbPeriod));
        if ($selectedPmbPeriod === '') {
            $selectedPmbPeriod = $defaultPmbPeriod;
        }
        $radiusKm = (int) ($this->request->getGet('radius_km') ?? 10);
        if (! in_array($radiusKm, [5, 10, 15, 20], true)) {
            $radiusKm = 10;
        }
        $tier = strtolower(trim((string) ($this->request->getGet('tier') ?? 'ring1')));
        if (! in_array($tier, ['renewal', 'ring1', 'ring2', 'conflicts'], true)) {
            $tier = 'ring1';
        }
        $typeFilter = strtoupper(trim((string) ($this->request->getGet('type') ?? '')));
        $searchQ = trim((string) ($this->request->getGet('q') ?? ''));
        $sortBy = strtolower(trim((string) ($this->request->getGet('sort') ?? 'distance')));
        if (! in_array($sortBy, ['distance', 'hist_pmb'], true)) {
            $sortBy = 'distance';
        }

        $profile = \App\Libraries\SchoolMapGeoService::resolveCampusProfile($campus);
        $cLat = $profile['lat'];
        $cLng = $profile['lng'];

        $coverageCityKeys = [];
        foreach (array_filter(array_map('trim', explode(',', (string) $profile['coverage_cities']))) as $covCity) {
            $k = \App\Libraries\SchoolMapGeoService::normalizeCityKey($covCity);
            if ($k !== '') {
                $coverageCityKeys[$k] = true;
            }
        }
        if ($coverageCityKeys === [] && $profile['city'] !== '') {
            $k = \App\Libraries\SchoolMapGeoService::normalizeCityKey($profile['city']);
            if ($k !== '') {
                $coverageCityKeys[$k] = true;
            }
        }

        $ring1DistrictKeys = [];
        foreach (array_filter(array_map('trim', explode(',', (string) $profile['coverage_districts']))) as $covDist) {
            $dk = \App\Libraries\SchoolMapGeoService::normalizeDistrictKey($covDist);
            if ($dk !== '') {
                $ring1DistrictKeys[$dk] = true;
            }
        }

        // Build full campus profile + institution directory for per-institution conflict & distance checks
        $campusInstById = [];
        $campusMeta = [];
        foreach ((new CampusModel())->orderBy('name', 'ASC')->findAll() as $cItem) {
            $cid = (int) ($cItem['id'] ?? 0);
            $cName = (string) ($cItem['name'] ?? '');
            $instCode = \App\Libraries\SchoolMapGeoService::resolveInstitution($cName);
            $campusInstById[$cid] = $instCode;
            if ($cid <= 0 || in_array($instCode, ['EXCLUDED', 'OTHER'], true)) {
                continue;
            }
            $cProf = \App\Libraries\SchoolMapGeoService::resolveCampusProfile($cItem);
            $cCityKeys = [];
            foreach (array_filter(array_map('trim', explode(',', (string) $cProf['coverage_cities']))) as $cc) {
                $ck = \App\Libraries\SchoolMapGeoService::normalizeCityKey($cc);
                if ($ck !== '') {
                    $cCityKeys[$ck] = true;
                }
            }
            if ($cCityKeys === [] && $cProf['city'] !== '') {
                $ck = \App\Libraries\SchoolMapGeoService::normalizeCityKey($cProf['city']);
                if ($ck !== '') {
                    $cCityKeys[$ck] = true;
                }
            }
            $cDistKeys = [];
            foreach (array_filter(array_map('trim', explode(',', (string) $cProf['coverage_districts']))) as $cd) {
                $dk = \App\Libraries\SchoolMapGeoService::normalizeDistrictKey($cd);
                if ($dk !== '') {
                    $cDistKeys[$dk] = true;
                }
            }
            $campusMeta[$cid] = [
                'id' => $cid,
                'name' => $cName,
                'institution' => $instCode,
                'institution_label' => \App\Libraries\SchoolMapGeoService::institutionLabel($instCode),
                'city' => $cProf['city'],
                'lat' => $cProf['lat'],
                'lng' => $cProf['lng'],
                'city_keys' => $cCityKeys,
                'district_keys' => $cDistKeys,
            ];
        }

        $targetInstitution = $campusInstById[$requestedCampusId]
            ?? \App\Libraries\SchoolMapGeoService::resolveInstitution((string) ($campus['name'] ?? ''));

        $instHist = ! in_array($targetInstitution, ['EXCLUDED', 'OTHER'], true)
            ? \App\Models\PmbHistoricalSchoolStatModel::fetchInstitutionMap($targetInstitution)
            : null;
        $histByNpsnCampus = $instHist['by_npsn_campus'] ?? [];
        $histByNpsnInst = $instHist['by_npsn_inst'] ?? [];

        $sameInstOtherCampuses = [];
        $nearbySameInstCampuses = [];
        if (! in_array($targetInstitution, ['EXCLUDED', 'OTHER'], true)) {
            foreach ($campusMeta as $otherCid => $otherInfo) {
                if ($otherCid === $requestedCampusId || $otherInfo['institution'] !== $targetInstitution) {
                    continue;
                }
                $sameInstOtherCampuses[] = $otherInfo;
                if ($cLat !== null && $cLng !== null && $otherInfo['lat'] !== null && $otherInfo['lng'] !== null) {
                    $pairDistKm = \App\Libraries\SchoolMapGeoService::haversineKm($cLat, $cLng, $otherInfo['lat'], $otherInfo['lng']);
                    if ($pairDistKm <= ($radiusKm * 2)) {
                        $nearbySameInstCampuses[] = [
                            'id' => $otherInfo['id'],
                            'name' => $otherInfo['name'],
                            'city' => $otherInfo['city'],
                            'lat' => $otherInfo['lat'],
                            'lng' => $otherInfo['lng'],
                            'distance_km' => $pairDistKm,
                        ];
                    }
                }
            }
            usort($nearbySameInstCampuses, static fn (array $a, array $b): int => $a['distance_km'] <=> $b['distance_km']);
        }

        $nearestOtherCampusFn = static function (?float $sLat, ?float $sLng, ?float $ownDist) use ($sameInstOtherCampuses): array {
            if ($sLat === null || $sLng === null || $sameInstOtherCampuses === []) {
                return [null, null, null, null, false];
            }
            $bestName = null;
            $bestDist = null;
            $bestLat = null;
            $bestLng = null;
            foreach ($sameInstOtherCampuses as $otherInfo) {
                if ($otherInfo['lat'] === null || $otherInfo['lng'] === null) {
                    continue;
                }
                $d = \App\Libraries\SchoolMapGeoService::haversineKm($sLat, $sLng, $otherInfo['lat'], $otherInfo['lng']);
                if ($bestDist === null || $d < $bestDist) {
                    $bestDist = $d;
                    $bestName = $otherInfo['name'];
                    $bestLat = $otherInfo['lat'];
                    $bestLng = $otherInfo['lng'];
                }
            }
            $closerToOther = ($bestDist !== null && $ownDist !== null && ($ownDist - $bestDist) >= 0.5);
            return [$bestName, $bestDist, $bestLat, $bestLng, $closerToOther];
        };

        // Load all Sixty School rows once for same-institution anti-conflict + renewal + conflicts tab
        $allReports = (new OneCampusSchoolReportModel())->orderBy('created_at', 'DESC')->findAll();
        $partneredNpsnsActive = [];
        $activeCampusPartnerCount = 0;
        $activeCampusSchoolNames = [];
        $prevCampusRows = [];
        $scopedPeriodReports = [];
        $reportNpsns = [];

        foreach ($allReports as $rep) {
            $rowPeriod = trim((string) ($rep['pmb_period'] ?? '')) ?: $defaultPmbPeriod;
            $repCampusId = (int) ($rep['campus_id'] ?? 0);
            $repNpsn = trim((string) ($rep['npsn'] ?? ''));
            $repNameKey = strtolower(trim((string) ($rep['school_name'] ?? '')));

            $inSelectedPeriod = ($selectedPmbPeriod === 'all' || $rowPeriod === $selectedPmbPeriod);
            if ($inSelectedPeriod) {
                $rep['_resolved_period'] = $rowPeriod;
                $scopedPeriodReports[] = $rep;
                if ($repNpsn !== '') {
                    $reportNpsns[$repNpsn] = true;
                }

                $repInst = $campusInstById[$repCampusId] ?? 'OTHER';
                $sameInstOrSelf = ($repCampusId === $requestedCampusId)
                    || (! in_array($targetInstitution, ['EXCLUDED', 'OTHER'], true) && $repInst === $targetInstitution);
                if ($repNpsn !== '' && $sameInstOrSelf) {
                    $partneredNpsnsActive[$repNpsn] = true;
                }
                if ($repCampusId === $requestedCampusId) {
                    $activeCampusPartnerCount++;
                    if ($repNameKey !== '') {
                        $activeCampusSchoolNames[$repNameKey] = true;
                    }
                }
            } elseif ($repCampusId === $requestedCampusId) {
                $prevCampusRows[] = $rep;
                if ($repNpsn !== '') {
                    $reportNpsns[$repNpsn] = true;
                }
            }
        }

        // Batch-load matching national_schools for partner reports & renewals
        $nationalByNpsn = [];
        if ($reportNpsns !== []) {
            $natRows = (new \App\Models\NationalSchoolModel())
                ->whereIn('npsn', array_keys($reportNpsns))
                ->findAll();
            foreach ($natRows as $nat) {
                $nationalByNpsn[trim((string) ($nat['npsn'] ?? ''))] = $nat;
            }
        }

        // Tier: Renewal schools (partnered by this campus in prior periods, not yet in selected active period)
        $renewalList = [];
        $seenRenewalKey = [];
        usort($prevCampusRows, static fn (array $a, array $b): int => ((int) ($b['pmb_count'] ?? 0)) <=> ((int) ($a['pmb_count'] ?? 0)));
        foreach ($prevCampusRows as $pr) {
            $pNpsn = trim((string) ($pr['npsn'] ?? ''));
            $pNameKey = strtolower(trim((string) ($pr['school_name'] ?? '')));
            if (($pNpsn !== '' && isset($partneredNpsnsActive[$pNpsn])) || ($pNameKey !== '' && isset($activeCampusSchoolNames[$pNameKey]))) {
                continue;
            }
            $dedupeKey = $pNpsn !== '' ? ('npsn:' . $pNpsn) : ('name:' . $pNameKey);
            if (isset($seenRenewalKey[$dedupeKey])) {
                continue;
            }
            $seenRenewalKey[$dedupeKey] = true;

            $rowType = strtoupper(trim((string) ($pr['school_type'] ?? '')));
            if ($typeFilter !== '' && in_array($typeFilter, ['SMA', 'SMK', 'MA'], true) && $rowType !== $typeFilter) {
                continue;
            }
            if ($searchQ !== '') {
                $hay = strtolower(($pr['school_name'] ?? '') . ' ' . $pNpsn . ' ' . ($pr['city'] ?? ''));
                if (! str_contains($hay, strtolower($searchQ))) {
                    continue;
                }
            }

            $natRow = $pNpsn !== '' ? ($nationalByNpsn[$pNpsn] ?? null) : null;
            $sLat = null;
            $sLng = null;
            $geoPrec = 'none';
            if (is_numeric($pr['latitude'] ?? null) && is_numeric($pr['longitude'] ?? null)) {
                $sLat = (float) $pr['latitude'];
                $sLng = (float) $pr['longitude'];
                $geoPrec = 'exact';
            } elseif ($natRow && is_numeric($natRow['latitude'] ?? null) && is_numeric($natRow['longitude'] ?? null)) {
                $sLat = (float) $natRow['latitude'];
                $sLng = (float) $natRow['longitude'];
                $geoPrec = trim((string) ($natRow['geo_precision'] ?? '')) === 'exact' ? 'exact' : 'district';
            }
            $distKm = ($sLat !== null && $sLng !== null && $cLat !== null && $cLng !== null)
                ? \App\Libraries\SchoolMapGeoService::haversineKm($cLat, $cLng, $sLat, $sLng)
                : null;
            [$nName, $nDist, $nLat, $nLng, $closerToOther] = $nearestOtherCampusFn($sLat, $sLng, $distKm);

            $renewalList[] = [
                'npsn' => $pNpsn,
                'name' => (string) ($pr['school_name'] ?? '-'),
                'school_type' => (string) ($pr['school_type'] ?? 'SMA'),
                'school_status' => (string) ($pr['school_status'] ?? 'Negeri'),
                'city' => (string) (($pr['city'] ?? '') ?: ($natRow['city'] ?? '-')),
                'district' => (string) ($pr['pmb_period'] ?? 'Periode Lalu'),
                'address' => trim((string) ($pr['contact_name'] ?? '')) !== ''
                    ? ('PIC: ' . $pr['contact_name'] . ' (' . ($pr['contact_phone'] ?? '-') . ') • PMB lalu: ' . ((int) ($pr['pmb_count'] ?? 0)) . ' Mhs')
                    : ('PMB periode lalu: ' . ((int) ($pr['pmb_count'] ?? 0)) . ' Mhs'),
                'prev_pmb_count' => (int) ($pr['pmb_count'] ?? 0),
                'hist_pmb_2026_campus' => $pNpsn !== '' ? (int) ($histByNpsnCampus[$pNpsn][$requestedCampusId] ?? 0) : 0,
                'hist_pmb_2026_inst' => $pNpsn !== '' ? (int) ($histByNpsnInst[$pNpsn] ?? 0) : 0,
                'lat' => $sLat,
                'lng' => $sLng,
                'geo_precision' => $geoPrec,
                'distance_km' => $distKm,
                'within_radius' => $distKm !== null ? ($distKm <= $radiusKm) : false,
                'nearest_other_campus_name' => $nName,
                'nearest_other_distance_km' => $nDist,
                'nearest_other_campus_lat' => $nLat,
                'nearest_other_campus_lng' => $nLng,
                'closer_to_other_same_inst' => $closerToOther,
                'badge' => 'Renewal (' . ((int) ($pr['pmb_count'] ?? 0)) . ' Mhs)',
            ];
        }
        if ($sortBy === 'hist_pmb' && $renewalList !== []) {
            usort($renewalList, static function (array $a, array $b): int {
                if ($b['hist_pmb_2026_campus'] !== $a['hist_pmb_2026_campus']) {
                    return $b['hist_pmb_2026_campus'] <=> $a['hist_pmb_2026_campus'];
                }
                if ($b['hist_pmb_2026_inst'] !== $a['hist_pmb_2026_inst']) {
                    return $b['hist_pmb_2026_inst'] <=> $a['hist_pmb_2026_inst'];
                }
                if ($b['prev_pmb_count'] !== $a['prev_pmb_count']) {
                    return $b['prev_pmb_count'] <=> $a['prev_pmb_count'];
                }
                return ($a['distance_km'] ?? 999999.0) <=> ($b['distance_km'] ?? 999999.0);
            });
        }

        // Match raw city names & districts in national_schools for fallback / Ring 2 scoping
        $matchingNatCities = [];
        if ($coverageCityKeys !== []) {
            $allNatCities = \Illuminate\Support\Facades\DB::table('national_schools')
                ->select('city')
                ->distinct()
                ->pluck('city')
                ->all();
            foreach ($allNatCities as $rawC) {
                $rawStr = trim((string) $rawC);
                if ($rawStr !== '' && isset($coverageCityKeys[\App\Libraries\SchoolMapGeoService::normalizeCityKey($rawStr)])) {
                    $matchingNatCities[] = $rawStr;
                }
            }
        }

        $ring1DistrictRaw = [];
        if ($matchingNatCities !== [] && $ring1DistrictKeys !== []) {
            $allNatDistricts = \Illuminate\Support\Facades\DB::table('national_schools')
                ->whereIn('city', $matchingNatCities)
                ->select('district')
                ->distinct()
                ->pluck('district')
                ->all();
            foreach ($allNatDistricts as $rawD) {
                $rawDStr = trim((string) $rawD);
                if ($rawDStr !== '' && isset($ring1DistrictKeys[\App\Libraries\SchoolMapGeoService::normalizeDistrictKey($rawDStr)])) {
                    $ring1DistrictRaw[] = $rawDStr;
                }
            }
        }

        $partneredList = array_keys($partneredNpsnsActive);
        $hasCampusCoords = ($cLat !== null && $cLng !== null);
        $haversineSql = '(6371 * ACOS(LEAST(1, GREATEST(-1, COS(RADIANS(?)) * COS(RADIANS(latitude)) * COS(RADIANS(longitude) - RADIANS(?)) + SIN(RADIANS(?)) * SIN(RADIANS(latitude))))))';

        $buildNationalQuery = function (bool $isRing1) use ($hasCampusCoords, $cLat, $cLng, $radiusKm, $haversineSql, $matchingNatCities, $ring1DistrictRaw, $partneredList, $typeFilter, $searchQ) {
            $q = \Illuminate\Support\Facades\DB::table('national_schools');

            if ($hasCampusCoords) {
                $latDelta = ($radiusKm / 111.0) + 0.02;
                $lngDelta = ($radiusKm / (111.0 * max(0.2, cos(deg2rad($cLat))))) + 0.02;
                $minLat = $cLat - $latDelta;
                $maxLat = $cLat + $latDelta;
                $minLng = $cLng - $lngDelta;
                $maxLng = $cLng + $lngDelta;

                if ($isRing1) {
                    $q->where(static function ($outer) use ($cLat, $cLng, $minLat, $maxLat, $minLng, $maxLng, $radiusKm, $haversineSql, $matchingNatCities, $ring1DistrictRaw) {
                        $outer->where(static function ($geoQ) use ($cLat, $cLng, $minLat, $maxLat, $minLng, $maxLng, $radiusKm, $haversineSql) {
                            $geoQ->whereNotNull('latitude')
                                ->whereNotNull('longitude')
                                ->whereBetween('latitude', [$minLat, $maxLat])
                                ->whereBetween('longitude', [$minLng, $maxLng])
                                ->whereRaw("{$haversineSql} <= ?", [$cLat, $cLng, $cLat, $radiusKm]);
                        });
                        if ($matchingNatCities !== [] && $ring1DistrictRaw !== []) {
                            $outer->orWhere(static function ($fb) use ($matchingNatCities, $ring1DistrictRaw) {
                                $fb->whereNull('latitude')
                                    ->whereIn('city', $matchingNatCities)
                                    ->whereIn('district', $ring1DistrictRaw);
                            });
                        }
                    });
                } else {
                    if ($matchingNatCities !== []) {
                        $q->whereIn('city', $matchingNatCities);
                    } else {
                        $maxRing2 = $radiusKm * 3;
                        $latDelta2 = ($maxRing2 / 111.0) + 0.05;
                        $lngDelta2 = ($maxRing2 / (111.0 * max(0.2, cos(deg2rad($cLat))))) + 0.05;
                        $q->whereNotNull('latitude')
                            ->whereNotNull('longitude')
                            ->whereBetween('latitude', [$cLat - $latDelta2, $cLat + $latDelta2])
                            ->whereBetween('longitude', [$cLng - $lngDelta2, $cLng + $lngDelta2])
                            ->whereRaw("{$haversineSql} <= ?", [$cLat, $cLng, $cLat, $maxRing2]);
                    }
                    $q->where(static function ($outer) use ($cLat, $cLng, $radiusKm, $haversineSql, $ring1DistrictRaw) {
                        $outer->where(static function ($geoQ) use ($cLat, $cLng, $radiusKm, $haversineSql) {
                            $geoQ->whereNotNull('latitude')
                                ->whereNotNull('longitude')
                                ->whereRaw("{$haversineSql} > ?", [$cLat, $cLng, $cLat, $radiusKm]);
                        })->orWhere(static function ($fb) use ($ring1DistrictRaw) {
                            $fb->whereNull('latitude');
                            if ($ring1DistrictRaw !== []) {
                                $fb->whereNotIn('district', $ring1DistrictRaw);
                            }
                        });
                    });
                }
            } else {
                if ($matchingNatCities === []) {
                    return null;
                }
                if ($isRing1 && $ring1DistrictRaw === []) {
                    return null;
                }
                $q->whereIn('city', $matchingNatCities);
                if ($isRing1) {
                    $q->whereIn('district', $ring1DistrictRaw);
                } elseif ($ring1DistrictRaw !== []) {
                    $q->whereNotIn('district', $ring1DistrictRaw);
                }
            }

            if ($partneredList !== []) {
                $q->whereNotIn('npsn', $partneredList);
            }
            if ($typeFilter !== '' && in_array($typeFilter, ['SMA', 'SMK', 'MA'], true)) {
                $q->where('school_type', 'like', '%' . $typeFilter . '%');
            }
            if ($searchQ !== '') {
                $q->where(static function ($sub) use ($searchQ) {
                    $sub->where('name', 'like', '%' . $searchQ . '%')
                        ->orWhere('npsn', 'like', '%' . $searchQ . '%')
                        ->orWhere('district', 'like', '%' . $searchQ . '%');
                });
            }

            return $q;
        };

        $qRing1 = $buildNationalQuery(true);
        $qRing2 = $buildNationalQuery(false);
        $ring1Count = $qRing1 ? (clone $qRing1)->count() : 0;
        $ring2Count = $qRing2 ? (clone $qRing2)->count() : 0;
        $renewalCount = count($renewalList);

        // Unified Tab 4: Same-institution conflicts (duplicates + radius cross-zone) involving this campus
        $conflictList = [];
        if (! in_array($targetInstitution, ['EXCLUDED', 'OTHER'], true)) {
            $dupGroups = [];
            $sameInstReports = [];
            foreach ($scopedPeriodReports as $rep) {
                $cid = (int) ($rep['campus_id'] ?? 0);
                if (($campusInstById[$cid] ?? 'OTHER') !== $targetInstitution || ! isset($campusMeta[$cid])) {
                    continue;
                }
                $sameInstReports[] = $rep;
                $npsn = trim((string) ($rep['npsn'] ?? ''));
                $natRow = $npsn !== '' ? ($nationalByNpsn[$npsn] ?? null) : null;
                $rawCity = trim((string) (($rep['city'] ?? '') ?: ($natRow['city'] ?? '')));
                $cityKey = \App\Libraries\SchoolMapGeoService::normalizeCityKey($rawCity);
                $schoolKey = $npsn !== ''
                    ? ('npsn:' . $npsn)
                    : ('name:' . strtolower(trim((string) ($rep['school_name'] ?? ''))) . '|' . $cityKey);
                $gKey = $rep['_resolved_period'] . '|' . $schoolKey;
                $dupGroups[$gKey]['rows'][] = $rep;
                $dupGroups[$gKey]['meta'] ??= [
                    'npsn' => $npsn,
                    'school_name' => (string) ($rep['school_name'] ?? '-'),
                    'school_type' => (string) ($rep['school_type'] ?? 'SMA'),
                    'school_status' => (string) ($rep['school_status'] ?? 'Negeri'),
                    'pmb_period' => $rep['_resolved_period'],
                    'nat_row' => $natRow,
                ];
            }

            $duplicateReportIds = [];
            foreach ($dupGroups as $grp) {
                $claimsByCampus = [];
                $exactGeoRow = null;
                foreach ($grp['rows'] as $r) {
                    $cid = (int) ($r['campus_id'] ?? 0);
                    if (! isset($campusMeta[$cid])) {
                        continue;
                    }
                    if ($exactGeoRow === null && is_numeric($r['latitude'] ?? null) && is_numeric($r['longitude'] ?? null)) {
                        $exactGeoRow = $r;
                    }
                    if (! isset($claimsByCampus[$cid])) {
                        $claimsByCampus[$cid] = $r;
                    } else {
                        $curBjs = ($claimsByCampus[$cid]['bjs_status'] ?? '') === 'Aktif' ? 1 : 0;
                        $newBjs = ($r['bjs_status'] ?? '') === 'Aktif' ? 1 : 0;
                        if ($newBjs > $curBjs || (int) ($r['pmb_count'] ?? 0) > (int) ($claimsByCampus[$cid]['pmb_count'] ?? 0)) {
                            $claimsByCampus[$cid] = $r;
                        }
                    }
                }
                if (count($claimsByCampus) < 2 || ! isset($claimsByCampus[$requestedCampusId])) {
                    continue;
                }
                foreach ($grp['rows'] as $r) {
                    $duplicateReportIds[(int) ($r['id'] ?? 0)] = true;
                }

                $gMeta = $grp['meta'];
                if ($typeFilter !== '' && in_array($typeFilter, ['SMA', 'SMK', 'MA'], true) && strtoupper(trim($gMeta['school_type'])) !== $typeFilter) {
                    continue;
                }

                $geoRow = $exactGeoRow ?? reset($claimsByCampus);
                $gCid = (int) ($geoRow['campus_id'] ?? 0);
                $gCInfo = $campusMeta[$gCid] ?? null;
                $gCoord = ($gCInfo && $gCInfo['lat'] !== null && $gCInfo['lng'] !== null)
                    ? ['lat' => $gCInfo['lat'], 'lng' => $gCInfo['lng'], 'city' => $gCInfo['city']]
                    : null;
                $geo = \App\Libraries\SchoolMapGeoService::resolveSchoolPoint($geoRow, $gMeta['nat_row'], $gCoord);
                $cityKey = \App\Libraries\SchoolMapGeoService::normalizeCityKey($geo['resolved_city']);
                $distKey = \App\Libraries\SchoolMapGeoService::normalizeDistrictKey($geo['district']);

                if ($searchQ !== '') {
                    $cHay = implode(' ', array_map(static fn (int $id): string => $campusMeta[$id]['name'] ?? '', array_keys($claimsByCampus)));
                    $hay = strtolower($gMeta['school_name'] . ' ' . $gMeta['npsn'] . ' ' . $geo['resolved_city'] . ' ' . $geo['district'] . ' ' . $cHay);
                    if (! str_contains($hay, strtolower($searchQ))) {
                        continue;
                    }
                }

                $claims = [];
                foreach ($claimsByCampus as $cid => $row) {
                    $cInfo = $campusMeta[$cid];
                    $distKm = ($cInfo['lat'] !== null && $cInfo['lng'] !== null)
                        ? \App\Libraries\SchoolMapGeoService::haversineKm($geo['lat'], $geo['lng'], $cInfo['lat'], $cInfo['lng'])
                        : null;
                    $inRing1 = $distKey !== '' && $cityKey !== '' && isset($cInfo['city_keys'][$cityKey]) && isset($cInfo['district_keys'][$distKey]);
                    $claims[] = [
                        'report_id' => (int) ($row['id'] ?? 0),
                        'campus_id' => $cid,
                        'campus_name' => $cInfo['name'],
                        'campus_lat' => $cInfo['lat'],
                        'campus_lng' => $cInfo['lng'],
                        'distance_km' => $distKm,
                        'within_radius' => $distKm !== null && $distKm <= $radiusKm,
                        'in_ring1' => $inRing1,
                        'bjs_status' => (string) ($row['bjs_status'] ?? 'Belum Aktif'),
                        'pmb_count' => (int) ($row['pmb_count'] ?? 0),
                        'hist_pmb_2026' => ($gMeta['npsn'] !== '') ? (int) ($histByNpsnCampus[$gMeta['npsn']][$cid] ?? 0) : 0,
                        'edit_url' => site_url('one-campus/schools/' . $row['id'] . '/edit'),
                        'geocode_url' => site_url('one-campus/schools/' . $row['id'] . '/coordinates'),
                    ];
                }

                usort($claims, static function (array $a, array $b): int {
                    if ($a['in_ring1'] !== $b['in_ring1']) {
                        return $b['in_ring1'] <=> $a['in_ring1'];
                    }
                    if ($a['within_radius'] !== $b['within_radius']) {
                        return $b['within_radius'] <=> $a['within_radius'];
                    }
                    $dA = $a['distance_km'] ?? 999999.0;
                    $dB = $b['distance_km'] ?? 999999.0;
                    if (abs($dA - $dB) >= 0.25) {
                        return $dA <=> $dB;
                    }
                    $bjsA = $a['bjs_status'] === 'Aktif' ? 1 : 0;
                    $bjsB = $b['bjs_status'] === 'Aktif' ? 1 : 0;
                    if ($bjsA !== $bjsB) {
                        return $bjsB <=> $bjsA;
                    }
                    return $b['pmb_count'] <=> $a['pmb_count'];
                });

                $best = $claims[0];
                $reasonParts = [];
                if ($best['in_ring1']) {
                    $reasonParts[] = 'Zona Ring 1';
                }
                if ($best['distance_km'] !== null) {
                    $reasonParts[] = $best['distance_km'] . ' km' . ($best['within_radius'] ? ' (dlm radius)' : '');
                }
                if ($best['bjs_status'] === 'Aktif') {
                    $reasonParts[] = 'MoU Aktif';
                }
                if ($best['pmb_count'] > 0) {
                    $reasonParts[] = $best['pmb_count'] . ' Mhs';
                }

                $conflictList[] = [
                    'conflict_type' => 'duplicate',
                    'conflict_label' => 'Klaim Ganda NPSN',
                    'npsn' => $gMeta['npsn'],
                    'name' => $gMeta['school_name'],
                    'school_type' => $gMeta['school_type'],
                    'school_status' => $gMeta['school_status'],
                    'city' => $geo['resolved_city'] !== '' ? $geo['resolved_city'] : '-',
                    'district' => $geo['district'] !== '' ? $geo['district'] : '-',
                    'lat' => $geo['lat'],
                    'lng' => $geo['lng'],
                    'geo_precision' => $geo['precision'],
                    'geocode_url' => $claims[0]['geocode_url'],
                    'recommended_campus_id' => $best['campus_id'],
                    'recommended_campus_name' => $best['campus_name'],
                    'recommendation_reason' => implode(' • ', $reasonParts) ?: 'Klaim terawal/terlengkap',
                    'hist_pmb_2026_inst' => ($gMeta['npsn'] !== '') ? (int) ($histByNpsnInst[$gMeta['npsn']] ?? 0) : 0,
                    'claims' => $claims,
                    '_sort' => 0,
                ];
            }

            // Cross-zone / out-of-radius conflicts involving this campus (either outgoing out-of-radius OR incoming into our radius)
            $thisMeta = $campusMeta[$requestedCampusId] ?? null;
            foreach ($sameInstReports as $rep) {
                $repId = (int) ($rep['id'] ?? 0);
                if (isset($duplicateReportIds[$repId])) {
                    continue;
                }
                $repCid = (int) ($rep['campus_id'] ?? 0);
                $claimMeta = $campusMeta[$repCid] ?? null;
                if (! $claimMeta || ! $thisMeta) {
                    continue;
                }
                $rowType = strtoupper(trim((string) ($rep['school_type'] ?? '')));
                if ($typeFilter !== '' && in_array($typeFilter, ['SMA', 'SMK', 'MA'], true) && $rowType !== $typeFilter) {
                    continue;
                }

                $npsn = trim((string) ($rep['npsn'] ?? ''));
                $natRow = $npsn !== '' ? ($nationalByNpsn[$npsn] ?? null) : null;
                $claimCoord = ($claimMeta['lat'] !== null && $claimMeta['lng'] !== null)
                    ? ['lat' => $claimMeta['lat'], 'lng' => $claimMeta['lng'], 'city' => $claimMeta['city']]
                    : null;
                $geo = \App\Libraries\SchoolMapGeoService::resolveSchoolPoint($rep, $natRow, $claimCoord);
                $cityKey = \App\Libraries\SchoolMapGeoService::normalizeCityKey($geo['resolved_city']);
                $distKey = \App\Libraries\SchoolMapGeoService::normalizeDistrictKey($geo['district']);
                $claimDist = ($claimMeta['lat'] !== null && $claimMeta['lng'] !== null)
                    ? \App\Libraries\SchoolMapGeoService::haversineKm($geo['lat'], $geo['lng'], $claimMeta['lat'], $claimMeta['lng'])
                    : null;
                $hasTrustedGeo = in_array($geo['precision'], ['exact', 'district'], true);

                $matchTarget = null;
                $matchTargetDist = null;
                $label = '';
                $reason = '';

                if ($repCid === $requestedCampusId) {
                    if ($hasTrustedGeo && $claimDist !== null) {
                        $bestO = null;
                        $bestODist = null;
                        foreach ($sameInstOtherCampuses as $otherInfo) {
                            if ($otherInfo['lat'] === null || $otherInfo['lng'] === null) {
                                continue;
                            }
                            $d = \App\Libraries\SchoolMapGeoService::haversineKm($geo['lat'], $geo['lng'], $otherInfo['lat'], $otherInfo['lng']);
                            if ($bestODist === null || $d < $bestODist) {
                                $bestODist = $d;
                                $bestO = $otherInfo;
                            }
                        }
                        if ($bestO !== null && $claimDist > $radiusKm && $bestODist <= $radiusKm && ($claimDist - $bestODist) >= 1.5) {
                            $matchTarget = $bestO;
                            $matchTargetDist = $bestODist;
                            $label = 'Di Luar Radius Kampus';
                            $reason = 'Jarak ke kampus ini ' . $claimDist . ' km (>' . $radiusKm . ' km), lebih dekat ke ' . $bestO['name'] . ' (' . $bestODist . ' km)';
                        }
                    } else {
                        $inOwnRing1 = $distKey !== '' && $cityKey !== '' && isset($claimMeta['city_keys'][$cityKey]) && isset($claimMeta['district_keys'][$distKey]);
                        if (! $inOwnRing1 && $distKey !== '' && $cityKey !== '') {
                            foreach ($sameInstOtherCampuses as $otherInfo) {
                                if (isset($otherInfo['city_keys'][$cityKey]) && isset($otherInfo['district_keys'][$distKey])) {
                                    $matchTarget = $otherInfo;
                                    $matchTargetDist = ($otherInfo['lat'] !== null && $otherInfo['lng'] !== null)
                                        ? \App\Libraries\SchoolMapGeoService::haversineKm($geo['lat'], $geo['lng'], $otherInfo['lat'], $otherInfo['lng'])
                                        : null;
                                    $label = 'Lintas Zona Ring 1';
                                    $reason = 'Masuk Ring 1 Kec. ' . $distKey . ' milik ' . $otherInfo['name'];
                                    break;
                                }
                            }
                        }
                    }
                } else {
                    if ($hasTrustedGeo && $cLat !== null && $cLng !== null && $claimDist !== null) {
                        $thisDist = \App\Libraries\SchoolMapGeoService::haversineKm($geo['lat'], $geo['lng'], $cLat, $cLng);
                        if ($thisDist <= $radiusKm && $claimDist > $radiusKm && ($claimDist - $thisDist) >= 1.5) {
                            $matchTarget = $thisMeta;
                            $matchTargetDist = $thisDist;
                            $label = 'Masuk Radius Kampus Ini';
                            $reason = 'Jarak ke kampus ini ' . $thisDist . ' km (dlm radius ' . $radiusKm . ' km), saat ini diklaim ' . $claimMeta['name'] . ' (' . $claimDist . ' km)';
                        }
                    } elseif ($distKey !== '' && $cityKey !== '' && isset($thisMeta['city_keys'][$cityKey]) && isset($thisMeta['district_keys'][$distKey]) && ! (isset($claimMeta['city_keys'][$cityKey]) && isset($claimMeta['district_keys'][$distKey]))) {
                        $matchTarget = $thisMeta;
                        $matchTargetDist = ($cLat !== null && $cLng !== null)
                            ? \App\Libraries\SchoolMapGeoService::haversineKm($geo['lat'], $geo['lng'], $cLat, $cLng)
                            : null;
                        $label = 'Masuk Ring 1 Kampus Ini';
                        $reason = 'Berada di Ring 1 Kec. ' . $distKey . ' kampus ini, saat ini diklaim ' . $claimMeta['name'];
                    }
                }

                if ($matchTarget === null) {
                    continue;
                }

                if ($searchQ !== '') {
                    $hay = strtolower(($rep['school_name'] ?? '') . ' ' . $npsn . ' ' . $geo['resolved_city'] . ' ' . $geo['district'] . ' ' . $claimMeta['name'] . ' ' . $matchTarget['name']);
                    if (! str_contains($hay, strtolower($searchQ))) {
                        continue;
                    }
                }

                $conflictList[] = [
                    'conflict_type' => 'cross_zone',
                    'conflict_label' => $label,
                    'report_id' => $repId,
                    'npsn' => $npsn,
                    'name' => (string) ($rep['school_name'] ?? '-'),
                    'school_type' => (string) ($rep['school_type'] ?? 'SMA'),
                    'school_status' => (string) ($rep['school_status'] ?? 'Negeri'),
                    'city' => $geo['resolved_city'] !== '' ? $geo['resolved_city'] : '-',
                    'district' => $geo['district'] !== '' ? $geo['district'] : '-',
                    'lat' => $geo['lat'],
                    'lng' => $geo['lng'],
                    'geo_precision' => $geo['precision'],
                    'edit_url' => site_url('one-campus/schools/' . $repId . '/edit'),
                    'geocode_url' => site_url('one-campus/schools/' . $repId . '/coordinates'),
                    'claiming_campus' => [
                        'id' => $claimMeta['id'],
                        'name' => $claimMeta['name'],
                        'lat' => $claimMeta['lat'],
                        'lng' => $claimMeta['lng'],
                        'distance_km' => $claimDist,
                        'bjs_status' => (string) ($rep['bjs_status'] ?? 'Belum Aktif'),
                        'pmb_count' => (int) ($rep['pmb_count'] ?? 0),
                        'hist_pmb_2026' => ($npsn !== '') ? (int) ($histByNpsnCampus[$npsn][$claimMeta['id']] ?? 0) : 0,
                    ],
                    'closer_campus' => [
                        'id' => $matchTarget['id'],
                        'name' => $matchTarget['name'],
                        'lat' => $matchTarget['lat'],
                        'lng' => $matchTarget['lng'],
                        'distance_km' => $matchTargetDist,
                        'hist_pmb_2026' => ($npsn !== '') ? (int) ($histByNpsnCampus[$npsn][$matchTarget['id']] ?? 0) : 0,
                    ],
                    'hist_pmb_2026_inst' => ($npsn !== '') ? (int) ($histByNpsnInst[$npsn] ?? 0) : 0,
                    'recommendation_reason' => $reason,
                    '_sort' => $repCid === $requestedCampusId ? 1 : 2,
                ];
            }

            usort($conflictList, static fn (array $a, array $b): int => $a['_sort'] <=> $b['_sort']);
        }
        $conflictsCount = count($conflictList);

        $page = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage = (int) ($this->request->getGet('per_page') ?? 15);
        if (! in_array($perPage, [10, 15, 25, 50], true)) {
            $perPage = 15;
        }

        $totalItemsForTier = match ($tier) {
            'renewal' => $renewalCount,
            'ring1' => $ring1Count,
            'conflicts' => $conflictsCount,
            default => $ring2Count,
        };
        $totalPages = max(1, (int) ceil($totalItemsForTier / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $items = [];
        if ($tier === 'renewal') {
            $items = array_slice($renewalList, $offset, $perPage);
        } elseif ($tier === 'conflicts') {
            $items = array_slice($conflictList, $offset, $perPage);
        } else {
            $activeQuery = $tier === 'ring1' ? $qRing1 : $qRing2;
            if ($activeQuery !== null) {
                $rows = [];
                if ($sortBy === 'hist_pmb') {
                    $lightQuery = clone $activeQuery;
                    if ($hasCampusCoords) {
                        $lightRows = $lightQuery
                            ->selectRaw("id, npsn, name, IF(latitude IS NOT NULL AND longitude IS NOT NULL, {$haversineSql}, NULL) AS distance_km", [$cLat, $cLng, $cLat])
                            ->get();
                    } else {
                        $lightRows = $lightQuery->select('id', 'npsn', 'name')->get();
                    }

                    $ranked = [];
                    foreach ($lightRows as $lr) {
                        $lNpsn = trim((string) ($lr->npsn ?? ''));
                        $ranked[] = [
                            'id' => (int) $lr->id,
                            'name' => (string) ($lr->name ?? ''),
                            'hist_campus' => $lNpsn !== '' ? (int) ($histByNpsnCampus[$lNpsn][$requestedCampusId] ?? 0) : 0,
                            'hist_inst' => $lNpsn !== '' ? (int) ($histByNpsnInst[$lNpsn] ?? 0) : 0,
                            'distance_km' => is_numeric($lr->distance_km ?? null) ? round((float) $lr->distance_km, 2) : null,
                        ];
                    }

                    usort($ranked, static function (array $a, array $b): int {
                        if ($b['hist_campus'] !== $a['hist_campus']) {
                            return $b['hist_campus'] <=> $a['hist_campus'];
                        }
                        if ($b['hist_inst'] !== $a['hist_inst']) {
                            return $b['hist_inst'] <=> $a['hist_inst'];
                        }
                        $dA = $a['distance_km'] ?? 999999.0;
                        $dB = $b['distance_km'] ?? 999999.0;
                        if (abs($dA - $dB) >= 0.01) {
                            return $dA <=> $dB;
                        }
                        return strcasecmp($a['name'], $b['name']);
                    });

                    $sliced = array_slice($ranked, $offset, $perPage);
                    $slicedIds = array_column($sliced, 'id');
                    if ($slicedIds !== []) {
                        $fullRowsById = [];
                        foreach (\Illuminate\Support\Facades\DB::table('national_schools')->whereIn('id', $slicedIds)->get() as $fr) {
                            $fullRowsById[(int) $fr->id] = $fr;
                        }
                        foreach ($sliced as $sr) {
                            if (isset($fullRowsById[$sr['id']])) {
                                $fullRow = $fullRowsById[$sr['id']];
                                $fullRow->distance_km = $sr['distance_km'];
                                $rows[] = $fullRow;
                            }
                        }
                    }
                } elseif ($hasCampusCoords) {
                    $rows = $activeQuery
                        ->selectRaw("national_schools.*, IF(latitude IS NOT NULL AND longitude IS NOT NULL, {$haversineSql}, NULL) AS distance_km", [$cLat, $cLng, $cLat])
                        ->orderByRaw('CASE WHEN latitude IS NULL THEN 1 ELSE 0 END ASC, distance_km ASC, name ASC')
                        ->offset($offset)
                        ->limit($perPage)
                        ->get();
                } else {
                    $rows = $activeQuery->orderBy('name', 'ASC')->offset($offset)->limit($perPage)->get();
                }

                foreach ($rows as $row) {
                    $rNpsn = trim((string) ($row->npsn ?? ''));
                    $sLat = is_numeric($row->latitude ?? null) ? (float) $row->latitude : null;
                    $sLng = is_numeric($row->longitude ?? null) ? (float) $row->longitude : null;
                    $distKm = is_numeric($row->distance_km ?? null) ? round((float) $row->distance_km, 2) : null;
                    $geoPrec = $sLat !== null ? (trim((string) ($row->geo_precision ?? '')) === 'exact' ? 'exact' : 'district') : 'none';
                    [$nName, $nDist, $nLat, $nLng, $closerToOther] = $nearestOtherCampusFn($sLat, $sLng, $distKm);

                    $items[] = [
                        'npsn' => $rNpsn,
                        'name' => (string) ($row->name ?? '-'),
                        'school_type' => (string) ($row->school_type ?? '-'),
                        'school_status' => (string) ($row->school_status ?? '-'),
                        'city' => (string) ($row->city ?? ''),
                        'district' => (string) ($row->district ?? '-'),
                        'address' => (string) ($row->address ?? '-'),
                        'lat' => $sLat,
                        'lng' => $sLng,
                        'geo_precision' => $geoPrec,
                        'distance_km' => $distKm,
                        'within_radius' => $distKm !== null ? ($distKm <= $radiusKm) : ($tier === 'ring1'),
                        'nearest_other_campus_name' => $nName,
                        'nearest_other_distance_km' => $nDist,
                        'nearest_other_campus_lat' => $nLat,
                        'nearest_other_campus_lng' => $nLng,
                        'closer_to_other_same_inst' => $closerToOther,
                        'hist_pmb_2026_campus' => $rNpsn !== '' ? (int) ($histByNpsnCampus[$rNpsn][$requestedCampusId] ?? 0) : 0,
                        'hist_pmb_2026_inst' => $rNpsn !== '' ? (int) ($histByNpsnInst[$rNpsn] ?? 0) : 0,
                        'badge' => $tier === 'ring1' ? ('Radius ≤ ' . $radiusKm . ' km') : 'Ring 2 Sekitar',
                    ];
                }
            }
        }

        return $this->response->setJSON([
            'status' => 'success',
            'radius_km' => $radiusKm,
            'sort' => $sortBy,
            'campus' => [
                'id' => (int) ($campus['id'] ?? 0),
                'name' => (string) ($campus['name'] ?? ''),
                'institution' => $targetInstitution,
                'institution_label' => \App\Libraries\SchoolMapGeoService::institutionLabel($targetInstitution),
                'address' => $profile['address'],
                'city' => $profile['city'],
                'lat' => $profile['lat'],
                'lng' => $profile['lng'],
                'coverage_cities' => $profile['coverage_cities'],
                'coverage_districts' => $profile['coverage_districts'],
                'partner_count' => $activeCampusPartnerCount,
                'target_remaining' => max(0, 60 - $activeCampusPartnerCount),
                'nearby_same_inst' => $nearbySameInstCampuses,
                'can_edit_pin' => $this->canEditCampusPin((int) ($campus['id'] ?? 0)),
                'update_coords_url' => site_url('one-campus/campuses/' . ((int) ($campus['id'] ?? 0)) . '/coordinates'),
                'hist_pmb_2026_summary' => [
                    'period' => 'PMB 2026',
                    'campus_students' => (int) ($instHist['campus_summary'][$requestedCampusId]['students'] ?? 0),
                    'campus_schools' => (int) ($instHist['campus_summary'][$requestedCampusId]['schools'] ?? 0),
                    'inst_students' => (int) ($instHist['inst_total_students'] ?? 0),
                ],
            ],
            'counts' => [
                'renewal' => $renewalCount,
                'ring1' => $ring1Count,
                'ring2' => $ring2Count,
                'conflicts' => $conflictsCount,
            ],
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total_items' => $totalItemsForTier,
                'total_pages' => $totalPages,
                'from' => $totalItemsForTier === 0 ? 0 : ($offset + 1),
                'to' => min($offset + count($items), $totalItemsForTier),
            ],
            'tier' => $tier,
            'items' => $items,
        ]);
    }

    public function oneCampusSchoolConflicts()
    {
        OneCampusSchoolReportModel::ensureGeoColumnsOnce();
        CampusModel::ensureLocationColumnsOnce();
        CampusModel::seedDefaultCampusLocationsOnce();

        $defaultPmbPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_pmb_period', 'Agustus 2026 - September 2027');
        $selectedPmbPeriod = trim((string) ($this->request->getGet('pmb_period') ?? ''));
        if ($selectedPmbPeriod === '' || ($selectedPmbPeriod !== 'all' && ! isset($availablePmbPeriods[$selectedPmbPeriod]))) {
            $selectedPmbPeriod = $defaultPmbPeriod;
        }

        $campusScope = $this->currentOneCampusScope();
        $filterCampusId = (int) ($this->request->getGet('campus_id') ?? 0);
        if ($campusScope !== null && $campusScope > 0) {
            $filterCampusId = $campusScope;
        }

        $institutionFilter = strtoupper(trim((string) ($this->request->getGet('institution') ?? '')));
        if (! in_array($institutionFilter, ['', 'UBSI', 'UNM', 'CYBER'], true)) {
            $institutionFilter = '';
        }

        $radiusKm = (int) ($this->request->getGet('radius_km') ?? 10);
        if (! in_array($radiusKm, [5, 10, 15, 20], true)) {
            $radiusKm = 10;
        }

        $tab = strtolower(trim((string) ($this->request->getGet('tab') ?? 'duplicates')));
        if (! in_array($tab, ['duplicates', 'cross_zone', 'radius_pairs'], true)) {
            $tab = 'duplicates';
        }

        $searchQ = trim((string) ($this->request->getGet('q') ?? ''));
        $page = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage = (int) ($this->request->getGet('per_page') ?? 15);
        if (! in_array($perPage, [10, 15, 25, 50], true)) {
            $perPage = 15;
        }

        $allCampuses = (new CampusModel())->orderBy('name', 'ASC')->findAll();
        $campusMeta = [];
        foreach ($allCampuses as $cRow) {
            $cid = (int) ($cRow['id'] ?? 0);
            $cName = (string) ($cRow['name'] ?? '');
            $instCode = \App\Libraries\SchoolMapGeoService::resolveInstitution($cName);
            if ($cid <= 0 || in_array($instCode, ['EXCLUDED', 'OTHER'], true)) {
                continue;
            }
            $profile = \App\Libraries\SchoolMapGeoService::resolveCampusProfile($cRow);

            $cityKeys = [];
            foreach (array_filter(array_map('trim', explode(',', (string) $profile['coverage_cities']))) as $covCity) {
                $ck = \App\Libraries\SchoolMapGeoService::normalizeCityKey($covCity);
                if ($ck !== '') {
                    $cityKeys[$ck] = true;
                }
            }
            if ($cityKeys === [] && $profile['city'] !== '') {
                $ck = \App\Libraries\SchoolMapGeoService::normalizeCityKey($profile['city']);
                if ($ck !== '') {
                    $cityKeys[$ck] = true;
                }
            }

            $districtKeys = [];
            foreach (array_filter(array_map('trim', explode(',', (string) $profile['coverage_districts']))) as $covDist) {
                $dk = \App\Libraries\SchoolMapGeoService::normalizeDistrictKey($covDist);
                if ($dk !== '') {
                    $districtKeys[$dk] = true;
                }
            }

            $campusMeta[$cid] = [
                'id' => $cid,
                'name' => $cName,
                'institution' => $instCode,
                'institution_label' => \App\Libraries\SchoolMapGeoService::institutionLabel($instCode),
                'city' => $profile['city'],
                'address' => $profile['address'],
                'lat' => $profile['lat'],
                'lng' => $profile['lng'],
                'city_keys' => $cityKeys,
                'district_keys' => $districtKeys,
            ];
        }

        $allReports = (new OneCampusSchoolReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll();
        $scopedReports = [];
        $npsns = [];
        $campusReportCount = [];

        foreach ($allReports as $rep) {
            $rowPeriod = trim((string) ($rep['pmb_period'] ?? '')) ?: $defaultPmbPeriod;
            if ($selectedPmbPeriod !== 'all' && $rowPeriod !== $selectedPmbPeriod) {
                continue;
            }
            $rep['_resolved_period'] = $rowPeriod;
            $scopedReports[] = $rep;

            $cid = (int) ($rep['campus_id'] ?? 0);
            if ($cid > 0) {
                $campusReportCount[$cid] = ($campusReportCount[$cid] ?? 0) + 1;
            }
            $n = trim((string) ($rep['npsn'] ?? ''));
            if ($n !== '') {
                $npsns[$n] = true;
            }
        }

        $nationalByNpsn = [];
        if ($npsns !== []) {
            $natRows = (new \App\Models\NationalSchoolModel())
                ->whereIn('npsn', array_keys($npsns))
                ->findAll();
            foreach ($natRows as $nat) {
                $nationalByNpsn[trim((string) ($nat['npsn'] ?? ''))] = $nat;
            }
        }

        $makePairKey = static fn (int $a, int $b): string => $a < $b ? ($a . '-' . $b) : ($b . '-' . $a);
        $pairDuplicateCount = [];
        $pairCrossZoneCount = [];

        // 1. Duplicate same-institution school claims within same PMB period
        $dupGroups = [];
        foreach ($scopedReports as $rep) {
            $cid = (int) ($rep['campus_id'] ?? 0);
            $cInfo = $campusMeta[$cid] ?? null;
            if (! $cInfo) {
                continue;
            }
            $npsn = trim((string) ($rep['npsn'] ?? ''));
            $natRow = $npsn !== '' ? ($nationalByNpsn[$npsn] ?? null) : null;
            $rawCity = trim((string) (($rep['city'] ?? '') ?: ($natRow['city'] ?? '')));
            $cityKey = \App\Libraries\SchoolMapGeoService::normalizeCityKey($rawCity);
            $schoolKey = $npsn !== ''
                ? ('npsn:' . $npsn)
                : ('name:' . strtolower(trim((string) ($rep['school_name'] ?? ''))) . '|' . $cityKey);
            $gKey = $cInfo['institution'] . '|' . $rep['_resolved_period'] . '|' . $schoolKey;

            $dupGroups[$gKey]['meta'] ??= [
                'institution' => $cInfo['institution'],
                'institution_label' => $cInfo['institution_label'],
                'pmb_period' => $rep['_resolved_period'],
                'npsn' => $npsn,
                'school_name' => (string) ($rep['school_name'] ?? '-'),
                'school_type' => (string) ($rep['school_type'] ?? 'SMA'),
                'school_status' => (string) ($rep['school_status'] ?? 'Negeri'),
                'nat_row' => $natRow,
            ];
            $dupGroups[$gKey]['rows'][] = $rep;
        }

        $duplicates = [];
        foreach ($dupGroups as $grp) {
            $claimsByCampus = [];
            $exactGeoRow = null;
            foreach ($grp['rows'] as $row) {
                $cid = (int) ($row['campus_id'] ?? 0);
                if (! isset($campusMeta[$cid])) {
                    continue;
                }
                if ($exactGeoRow === null && is_numeric($row['latitude'] ?? null) && is_numeric($row['longitude'] ?? null)) {
                    $exactGeoRow = $row;
                }
                if (! isset($claimsByCampus[$cid])) {
                    $claimsByCampus[$cid] = $row;
                } else {
                    $curBjs = ($claimsByCampus[$cid]['bjs_status'] ?? '') === 'Aktif' ? 1 : 0;
                    $newBjs = ($row['bjs_status'] ?? '') === 'Aktif' ? 1 : 0;
                    if ($newBjs > $curBjs || (int) ($row['pmb_count'] ?? 0) > (int) ($claimsByCampus[$cid]['pmb_count'] ?? 0)) {
                        $claimsByCampus[$cid] = $row;
                    }
                }
            }

            if (count($claimsByCampus) < 2) {
                continue;
            }

            $campusIdsInGroup = array_keys($claimsByCampus);
            for ($i = 0; $i < count($campusIdsInGroup); $i++) {
                for ($j = $i + 1; $j < count($campusIdsInGroup); $j++) {
                    $pk = $makePairKey($campusIdsInGroup[$i], $campusIdsInGroup[$j]);
                    $pairDuplicateCount[$pk] = ($pairDuplicateCount[$pk] ?? 0) + 1;
                }
            }

            $gMeta = $grp['meta'];
            if ($institutionFilter !== '' && $gMeta['institution'] !== $institutionFilter) {
                continue;
            }
            if ($filterCampusId > 0 && ! isset($claimsByCampus[$filterCampusId])) {
                continue;
            }

            $geoSourceRow = $exactGeoRow ?? reset($claimsByCampus);
            $firstCid = (int) ($geoSourceRow['campus_id'] ?? 0);
            $firstC = $campusMeta[$firstCid] ?? null;
            $firstCoord = ($firstC && $firstC['lat'] !== null && $firstC['lng'] !== null)
                ? ['lat' => $firstC['lat'], 'lng' => $firstC['lng'], 'city' => $firstC['city']]
                : null;
            $geo = \App\Libraries\SchoolMapGeoService::resolveSchoolPoint($geoSourceRow, $gMeta['nat_row'], $firstCoord);
            $cityKey = \App\Libraries\SchoolMapGeoService::normalizeCityKey($geo['resolved_city']);
            $distKey = \App\Libraries\SchoolMapGeoService::normalizeDistrictKey($geo['district']);

            if ($searchQ !== '') {
                $campusNamesHay = implode(' ', array_map(static fn (int $id): string => $campusMeta[$id]['name'] ?? '', $campusIdsInGroup));
                $hay = strtolower($gMeta['school_name'] . ' ' . $gMeta['npsn'] . ' ' . $geo['resolved_city'] . ' ' . $geo['district'] . ' ' . $campusNamesHay);
                if (! str_contains($hay, strtolower($searchQ))) {
                    continue;
                }
            }

            $claims = [];
            foreach ($claimsByCampus as $cid => $row) {
                $cInfo = $campusMeta[$cid];
                $distKm = ($cInfo['lat'] !== null && $cInfo['lng'] !== null)
                    ? \App\Libraries\SchoolMapGeoService::haversineKm($geo['lat'], $geo['lng'], $cInfo['lat'], $cInfo['lng'])
                    : null;
                $withinRadius = $distKm !== null && $distKm <= $radiusKm;
                $inRing1 = $distKey !== '' && $cityKey !== '' && isset($cInfo['city_keys'][$cityKey]) && isset($cInfo['district_keys'][$distKey]);
                $inRing2 = $cityKey !== '' && isset($cInfo['city_keys'][$cityKey]);
                $hasMou = trim((string) ($row['mou_file'] ?? '')) !== '' || trim((string) ($row['mou_drive_link'] ?? '')) !== '';

                $claims[] = [
                    'report_id' => (int) ($row['id'] ?? 0),
                    'campus_id' => $cid,
                    'campus_name' => $cInfo['name'],
                    'campus_lat' => $cInfo['lat'],
                    'campus_lng' => $cInfo['lng'],
                    'distance_km' => $distKm,
                    'within_radius' => $withinRadius,
                    'in_ring1' => $inRing1,
                    'in_ring2' => $inRing2,
                    'bjs_status' => (string) ($row['bjs_status'] ?? 'Belum Aktif'),
                    'has_mou' => $hasMou,
                    'pmb_count' => (int) ($row['pmb_count'] ?? 0),
                    'created_at' => (string) ($row['created_at'] ?? ''),
                    'edit_url' => site_url('one-campus/schools/' . $row['id'] . '/edit'),
                    'geocode_url' => site_url('one-campus/schools/' . $row['id'] . '/coordinates'),
                ];
            }

            usort($claims, static function (array $a, array $b): int {
                if ($a['in_ring1'] !== $b['in_ring1']) {
                    return $b['in_ring1'] <=> $a['in_ring1'];
                }
                if ($a['within_radius'] !== $b['within_radius']) {
                    return $b['within_radius'] <=> $a['within_radius'];
                }
                $dA = $a['distance_km'] ?? 999999.0;
                $dB = $b['distance_km'] ?? 999999.0;
                if (abs($dA - $dB) >= 0.25) {
                    return $dA <=> $dB;
                }
                $bjsA = $a['bjs_status'] === 'Aktif' ? 1 : 0;
                $bjsB = $b['bjs_status'] === 'Aktif' ? 1 : 0;
                if ($bjsA !== $bjsB) {
                    return $bjsB <=> $bjsA;
                }
                return $b['pmb_count'] <=> $a['pmb_count'];
            });

            $best = $claims[0];
            $reasonParts = [];
            if ($best['in_ring1']) {
                $reasonParts[] = 'Zona Ring 1';
            } elseif ($best['in_ring2']) {
                $reasonParts[] = 'Wilayah kota';
            }
            if ($best['distance_km'] !== null) {
                $reasonParts[] = $best['distance_km'] . ' km' . ($best['within_radius'] ? ' (dlm radius)' : '');
            }
            if ($best['bjs_status'] === 'Aktif') {
                $reasonParts[] = 'MoU Aktif';
            }
            if ($best['pmb_count'] > 0) {
                $reasonParts[] = $best['pmb_count'] . ' Mhs';
            }

            $duplicates[] = [
                'institution' => $gMeta['institution'],
                'institution_label' => $gMeta['institution_label'],
                'pmb_period' => $gMeta['pmb_period'],
                'npsn' => $gMeta['npsn'],
                'school_name' => $gMeta['school_name'],
                'school_type' => $gMeta['school_type'],
                'school_status' => $gMeta['school_status'],
                'city' => $geo['resolved_city'] !== '' ? $geo['resolved_city'] : '-',
                'district' => $geo['district'] !== '' ? $geo['district'] : '-',
                'lat' => $geo['lat'],
                'lng' => $geo['lng'],
                'precision' => $geo['precision'],
                'geocode_url' => $claims[0]['geocode_url'],
                'recommended_campus_id' => $best['campus_id'],
                'recommended_campus_name' => $best['campus_name'],
                'recommendation_reason' => implode(' • ', $reasonParts) ?: 'Klaim terawal/terlengkap',
                'claims' => $claims,
            ];
        }

        // 2. Cross-zone / out-of-radius same-institution reports
        $crossZone = [];
        foreach ($scopedReports as $rep) {
            $cid = (int) ($rep['campus_id'] ?? 0);
            $own = $campusMeta[$cid] ?? null;
            if (! $own) {
                continue;
            }
            $npsn = trim((string) ($rep['npsn'] ?? ''));
            $natRow = $npsn !== '' ? ($nationalByNpsn[$npsn] ?? null) : null;
            $ownCoord = ($own['lat'] !== null && $own['lng'] !== null)
                ? ['lat' => $own['lat'], 'lng' => $own['lng'], 'city' => $own['city']]
                : null;
            $geo = \App\Libraries\SchoolMapGeoService::resolveSchoolPoint($rep, $natRow, $ownCoord);
            $cityKey = \App\Libraries\SchoolMapGeoService::normalizeCityKey($geo['resolved_city']);
            $distKey = \App\Libraries\SchoolMapGeoService::normalizeDistrictKey($geo['district']);
            $ownDistKm = ($own['lat'] !== null && $own['lng'] !== null)
                ? \App\Libraries\SchoolMapGeoService::haversineKm($geo['lat'], $geo['lng'], $own['lat'], $own['lng'])
                : null;

            $sameInstOthers = [];
            foreach ($campusMeta as $otherCid => $otherInfo) {
                if ($otherCid !== $own['id'] && $otherInfo['institution'] === $own['institution']) {
                    $sameInstOthers[] = $otherInfo;
                }
            }
            if ($sameInstOthers === []) {
                continue;
            }

            $matchedOther = null;
            $matchedDistKm = null;
            $reason = '';

            if ($geo['precision'] === 'exact' && $ownDistKm !== null) {
                $bestOther = null;
                $bestOtherDist = null;
                foreach ($sameInstOthers as $otherInfo) {
                    if ($otherInfo['lat'] === null || $otherInfo['lng'] === null) {
                        continue;
                    }
                    $d = \App\Libraries\SchoolMapGeoService::haversineKm($geo['lat'], $geo['lng'], $otherInfo['lat'], $otherInfo['lng']);
                    if ($bestOtherDist === null || $d < $bestOtherDist) {
                        $bestOtherDist = $d;
                        $bestOther = $otherInfo;
                    }
                }
                if ($bestOther !== null && $ownDistKm > $radiusKm && $bestOtherDist <= $radiusKm && ($ownDistKm - $bestOtherDist) >= 1.5) {
                    $matchedOther = $bestOther;
                    $matchedDistKm = $bestOtherDist;
                    $reason = 'Di luar radius ' . $radiusKm . ' km (' . $ownDistKm . ' km), masuk radius ' . $bestOther['name'] . ' (' . $bestOtherDist . ' km)';
                }
            } else {
                $inOwnRing1 = $distKey !== '' && $cityKey !== '' && isset($own['city_keys'][$cityKey]) && isset($own['district_keys'][$distKey]);
                if (! $inOwnRing1) {
                    $ring1Candidates = [];
                    if ($distKey !== '' && $cityKey !== '') {
                        foreach ($sameInstOthers as $otherInfo) {
                            if (isset($otherInfo['city_keys'][$cityKey]) && isset($otherInfo['district_keys'][$distKey])) {
                                $d = ($otherInfo['lat'] !== null && $otherInfo['lng'] !== null)
                                    ? \App\Libraries\SchoolMapGeoService::haversineKm($geo['lat'], $geo['lng'], $otherInfo['lat'], $otherInfo['lng'])
                                    : 999999.0;
                                $ring1Candidates[] = ['info' => $otherInfo, 'dist' => $d];
                            }
                        }
                    }
                    if ($ring1Candidates !== []) {
                        usort($ring1Candidates, static fn (array $a, array $b): int => $a['dist'] <=> $b['dist']);
                        $matchedOther = $ring1Candidates[0]['info'];
                        $matchedDistKm = $ring1Candidates[0]['dist'] < 999999.0 ? $ring1Candidates[0]['dist'] : null;
                        $reason = 'Masuk Ring 1 Kec. ' . ($distKey !== '' ? $distKey : $geo['district']) . ' milik ' . $matchedOther['name'];
                    } elseif ($cityKey !== '' && ! isset($own['city_keys'][$cityKey])) {
                        $cityCandidates = [];
                        foreach ($sameInstOthers as $otherInfo) {
                            if (isset($otherInfo['city_keys'][$cityKey])) {
                                $d = ($otherInfo['lat'] !== null && $otherInfo['lng'] !== null)
                                    ? \App\Libraries\SchoolMapGeoService::haversineKm($geo['lat'], $geo['lng'], $otherInfo['lat'], $otherInfo['lng'])
                                    : 999999.0;
                                $cityCandidates[] = ['info' => $otherInfo, 'dist' => $d];
                            }
                        }
                        if ($cityCandidates !== []) {
                            usort($cityCandidates, static fn (array $a, array $b): int => $a['dist'] <=> $b['dist']);
                            $matchedOther = $cityCandidates[0]['info'];
                            $matchedDistKm = $cityCandidates[0]['dist'] < 999999.0 ? $cityCandidates[0]['dist'] : null;
                            $reason = 'Wilayah kota ' . ($geo['resolved_city'] ?: $cityKey) . ' milik ' . $matchedOther['name'];
                        }
                    }
                }
            }

            if ($matchedOther === null) {
                continue;
            }

            $pk = $makePairKey($own['id'], $matchedOther['id']);
            $pairCrossZoneCount[$pk] = ($pairCrossZoneCount[$pk] ?? 0) + 1;

            if ($institutionFilter !== '' && $own['institution'] !== $institutionFilter) {
                continue;
            }
            if ($filterCampusId > 0 && $own['id'] !== $filterCampusId && $matchedOther['id'] !== $filterCampusId) {
                continue;
            }
            if ($searchQ !== '') {
                $hay = strtolower(($rep['school_name'] ?? '') . ' ' . $npsn . ' ' . $geo['resolved_city'] . ' ' . $geo['district'] . ' ' . $own['name'] . ' ' . $matchedOther['name']);
                if (! str_contains($hay, strtolower($searchQ))) {
                    continue;
                }
            }

            $crossZone[] = [
                'report_id' => (int) ($rep['id'] ?? 0),
                'institution' => $own['institution'],
                'institution_label' => $own['institution_label'],
                'pmb_period' => $rep['_resolved_period'],
                'npsn' => $npsn,
                'school_name' => (string) ($rep['school_name'] ?? '-'),
                'school_type' => (string) ($rep['school_type'] ?? 'SMA'),
                'school_status' => (string) ($rep['school_status'] ?? 'Negeri'),
                'city' => $geo['resolved_city'] !== '' ? $geo['resolved_city'] : '-',
                'district' => $geo['district'] !== '' ? $geo['district'] : '-',
                'lat' => $geo['lat'],
                'lng' => $geo['lng'],
                'precision' => $geo['precision'],
                'own_campus_id' => $own['id'],
                'own_campus_name' => $own['name'],
                'own_campus_lat' => $own['lat'],
                'own_campus_lng' => $own['lng'],
                'own_distance_km' => $ownDistKm,
                'nearest_campus_id' => $matchedOther['id'],
                'nearest_campus_name' => $matchedOther['name'],
                'nearest_campus_lat' => $matchedOther['lat'],
                'nearest_campus_lng' => $matchedOther['lng'],
                'nearest_distance_km' => $matchedDistKm,
                'bjs_status' => (string) ($rep['bjs_status'] ?? 'Belum Aktif'),
                'pmb_count' => (int) ($rep['pmb_count'] ?? 0),
                'reason' => $reason,
                'edit_url' => site_url('one-campus/schools/' . $rep['id'] . '/edit'),
                'geocode_url' => site_url('one-campus/schools/' . $rep['id'] . '/coordinates'),
                '_gap' => ($ownDistKm !== null && $matchedDistKm !== null) ? ($ownDistKm - $matchedDistKm) : 0.0,
            ];
        }

        usort($crossZone, static fn (array $a, array $b): int => $b['_gap'] <=> $a['_gap']);

        // 3. Same-institution campus pairs whose radius circles overlap (distance <= 2 * radius_km)
        $radiusPairs = [];
        $campusList = array_values($campusMeta);
        for ($i = 0; $i < count($campusList); $i++) {
            for ($j = $i + 1; $j < count($campusList); $j++) {
                $a = $campusList[$i];
                $b = $campusList[$j];
                if ($a['institution'] !== $b['institution']) {
                    continue;
                }
                if ($a['lat'] === null || $a['lng'] === null || $b['lat'] === null || $b['lng'] === null) {
                    continue;
                }
                $distKm = \App\Libraries\SchoolMapGeoService::haversineKm($a['lat'], $a['lng'], $b['lat'], $b['lng']);
                if ($distKm > ($radiusKm * 2)) {
                    continue;
                }
                if ($institutionFilter !== '' && $a['institution'] !== $institutionFilter) {
                    continue;
                }
                if ($filterCampusId > 0 && $a['id'] !== $filterCampusId && $b['id'] !== $filterCampusId) {
                    continue;
                }
                if ($searchQ !== '') {
                    $hay = strtolower($a['name'] . ' ' . $b['name'] . ' ' . $a['city'] . ' ' . $b['city']);
                    if (! str_contains($hay, strtolower($searchQ))) {
                        continue;
                    }
                }
                $pk = $makePairKey($a['id'], $b['id']);
                $radiusPairs[] = [
                    'institution' => $a['institution'],
                    'institution_label' => $a['institution_label'],
                    'distance_km' => $distKm,
                    'overlap_depth_km' => round(max(0.0, ($radiusKm * 2) - $distKm), 2),
                    'direct_within_radius' => $distKm <= $radiusKm,
                    'campus_a' => [
                        'id' => $a['id'],
                        'name' => $a['name'],
                        'city' => $a['city'],
                        'lat' => $a['lat'],
                        'lng' => $a['lng'],
                        'partner_count' => $campusReportCount[$a['id']] ?? 0,
                    ],
                    'campus_b' => [
                        'id' => $b['id'],
                        'name' => $b['name'],
                        'city' => $b['city'],
                        'lat' => $b['lat'],
                        'lng' => $b['lng'],
                        'partner_count' => $campusReportCount[$b['id']] ?? 0,
                    ],
                    'duplicate_conflicts' => $pairDuplicateCount[$pk] ?? 0,
                    'cross_zone_conflicts' => $pairCrossZoneCount[$pk] ?? 0,
                ];
            }
        }

        usort($radiusPairs, static fn (array $a, array $b): int => $a['distance_km'] <=> $b['distance_km']);

        $activeDataset = match ($tab) {
            'cross_zone' => $crossZone,
            'radius_pairs' => $radiusPairs,
            default => $duplicates,
        };
        $totalItems = count($activeDataset);
        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;
        $pagedItems = array_slice($activeDataset, $offset, $perPage);

        return $this->response->setJSON([
            'status' => 'success',
            'radius_km' => $radiusKm,
            'tab' => $tab,
            'counts' => [
                'duplicates' => count($duplicates),
                'cross_zone' => count($crossZone),
                'radius_pairs' => count($radiusPairs),
            ],
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total_items' => $totalItems,
                'total_pages' => $totalPages,
                'from' => $totalItems === 0 ? 0 : ($offset + 1),
                'to' => min($offset + count($pagedItems), $totalItems),
            ],
            'items' => $pagedItems,
        ]);
    }

    public function saveOneCampusSchoolCoordinates(int $id)
    {
        OneCampusSchoolReportModel::ensureGeoColumnsOnce();

        $model = new OneCampusSchoolReportModel();
        $school = $model->find($id);
        if (! $school || ! $this->canManageOneCampusReport($school)) {
            return $this->response->setStatusCode(403)->setJSON([
                'status' => 'error',
                'message' => 'Data sekolah tidak ditemukan atau tidak memiliki izin akses.',
            ]);
        }

        $mode = trim((string) ($this->request->getPost('mode') ?: 'geocode'));
        $lat = null;
        $lng = null;

        if ($mode === 'manual') {
            $rawLat = $this->request->getPost('latitude');
            $rawLng = $this->request->getPost('longitude');
            if (! is_numeric($rawLat) || ! is_numeric($rawLng)) {
                return $this->response->setStatusCode(422)->setJSON([
                    'status' => 'error',
                    'message' => 'Koordinat latitude / longitude tidak valid.',
                ]);
            }
            $lat = round((float) $rawLat, 7);
            $lng = round((float) $rawLng, 7);
            if ($lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
                return $this->response->setStatusCode(422)->setJSON([
                    'status' => 'error',
                    'message' => 'Koordinat di luar jangkauan.',
                ]);
            }
        } else {
            $npsn = trim((string) ($school['npsn'] ?? ''));
            $natRow = $npsn !== '' ? (new \App\Models\NationalSchoolModel())->findByNpsn($npsn) : null;
            $schoolName = trim((string) ($school['school_name'] ?? ''));
            $city = trim((string) (($school['city'] ?? '') ?: ($natRow['city'] ?? '')));
            $district = trim((string) ($natRow['district'] ?? ''));

            $queries = array_values(array_unique(array_filter([
                trim($schoolName . ' ' . $district . ' ' . $city . ' Indonesia'),
                trim($schoolName . ' ' . $city . ' Indonesia'),
                $district !== '' && $city !== '' ? trim($district . ' ' . $city . ' Indonesia') : '',
            ])));

            $found = null;
            foreach ($queries as $q) {
                $found = \App\Libraries\SchoolMapGeoService::geocodeAddressViaNominatim($q);
                if ($found !== null) {
                    break;
                }
            }

            if ($found === null) {
                return $this->response->setJSON([
                    'status' => 'not_found',
                    'message' => 'Koordinat detail sekolah belum ditemukan di OpenStreetMap; titik tetap menggunakan posisi wilayah.',
                ]);
            }

            $lat = $found['lat'];
            $lng = $found['lng'];
        }

        $model->update($id, [
            'latitude' => $lat,
            'longitude' => $lng,
        ]);

        return $this->response->setJSON([
            'status' => 'success',
            'latitude' => $lat,
            'longitude' => $lng,
            'precision' => 'exact',
            'message' => 'Koordinat presisi sekolah berhasil disimpan.',
        ]);
    }

    private function canEditCampusPin(int $campusId): bool
    {
        if ($campusId <= 0) {
            return false;
        }

        $normRole = strtolower($this->normalizedRoleName((string) session('user.role')));
        if (in_array($normRole, ['admin sistem', 'super admin', 'superadmin', 'admin'], true)) {
            return true;
        }

        if ($normRole === 'kepala kampus') {
            return (int) session('user.campus_id') === $campusId;
        }

        return false;
    }

    public function saveOneCampusCampusCoordinates(int $id)
    {
        CampusModel::ensureLocationColumnsOnce();

        if (! $this->canEditCampusPin($id)) {
            return $this->response->setJSON([
                'status' => 'error',
                'message' => 'Hanya Admin Sistem atau Kepala Kampus terkait yang dapat mengubah penempatan pin kampus.',
            ], 403);
        }

        $campusModel = new CampusModel();
        $campus = $campusModel->find($id);
        if (! $campus) {
            return $this->response->setJSON([
                'status' => 'error',
                'message' => 'Data kampus tidak ditemukan.',
            ], 404);
        }

        $mode = trim((string) ($this->request->getPost('mode') ?: 'manual'));
        if ($mode === 'reset_default') {
            $default = \App\Libraries\SchoolMapGeoService::defaultCampusProfile((string) ($campus['name'] ?? ''));
            if ($default === null) {
                return $this->response->setJSON([
                    'status' => 'error',
                    'message' => 'Koordinat bawaan untuk kampus ini tidak tersedia.',
                ], 422);
            }
            $lat = round((float) $default['lat'], 7);
            $lng = round((float) $default['lng'], 7);
        } else {
            $rawLat = $this->request->getPost('latitude');
            $rawLng = $this->request->getPost('longitude');
            if (! is_numeric($rawLat) || ! is_numeric($rawLng)) {
                return $this->response->setJSON([
                    'status' => 'error',
                    'message' => 'Koordinat latitude / longitude tidak valid.',
                ], 422);
            }
            $lat = round((float) $rawLat, 7);
            $lng = round((float) $rawLng, 7);
            if ($lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0 || (abs($lat) < 0.0001 && abs($lng) < 0.0001)) {
                return $this->response->setJSON([
                    'status' => 'error',
                    'message' => 'Koordinat di luar jangkauan.',
                ], 422);
            }
        }

        $campusModel->update($id, [
            'latitude' => $lat,
            'longitude' => $lng,
        ]);

        return $this->response->setJSON([
            'status' => 'success',
            'campus_id' => $id,
            'campus_name' => (string) ($campus['name'] ?? ''),
            'latitude' => $lat,
            'longitude' => $lng,
            'message' => $mode === 'reset_default'
                ? 'Posisi pin kampus dikembalikan ke koordinat bawaan.'
                : 'Posisi pin kampus berhasil diperbarui.',
        ]);
    }

    public function oneCampusBanners(): string
    {
        return $this->oneCampus('banner');
    }

    public function exportOneCampusOjt()
    {
        $campuses = (new CampusModel())->orderBy('name', 'ASC')->findAll();
        $selectedCampusId = $this->selectedOneCampusId($campuses);
        $campusScope = $this->currentOneCampusScope();
        if ($campusScope !== null) {
            $selectedCampusId = $campusScope > 0 ? $campusScope : null;
        }

        $ojtReports = $this->filterOneCampusReportsByCampus(
            (new OneCampusOjtReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll(),
            $selectedCampusId
        );

        $rows = [[
            'No',
            'Kampus',
            'Nama Siswa / Peserta',
            'Asal Sekolah',
            'Jurusan',
            'No. Telepon',
            'Masa OJT',
            'Tanggal Mulai',
            'Tanggal Selesai',
            'Keterangan',
            'Tanggal Input',
        ]];

        foreach (array_values($ojtReports) as $idx => $item) {
            $rows[] = [
                (string) ($idx + 1),
                (string) ($item['campus_name'] ?? 'Tanpa kampus'),
                (string) ($item['student_name'] ?? '-'),
                (string) ($item['origin_school'] ?? '-'),
                (string) ($item['major'] ?? '-'),
                (string) ($item['phone'] ?? '-'),
                (string) ($item['ojt_period'] ?? '-'),
                (string) ($item['ojt_start_month'] ?? '-'),
                (string) ($item['ojt_end_month'] ?? '-'),
                (string) ($item['notes'] ?? '-'),
                (string) ($item['created_at'] ?? '-'),
            ];
        }

        $filename = 'laporan-one-campus-five-ojt-' . date('Ymd-His') . '.xlsx';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($this->xlsxFromRows($rows, 'Five OJT'));
    }

    public function exportOneCampusSchools()
    {
        $campuses = (new CampusModel())->orderBy('name', 'ASC')->findAll();
        $selectedCampusId = $this->selectedOneCampusId($campuses);
        $campusScope = $this->currentOneCampusScope();
        if ($campusScope !== null) {
            $selectedCampusId = $campusScope > 0 ? $campusScope : null;
        }

        $allReports = (new OneCampusSchoolReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll();
        $schoolReports = $this->filterOneCampusReportsByCampus($allReports, $selectedCampusId);

        $defaultPmbPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_pmb_period', 'Agustus 2026 - September 2027');
        $selectedPmbPeriod = trim((string) ($this->request->getGet('pmb_period') ?? ''));
        if ($selectedPmbPeriod !== '' && $selectedPmbPeriod !== 'all') {
            $schoolReports = array_values(array_filter(
                $schoolReports,
                fn (array $s): bool => ($s['pmb_period'] ?? $defaultPmbPeriod) === $selectedPmbPeriod
            ));
        }

        $selectedSort = trim((string) ($this->request->getGet('sort') ?? ''));
        if ($selectedSort === 'pmb_desc') {
            usort($schoolReports, fn($a, $b) => ((int) ($b['pmb_count'] ?? 0)) <=> ((int) ($a['pmb_count'] ?? 0)));
        } elseif ($selectedSort === 'pmb_asc') {
            usort($schoolReports, fn($a, $b) => ((int) ($a['pmb_count'] ?? 0)) <=> ((int) ($b['pmb_count'] ?? 0)));
        }

        $effectiveStudentCampusFilter = ($campusScope !== null && $campusScope > 0)
            ? $campusScope
            : (($selectedCampusId !== null && $selectedCampusId > 0) ? $selectedCampusId : null);

        $this->reconcileOrphanedOneCampusStudents($selectedPmbPeriod !== 'all' ? $selectedPmbPeriod : null);

        $studentCountsMap = $this->oneCampusStudentCountsBySchool(
            array_map(static fn (array $s): int => (int) ($s['id'] ?? 0), $schoolReports),
            $effectiveStudentCampusFilter
        );

        $rows = [[
            'No',
            'Kampus',
            'Tahun PMB',
            'NPSN',
            'Nama Sekolah',
            'Kota / Kab',
            'Jenis Sekolah',
            'Status Sekolah',
            'Nama Kepala Sekolah',
            'Telp Sekolah',
            'Email Sekolah',
            'Nama Kontak (PIC)',
            'Telp Kontak',
            'Email Kontak',
            'Status MOU PDF',
            'Link Dokumen MOU',
            'Status Sekolah',
            'Status Verifikasi BJS',
            'Diverifikasi Oleh',
            'Tanggal Verifikasi',
            'Pendaftar',
            'Mahasiswa Daftar Ulang',
            'Perolehan PMB',
            'Keterangan',
            'Tanggal Input',
        ]];

        foreach (array_values($schoolReports) as $idx => $item) {
            $mouStatus = ! empty($item['mou_file']) ? 'MOU PDF Tersedia' : (! empty($item['mou_drive_link']) ? 'Google Drive Tersedia' : 'Belum Ada MOU');
            $mouUrl = ! empty($item['mou_file'])
                ? site_url('one-campus/schools/' . $item['id'] . '/mou')
                : (string) ($item['mou_drive_link'] ?? '-');
            $bjsRawStatus = (string) ($item['bjs_status'] ?? 'Belum Aktif');
            $isBjsActive = $bjsRawStatus === 'Aktif';
            $bjsVerificationLabel = match ($bjsRawStatus) {
                'Aktif' => 'Sudah Diverifikasi (BJS Aktif)',
                'Perlu Revisi' => 'Perlu Revisi',
                'Sudah Direvisi' => 'Sudah Direvisi (Menunggu Verifikasi Ulang)',
                default => 'Belum Diverifikasi (Belum Aktif)',
            };
            $bjsVerifierName = $isBjsActive ? (string) (($item['bjs_verifier_name'] ?? '') ?: '-') : '-';
            $bjsVerifiedAt = $isBjsActive ? (string) (($item['bjs_verified_at'] ?? '') ?: '-') : '-';
            $sc = $studentCountsMap[(int) ($item['id'] ?? 0)] ?? ['pendaftar' => 0, 'daftar_ulang' => 0, 'total' => 0];
            $pendaftarVal = (int) ($sc['pendaftar'] ?? 0);
            $duVal = (int) ($sc['daftar_ulang'] ?? 0);

            $rows[] = [
                (string) ($idx + 1),
                (string) ($item['campus_name'] ?? 'Tanpa kampus'),
                (string) ($item['pmb_period'] ?? $defaultPmbPeriod),
                (string) ($item['npsn'] ?? '-'),
                (string) ($item['school_name'] ?? '-'),
                (string) ($item['city'] ?? '-'),
                (string) ($item['school_type'] ?? 'SMA'),
                (string) ($item['school_status'] ?? 'Negeri'),
                (string) ($item['headmaster_name'] ?? '-'),
                (string) ($item['school_phone'] ?? '-'),
                (string) ($item['school_email'] ?? '-'),
                (string) ($item['contact_name'] ?? ($item['teacher_name'] ?? '-')),
                (string) ($item['contact_phone'] ?? ($item['phone'] ?? '-')),
                (string) ($item['contact_email'] ?? '-'),
                $mouStatus,
                $mouUrl,
                (string) ($item['status'] ?? 'Aktif'),
                $bjsVerificationLabel,
                $bjsVerifierName,
                $bjsVerifiedAt,
                (string) $pendaftarVal,
                (string) $duVal,
                (string) ((int) ($item['pmb_count'] ?? 0)),
                (string) ($item['notes'] ?? '-'),
                (string) ($item['created_at'] ?? '-'),
            ];
        }

        $filename = 'laporan-one-campus-sixty-school-' . date('Ymd-His') . '.xlsx';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($this->xlsxFromRows($rows, 'Sixty School'));
    }

    public function exportOneCampusBanners()
    {
        $campuses = (new CampusModel())->orderBy('name', 'ASC')->findAll();
        $selectedCampusId = $this->selectedOneCampusId($campuses);
        $campusScope = $this->currentOneCampusScope();
        if ($campusScope !== null) {
            $selectedCampusId = $campusScope > 0 ? $campusScope : null;
        }

        $allReports = (new OneCampusBannerReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll();
        $bannerReports = $this->filterOneCampusReportsByCampus($allReports, $selectedCampusId);

        // Klaster aktif berjalan fallback
        $defaultBannerPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_banner_period', 'Tahun 2026');
        $selectedBannerPeriod = trim((string) ($this->request->getGet('banner_period') ?? ''));
        if ($selectedBannerPeriod === '') {
            $selectedBannerPeriod = $defaultBannerPeriod;
        }

        if ($selectedBannerPeriod !== '' && $selectedBannerPeriod !== 'all') {
            $bannerReports = array_values(array_filter(
                $bannerReports,
                fn (array $b): bool => ($b['banner_period'] ?? 'Tahun 2026') === $selectedBannerPeriod
            ));
        }

        $rows = [[
            'No',
            'Kampus',
            'Klaster Spanduk',
            'Lokasi Pemasangan',
            'Tanggal & Jam Pasang',
            'Tema Spanduk',
            'Link Foto Google Drive',
            'Tanggal Input',
        ]];

        foreach (array_values($bannerReports) as $idx => $item) {
            $rows[] = [
                (string) ($idx + 1),
                (string) ($item['campus_name'] ?? 'Tanpa kampus'),
                (string) ($item['banner_period'] ?? $selectedBannerPeriod),
                (string) ($item['location'] ?? '-'),
                (string) ($item['installed_at'] ?? '-'),
                (string) ($item['theme'] ?? '-'),
                (string) ($item['drive_photo_link'] ?? '-'),
                (string) ($item['created_at'] ?? '-'),
            ];
        }

                $slugPeriod = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $selectedBannerPeriod));
        $filename = 'laporan-one-campus-five-spanduk-' . ($selectedBannerPeriod !== 'all' ? $slugPeriod . '-' : '') . date('Ymd-His') . '.xlsx';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($this->xlsxFromRows($rows, 'Five Spanduk'));
    }

    public function storeOneCampusSchool()
    {
        $schoolName = trim((string) $this->request->getPost('school_name'));
        $npsn = trim((string) $this->request->getPost('npsn'));
        $contactName = trim((string) $this->request->getPost('contact_name'));
        $contactPhone = trim((string) $this->request->getPost('contact_phone'));
        $contactEmail = trim((string) $this->request->getPost('contact_email'));
        $defaultPmbPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_pmb_period', 'Agustus 2026 - September 2027');
        $pmbPeriod = trim((string) $this->request->getPost('pmb_period')) ?: $defaultPmbPeriod;

        $rules = [
            'campus_id' => 'permit_empty|is_natural_no_zero',
            'school_name' => 'required|max_length[180]',
            'npsn' => 'permit_empty|max_length[30]',
            'city' => 'permit_empty|max_length[120]',
            'school_type' => 'permit_empty|max_length[40]',
            'school_status' => 'permit_empty|max_length[40]',
            'headmaster_name' => 'permit_empty|max_length[160]',
            'school_phone' => 'permit_empty|max_length[40]',
            'school_email' => 'permit_empty|valid_email|max_length[160]',
            'contact_name' => 'permit_empty|max_length[160]',
            'contact_phone' => 'permit_empty|max_length[40]',
            'contact_email' => 'permit_empty|valid_email|max_length[160]',
            'status' => 'permit_empty|max_length[40]',
            'pmb_period' => 'permit_empty|max_length[80]',
            'pmb_count' => 'permit_empty|is_natural',
            'notes' => 'permit_empty|max_length[2000]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $mouFile = null;
        try {
            $mouFile = $this->uploadedSchoolMouFromRequest('mou_file', $npsn ?: $schoolName);
        } catch (\RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        $mouDriveLink = trim((string) $this->request->getPost('mou_drive_link'));
        $driveNotice = '';

        // Otomatis Upload Langsung ke Google Drive Admin
        if ($mouFile !== null && \App\Libraries\GoogleDriveUploadService::isConfigured() && \App\Libraries\GoogleDriveUploadService::isAutoUploadEnabled()) {
            $fullPath = WRITEPATH . str_replace('/', DIRECTORY_SEPARATOR, $mouFile);
            $safeName = 'MOU-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', ($npsn ?: $schoolName)) . '-' . date('YmdHis') . '.pdf';
            $driveRes = \App\Libraries\GoogleDriveUploadService::uploadFile($fullPath, $safeName);
            if ($driveRes['success'] && ! empty($driveRes['drive_url'])) {
                $mouDriveLink = $driveRes['drive_url'];
                $driveNotice = ' Dokumen MOU otomatis terunggah langsung ke Google Drive Admin.';
            } else {
                $driveNotice = ' (Info Google Drive: ' . ($driveRes['message'] ?? 'gagal sinkron') . ', dokumen tetap aman di server lokal).';
            }
        }

        $mouUploadedAt = ($mouFile !== null || $mouDriveLink !== '') ? date('Y-m-d H:i:s') : null;

        $bjsStatus = $this->canVerifyOneCampusBjs()
            ? (trim((string) $this->request->getPost('bjs_status')) ?: 'Belum Aktif')
            : 'Belum Aktif';
        $bjsVerifiedAt = $bjsStatus === 'Aktif' ? date('Y-m-d H:i:s') : null;
        $bjsVerifiedBy = $bjsStatus === 'Aktif' ? (int) session('user.id') : null;

        $campusId = $this->oneCampusInputCampusId();
        $city = trim((string) $this->request->getPost('city'));
        $schoolType = trim((string) $this->request->getPost('school_type')) ?: 'SMA';
        $schoolStatus = trim((string) $this->request->getPost('school_status')) ?: 'Negeri';
        $headmasterName = trim((string) $this->request->getPost('headmaster_name'));
        $schoolPhone = trim((string) $this->request->getPost('school_phone'));
        $schoolEmail = trim((string) $this->request->getPost('school_email'));
        $position = trim((string) $this->request->getPost('position')) ?: 'Kontak Sekolah';
        $pmbCount = (int) $this->request->getPost('pmb_count');
        $status = trim((string) $this->request->getPost('status')) ?: 'Aktif';
        $notes = trim((string) $this->request->getPost('notes'));
        $currentUserId = (int) session('user.id');

        $schoolData = [
            'campus_id' => $campusId,
            'npsn' => $npsn !== '' ? $npsn : null,
            'school_name' => $schoolName,
            'city' => $city !== '' ? $city : null,
            'school_type' => $schoolType,
            'school_status' => $schoolStatus,
            'headmaster_name' => $headmasterName !== '' ? $headmasterName : null,
            'school_phone' => $schoolPhone !== '' ? $schoolPhone : null,
            'school_email' => $schoolEmail !== '' ? $schoolEmail : null,
            'contact_name' => $contactName ?: null,
            'contact_phone' => $contactPhone ?: null,
            'contact_email' => $contactEmail ?: null,
            'teacher_name' => $contactName ?: ($schoolName . ' PIC'),
            'phone' => $contactPhone ?: ($schoolPhone ?: '-'),
            'position' => $position,
            'pmb_count' => $pmbCount,
            'status' => $status,
            'bjs_status' => $bjsStatus,
            'bjs_verified_at' => $bjsVerifiedAt,
            'bjs_verified_by' => $bjsVerifiedBy,
            'pmb_period' => $pmbPeriod,
            'mou_file' => $mouFile,
            'mou_drive_link' => $mouDriveLink !== '' ? $mouDriveLink : null,
            'mou_uploaded_at' => $mouUploadedAt,
            'notes' => $notes !== '' ? $notes : null,
            'created_by' => $currentUserId,
        ];

        (new OneCampusSchoolReportModel())->insert($schoolData);

        // Warn immediately (without blocking) if the same NPSN is already claimed by another campus in the SAME institution & PMB period
        $conflictWarning = '';
        if ($npsn !== '' && $campusId !== null) {
            $submittingCampusRow = (new CampusModel())->find($campusId);
            $submittingInst = $submittingCampusRow
                ? \App\Libraries\SchoolMapGeoService::resolveInstitution((string) ($submittingCampusRow['name'] ?? ''))
                : 'OTHER';
            if (! in_array($submittingInst, ['EXCLUDED', 'OTHER'], true)) {
                $sameNpsnRows = \Illuminate\Support\Facades\DB::table('one_campus_school_reports as r')
                    ->join('campuses as c', 'c.id', '=', 'r.campus_id')
                    ->where('r.npsn', $npsn)
                    ->where('r.pmb_period', $pmbPeriod)
                    ->where('r.campus_id', '!=', $campusId)
                    ->select('c.name as campus_name')
                    ->get();
                $competingCampuses = [];
                foreach ($sameNpsnRows as $sRow) {
                    $cNameOther = (string) ($sRow->campus_name ?? '');
                    if ($cNameOther !== '' && \App\Libraries\SchoolMapGeoService::resolveInstitution($cNameOther) === $submittingInst) {
                        $competingCampuses[$cNameOther] = true;
                    }
                }
                if ($competingCampuses !== []) {
                    $conflictWarning = ' Peringatan Bentrok Sesama ' . \App\Libraries\SchoolMapGeoService::institutionLabel($submittingInst)
                        . ': NPSN ' . $npsn . ' juga terdaftar di ' . implode(', ', array_keys($competingCampuses))
                        . '. Silakan cek tab Data Bentrok di Peta Mitra Sekolah.';
                }
            }
        }

        $hasMouUploaded = ($mouFile !== null || $mouDriveLink !== '');
        if ($hasMouUploaded) {
            // Ambil info penginput dan kampus — notifikasi & email HANYA dikirim saat upload dokumen MoU
            $submitter = (new UserModel())->withDeleted()->find($currentUserId);
            $submitterName = (string) ($submitter['name'] ?? session('user.name') ?? 'Admin');
            $submitterEmail = (string) ($submitter['email'] ?? session('user.email') ?? '-');

            $campusName = 'Semua Kampus';
            if ($campusId !== null) {
                $campusRecord = (new CampusModel())->find($campusId);
                if ($campusRecord) {
                    $campusName = $campusRecord['name'] . (! empty($campusRecord['kode_kampus']) ? ' (' . $campusRecord['kode_kampus'] . ')' : '');
                }
            }

            // 1. Kirim Email Notifikasi Upload MoU ke syaifur.syl@bsi.ac.id dan markom851@bsi.ac.id
            $this->sendOneCampusSchoolNotificationEmail($schoolData, $campusName, $submitterName, $submitterEmail);

            // 2. Masukkan ke lonceng notifikasi (In-App Notification)
            $this->notifyOneCampusSchoolRegistered($schoolData, $submitterName, $currentUserId);
        }

        return redirect()->to(site_url('one-campus/schools?pmb_period=' . urlencode($pmbPeriod)))
            ->with('success', 'Data sekolah penerima BJS berhasil disimpan ke tahun PMB ' . $pmbPeriod . '.' . $driveNotice . $conflictWarning);
    }

    private function sanitizeOneCampusReturnUrl(?string $raw): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '' || str_starts_with($raw, '//') || preg_match('/[\r\n]/', $raw) === 1) {
            return null;
        }

        if (str_starts_with($raw, '/')) {
            $path = (string) parse_url($raw, PHP_URL_PATH);
            if ($path === '' || ! str_starts_with($path, '/one-campus')) {
                return null;
            }
            $query = (string) parse_url($raw, PHP_URL_QUERY);
            return $query !== '' ? ($path . '?' . $query) : $path;
        }

        $parsed = parse_url($raw);
        if (! is_array($parsed) || empty($parsed['scheme']) || empty($parsed['host'])) {
            return null;
        }
        $scheme = strtolower((string) $parsed['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        $expectedHost = strtolower((string) parse_url(site_url('/'), PHP_URL_HOST));
        $actualHost = strtolower((string) $parsed['host']);
        if ($expectedHost === '' || $actualHost !== $expectedHost) {
            return null;
        }
        $path = (string) ($parsed['path'] ?? '');
        if ($path === '' || ! str_starts_with($path, '/one-campus')) {
            return null;
        }
        $query = (string) ($parsed['query'] ?? '');
        return $query !== '' ? ($path . '?' . $query) : $path;
    }

    public function editOneCampusSchool(int $id)
    {
        $model = new OneCampusSchoolReportModel();
        $school = $model->find($id);
        if (! $school || ! $this->canManageOneCampusReport($school)) {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Data sekolah tidak ditemukan atau tidak bisa diakses.');
        }

        $returnUrl = $this->sanitizeOneCampusReturnUrl((string) ($this->request->getGet('return_url') ?? ''));
        if ($returnUrl === null) {
            $referer = $this->sanitizeOneCampusReturnUrl((string) ($_SERVER['HTTP_REFERER'] ?? ''));
            if ($referer !== null && str_starts_with($referer, '/one-campus/schools') && ! str_contains($referer, '/edit')) {
                $returnUrl = $referer;
            }
        }

        $campuses = (new CampusModel())->orderBy('name', 'ASC')->findAll();
        $visibleCampuses = $this->visibleOneCampusCampuses($campuses);

        $availablePmbPeriods = $this->getAvailablePmbPeriods();

        $studentQuery = (new \App\Models\OneCampusPmbStudentModel())
            ->withDetails()
            ->where('one_campus_pmb_students.school_report_id', $id);
        $campusScope = $this->currentOneCampusScope();
        if ($campusScope !== null && $campusScope > 0 && (int) ($school['campus_id'] ?? 0) !== $campusScope) {
            $studentQuery->where('one_campus_pmb_students.campus_id', $campusScope);
        }
        $students = $studentQuery
            ->orderBy('one_campus_pmb_students.student_name', 'ASC')
            ->findAll();

        $folderUrl = \App\Models\SystemSettingModel::getSetting('gdrive_mou_folder_url', 'https://drive.google.com/drive/folders/1MOU-BJS-SEKOLAH-BSI-GROUP');
        $folderId = \App\Libraries\GoogleDriveUploadService::extractFolderId($folderUrl);
        $gdriveSettings = [
            'admin_email' => \App\Models\SystemSettingModel::getSetting('gdrive_admin_email', 'admin.markom@bsi.ac.id'),
            'folder_url' => $folderUrl,
            'folder_name' => \App\Models\SystemSettingModel::getSetting('gdrive_mou_folder_name', 'MOU BJS Sekolah - BSI Group'),
            'webhook_url' => \App\Models\SystemSettingModel::getSetting('gdrive_webhook_url', ''),
            'auto_upload_enabled' => \App\Models\SystemSettingModel::getSetting('gdrive_auto_upload_enabled', '1') === '1',
            'is_configured' => \App\Libraries\GoogleDriveUploadService::isConfigured(),
            'folder_id' => $folderId,
            'apps_script_template' => \App\Libraries\GoogleDriveUploadService::getAppsScriptTemplate($folderId),
        ];

        return $this->render('pages/one_campus_school_edit', [
            'title' => 'Edit Data Sekolah Penerima BJS',
            'active' => 'one-campus-school',
            'school' => $school,
            'campuses' => $visibleCampuses,
            'availablePmbPeriods' => $availablePmbPeriods,
            'defaultPmbPeriod' => \App\Models\SystemSettingModel::getSetting('one_campus_default_pmb_period', 'Agustus 2026 - September 2027'),
            'gdriveSettings' => $gdriveSettings,
            'students' => $students,
            'returnUrl' => $returnUrl,
            'canVerifyBjs' => $this->canVerifyOneCampusBjs(),
            'canUploadPmbData' => $this->canUploadOneCampusPmbData(),
        ]);
    }

    public function updateOneCampusSchool(int $id)
    {
        $model = new OneCampusSchoolReportModel();
        $report = $model->find($id);
        if (! $report || ! $this->canManageOneCampusReport($report)) {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Data school tidak ditemukan atau tidak bisa diakses.');
        }

        $schoolName = trim((string) $this->request->getPost('school_name'));
        $npsn = trim((string) $this->request->getPost('npsn'));
        $contactName = trim((string) $this->request->getPost('contact_name'));
        $contactPhone = trim((string) $this->request->getPost('contact_phone'));
        $contactEmail = trim((string) $this->request->getPost('contact_email'));
        $defaultPmbPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_pmb_period', 'Agustus 2026 - September 2027');
        $pmbPeriod = trim((string) $this->request->getPost('pmb_period')) ?: ($report['pmb_period'] ?? $defaultPmbPeriod);

        $rules = [
            'campus_id' => 'permit_empty|is_natural_no_zero',
            'school_name' => 'required|max_length[180]',
            'npsn' => 'permit_empty|max_length[30]',
            'city' => 'permit_empty|max_length[120]',
            'school_type' => 'permit_empty|max_length[40]',
            'school_status' => 'permit_empty|max_length[40]',
            'headmaster_name' => 'permit_empty|max_length[160]',
            'school_phone' => 'permit_empty|max_length[40]',
            'school_email' => 'permit_empty|valid_email|max_length[160]',
            'contact_name' => 'permit_empty|max_length[160]',
            'contact_phone' => 'permit_empty|max_length[40]',
            'contact_email' => 'permit_empty|valid_email|max_length[160]',
            'status' => 'permit_empty|max_length[40]',
            'pmb_period' => 'permit_empty|max_length[80]',
            'pmb_count' => 'permit_empty|is_natural',
            'notes' => 'permit_empty|max_length[2000]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $mouFile = $report['mou_file'] ?? null;
        $autoDriveUrl = null;
        $uploadedNewMouFile = false;
        $driveNotice = '';
        try {
            $newMou = $this->uploadedSchoolMouFromRequest('mou_file', $npsn ?: $schoolName);
            if ($newMou !== null) {
                $mouFile = $newMou;
                $uploadedNewMouFile = true;

                // Upload langsung ke Google Drive jika diunggah file baru
                if (\App\Libraries\GoogleDriveUploadService::isConfigured() && \App\Libraries\GoogleDriveUploadService::isAutoUploadEnabled()) {
                    $fullPath = WRITEPATH . str_replace('/', DIRECTORY_SEPARATOR, $newMou);
                    $safeName = 'MOU-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', ($npsn ?: $schoolName)) . '-' . date('YmdHis') . '.pdf';
                    $driveRes = \App\Libraries\GoogleDriveUploadService::uploadFile($fullPath, $safeName);
                    if ($driveRes['success'] && ! empty($driveRes['drive_url'])) {
                        $autoDriveUrl = $driveRes['drive_url'];
                        $driveNotice = ' Dokumen MOU baru otomatis diunggah langsung ke Google Drive Admin.';
                    } else {
                        $driveNotice = ' (Info Google Drive: ' . ($driveRes['message'] ?? 'gagal sinkron') . ').';
                    }
                }
            }
        } catch (\RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        $submittedDriveLink = trim((string) $this->request->getPost('mou_drive_link'));
        $uploadedNewDriveLink = ($submittedDriveLink !== '' && $submittedDriveLink !== trim((string) ($report['mou_drive_link'] ?? '')));
        $mouDriveLink = $submittedDriveLink !== '' ? $submittedDriveLink : ($autoDriveUrl ?: ($report['mou_drive_link'] ?? null));
        $hasNewMouUpload = $uploadedNewMouFile || $uploadedNewDriveLink || ($autoDriveUrl !== null);
        $mouUploadedAt = $hasNewMouUpload
            ? date('Y-m-d H:i:s')
            : (($mouFile !== null || $mouDriveLink !== null) ? ($report['mou_uploaded_at'] ?? date('Y-m-d H:i:s')) : null);

        $bjsStatus = (string) ($report['bjs_status'] ?? 'Belum Aktif');
        $bjsVerifiedAt = $report['bjs_verified_at'] ?? null;
        $bjsVerifiedBy = $report['bjs_verified_by'] ?? null;
        $bjsNotes = $report['bjs_notes'] ?? null;
        $wasRevisionSubmitted = false;
        if ($this->canVerifyOneCampusBjs()) {
            $requestedBjsStatus = trim((string) $this->request->getPost('bjs_status'));
            $requestedBjsNotes = trim((string) $this->request->getPost('bjs_notes'));
            if (in_array($requestedBjsStatus, ['Aktif', 'Belum Aktif', 'Perlu Revisi', 'Sudah Direvisi'], true)) {
                $bjsStatus = $requestedBjsStatus;
                if ($bjsStatus === 'Aktif' && ($report['bjs_status'] ?? '') !== 'Aktif') {
                    $bjsVerifiedAt = date('Y-m-d H:i:s');
                    $bjsVerifiedBy = (int) session('user.id');
                    $bjsNotes = $requestedBjsNotes !== '' ? $requestedBjsNotes : null;
                } elseif (in_array($bjsStatus, ['Belum Aktif', 'Perlu Revisi', 'Sudah Direvisi'], true)) {
                    $bjsVerifiedAt = null;
                    $bjsVerifiedBy = null;
                    if ($requestedBjsNotes !== '') {
                        $bjsNotes = $requestedBjsNotes;
                    }
                }
            }
        } elseif ($bjsStatus === 'Perlu Revisi') {
            // Pengunggah sudah melakukan revisi data/MoU -> tandai Sudah Direvisi agar Administrasi/Superadmin tahu
            $bjsStatus = 'Sudah Direvisi';
            $wasRevisionSubmitted = true;
        }

        $resolvedCampusId = $this->oneCampusInputCampusId($report['campus_id'] ?? null);
        $updatePayload = [
            'campus_id' => $resolvedCampusId,
            'npsn' => $npsn !== '' ? $npsn : null,
            'school_name' => $schoolName,
            'city' => trim((string) $this->request->getPost('city')) ?: null,
            'school_type' => trim((string) $this->request->getPost('school_type')) ?: 'SMA',
            'school_status' => trim((string) $this->request->getPost('school_status')) ?: 'Negeri',
            'headmaster_name' => trim((string) $this->request->getPost('headmaster_name')) ?: null,
            'school_phone' => trim((string) $this->request->getPost('school_phone')) ?: null,
            'school_email' => trim((string) $this->request->getPost('school_email')) ?: null,
            'contact_name' => $contactName ?: null,
            'contact_phone' => $contactPhone ?: null,
            'contact_email' => $contactEmail ?: null,
            'teacher_name' => $contactName ?: ($schoolName . ' PIC'),
            'phone' => $contactPhone ?: (trim((string) $this->request->getPost('school_phone')) ?: '-'),
            'position' => trim((string) $this->request->getPost('position')) ?: 'Kontak Sekolah',
            'pmb_count' => (int) $this->request->getPost('pmb_count'),
            'status' => trim((string) $this->request->getPost('status')) ?: 'Aktif',
            'bjs_status' => in_array($bjsStatus, ['Aktif', 'Belum Aktif', 'Perlu Revisi', 'Sudah Direvisi'], true) ? $bjsStatus : ($report['bjs_status'] ?? 'Belum Aktif'),
            'bjs_verified_at' => $bjsVerifiedAt,
            'bjs_verified_by' => $bjsVerifiedBy,
            'bjs_notes' => $bjsNotes,
            'pmb_period' => $pmbPeriod,
            'mou_file' => $mouFile,
            'mou_drive_link' => $mouDriveLink,
            'mou_uploaded_at' => $mouUploadedAt,
            'notes' => trim((string) $this->request->getPost('notes')) ?: null,
        ];

        OneCampusSchoolReportModel::ensureBjsNotesTextColumnOnce();
        $model->update($id, $updatePayload);

        if ($wasRevisionSubmitted) {
            try {
                $reviserName = (string) (session('user.name') ?: 'Pengunggah');
                $adminRecipients = (new UserModel())
                    ->whereIn('role', ['Administrasi', 'Admin Sistem', 'Super Admin', 'Superadmin', 'Admin'])
                    ->where('status', 'Aktif')
                    ->findAll();
                $notifModel = new NotificationModel();
                $notifMsg = 'Revisi BJS Selesai Diperbarui (' . $schoolName . ') oleh ' . $reviserName . ' — siap diverifikasi ulang.';
                if (mb_strlen($notifMsg) > 250) {
                    $notifMsg = mb_substr($notifMsg, 0, 247) . '...';
                }
                foreach ($adminRecipients as $adminUser) {
                    $uid = (int) ($adminUser['id'] ?? 0);
                    if ($uid > 0) {
                        $notifModel->insert([
                            'user_id' => $uid,
                            'type' => 'sixty-school',
                            'message' => $notifMsg,
                            'read_at' => null,
                        ]);
                    }
                }
            } catch (\Throwable $e) {
                // Non-blocking notification failure
            }
        }

        if ($wasRevisionSubmitted || $hasNewMouUpload) {
            $currentUserId = (int) session('user.id');
            $submitter = (new UserModel())->withDeleted()->find($currentUserId);
            $submitterName = (string) ($submitter['name'] ?? session('user.name') ?? 'Admin');
            $submitterEmail = (string) ($submitter['email'] ?? session('user.email') ?? '-');

            $campusName = 'Semua Kampus';
            if ($resolvedCampusId !== null) {
                $campusRecord = (new CampusModel())->find($resolvedCampusId);
                if ($campusRecord) {
                    $campusName = $campusRecord['name'] . (! empty($campusRecord['kode_kampus']) ? ' (' . $campusRecord['kode_kampus'] . ')' : '');
                }
            }

            $this->sendOneCampusSchoolNotificationEmail($updatePayload, $campusName, $submitterName, $submitterEmail, $wasRevisionSubmitted);
            if (! $wasRevisionSubmitted && $hasNewMouUpload) {
                $this->notifyOneCampusSchoolRegistered($updatePayload, $submitterName, $currentUserId);
            }
        }

        $returnUrl = $this->sanitizeOneCampusReturnUrl((string) ($this->request->getPost('return_url') ?? ''));
        $redirectTarget = site_url('one-campus/schools?pmb_period=' . urlencode($pmbPeriod));
        if ($returnUrl !== null) {
            $returnQuery = [];
            parse_str((string) parse_url($returnUrl, PHP_URL_QUERY), $returnQuery);
            $returnPeriod = trim((string) ($returnQuery['pmb_period'] ?? ''));
            if ($returnPeriod === '' || $returnPeriod === 'all' || $returnPeriod === $pmbPeriod) {
                $redirectTarget = site_url(ltrim($returnUrl, '/'));
            }
        }

        return redirect()->to($redirectTarget)
            ->with('success', 'Data sekolah penerima BJS berhasil diperbarui.' . $driveNotice);
    }

    public function deleteOneCampusSchool(int $id)
    {
        $model = new OneCampusSchoolReportModel();
        $report = $model->find($id);
        if (! $report || ! $this->canManageOneCampusReport($report)) {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Data school tidak ditemukan atau tidak bisa diakses.');
        }

        $migratedCount = 0;
        $migratedTargetName = '';
        try {
            \App\Models\OneCampusPmbStudentModel::ensureRegisteredAtColumnOnce();
            $attached = \Illuminate\Support\Facades\DB::table('one_campus_pmb_students')
                ->where('school_report_id', $id)
                ->get()
                ->all();

            if ($attached !== []) {
                $siblings = array_map(
                    static fn ($r): array => (array) $r,
                    \Illuminate\Support\Facades\DB::table('one_campus_school_reports')
                        ->where('pmb_period', (string) ($report['pmb_period'] ?? ''))
                        ->where('id', '!=', $id)
                        ->get()
                        ->all()
                );

                $sibling = $this->findBestMatchingOneCampusSchool(
                    $siblings,
                    (string) ($report['npsn'] ?? ''),
                    (string) ($report['school_name'] ?? ''),
                    isset($report['campus_id']) ? (int) $report['campus_id'] : null
                );

                if ($sibling !== null) {
                    $migratedCount = $this->reassignOneCampusStudentsToSchool(
                        $attached,
                        (int) $sibling['id'],
                        trim((string) ($report['npsn'] ?? ''))
                    );
                    $migratedTargetName = (string) ($sibling['school_name'] ?? '');
                }
            }
        } catch (\Throwable $e) {
            // Keep deletion working even if schema check fails; orphan reconciler handles cleanup safely.
        }

        $model->delete($id);

        $msg = 'Laporan One Campus Sixty School berhasil dihapus.';
        if ($migratedTargetName !== '') {
            $msg .= " {$migratedCount} data mahasiswa dipindahkan ke record {$migratedTargetName} yang masih aktif.";
        }

        return redirect()->to(site_url('one-campus/schools'))->with('success', $msg);
    }

    public function downloadOneCampusSchoolMou(int $id)
    {
        $school = (new OneCampusSchoolReportModel())->find($id);
        if (! $school) {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Data sekolah tidak ditemukan.');
        }

        $mouFile = trim((string) ($school['mou_file'] ?? ''));
        $driveLink = trim((string) ($school['mou_drive_link'] ?? ''));

        if ($mouFile !== '') {
            $fullPath = WRITEPATH . str_replace('/', DIRECTORY_SEPARATOR, $mouFile);
            if (is_file($fullPath)) {
                $filename = 'MOU-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($school['school_name'] ?? 'sekolah')) . '.pdf';
                return $this->response
                    ->setHeader('Content-Type', 'application/pdf')
                    ->setHeader('Content-Disposition', 'inline; filename="' . $filename . '"')
                    ->setBody(file_get_contents($fullPath));
            }
        }

        if ($driveLink !== '') {
            return redirect()->to($driveLink);
        }

        return redirect()->to(site_url('one-campus/schools'))->with('error', 'Dokumen MOU belum diupload untuk sekolah ini.');
    }

    public function saveOneCampusGdriveSettings()
    {
        $userRole = (string) session('user.role');
        if ($userRole !== 'Admin Sistem' && $userRole !== 'Super Admin') {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Hanya Admin Sistem / Super Admin yang berhak mengubah pengaturan Google Drive.');
        }

        $adminEmail = trim((string) $this->request->getPost('gdrive_admin_email'));
        $folderUrl = trim((string) $this->request->getPost('gdrive_mou_folder_url'));
        $folderName = trim((string) $this->request->getPost('gdrive_mou_folder_name'));
        $webhookUrl = trim((string) $this->request->getPost('gdrive_webhook_url'));
        $autoUpload = $this->request->getPost('gdrive_auto_upload_enabled') ? '1' : '0';

        if ($adminEmail !== '') {
            \App\Models\SystemSettingModel::setSetting('gdrive_admin_email', $adminEmail, 'Email Akun Google Drive Admin MOU');
        }
        if ($folderUrl !== '') {
            \App\Models\SystemSettingModel::setSetting('gdrive_mou_folder_url', $folderUrl, 'URL atau ID Folder Google Drive Penyimpanan MOU Sekolah');
        }
        if ($folderName !== '') {
            \App\Models\SystemSettingModel::setSetting('gdrive_mou_folder_name', $folderName, 'Nama Folder Google Drive Admin');
        }

        \App\Models\SystemSettingModel::setSetting('gdrive_webhook_url', $webhookUrl, 'URL Webhook Google Apps Script untuk Upload Langsung ke Drive');
        \App\Models\SystemSettingModel::setSetting('gdrive_auto_upload_enabled', $autoUpload, 'Status Aktif Otomatis Upload Langsung ke Google Drive');

        return redirect()->to(site_url('one-campus/schools'))->with('success', 'Pengaturan Google Drive Akun Admin berhasil disimpan.');
    }

    public function testOneCampusGdriveConnection()
    {
        $userRole = (string) session('user.role');
        if ($userRole !== 'Admin Sistem' && $userRole !== 'Super Admin') {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Hanya Admin Sistem / Super Admin yang berhak menguji koneksi Google Drive.');
        }

        $result = \App\Libraries\GoogleDriveUploadService::testConnection();
        if ($result['success']) {
            return redirect()->to(site_url('one-campus/schools'))->with('success', $result['message']);
        }

        return redirect()->to(site_url('one-campus/schools'))->with('error', $result['message']);
    }

    public function syncOneCampusSchoolToDrive(int $id)
    {
        $model = new OneCampusSchoolReportModel();
        $school = $model->find($id);
        if (! $school) {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Data sekolah tidak ditemukan.');
        }

        $mouFile = trim((string) ($school['mou_file'] ?? ''));
        if ($mouFile === '') {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'File MOU lokal belum diunggah untuk sekolah ini.');
        }

        $fullPath = WRITEPATH . str_replace('/', DIRECTORY_SEPARATOR, $mouFile);
        $safeName = 'MOU-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($school['npsn'] ?: $school['school_name'])) . '.pdf';
        $uploadResult = \App\Libraries\GoogleDriveUploadService::uploadFile($fullPath, $safeName);

        $returnUrl = $this->sanitizeOneCampusReturnUrl((string) ($this->request->getPost('return_url') ?? ''));
        $redirectBackOrReturn = static fn () => $returnUrl !== null
            ? redirect()->to(site_url(ltrim($returnUrl, '/')))
            : redirect()->back();

        if ($uploadResult['success'] && ! empty($uploadResult['drive_url'])) {
            $model->update($id, [
                'mou_drive_link' => $uploadResult['drive_url'],
                'mou_uploaded_at' => date('Y-m-d H:i:s'),
            ]);

            return $redirectBackOrReturn()->with('success', 'Dokumen MOU berhasil disinkronkan dan diunggah langsung ke Google Drive Admin!');
        }

        return $redirectBackOrReturn()->with('error', 'Gagal mengunggah ke Google Drive: ' . $uploadResult['message']);
    }

    private function canUploadOneCampusPmbData(): bool
    {
        $normRole = strtolower($this->normalizedRoleName((string) session('user.role')));

        return in_array($normRole, ['admin sistem', 'super admin', 'superadmin', 'admin'], true);
    }

    private function canVerifyOneCampusBjs(): bool
    {
        $normRole = strtolower($this->normalizedRoleName((string) session('user.role')));

        return in_array($normRole, ['administrasi', 'admin sistem', 'super admin', 'superadmin', 'admin'], true);
    }

    public function verifyOneCampusSchoolBjs(int $id)
    {
        $returnUrl = $this->sanitizeOneCampusReturnUrl((string) ($this->request->getPost('return_url') ?? ''));
        $redirectBackOrReturn = static fn () => $returnUrl !== null
            ? redirect()->to(site_url(ltrim($returnUrl, '/')))
            : redirect()->back();

        if (! $this->canVerifyOneCampusBjs()) {
            return $redirectBackOrReturn()->with('error', 'Hanya role Administrasi dan Superadmin yang berhak melakukan verifikasi program BJS.');
        }

        OneCampusSchoolReportModel::ensureBjsNotesTextColumnOnce();

        $model = new OneCampusSchoolReportModel();
        $report = $model->find($id);

        if (! $report) {
            return $redirectBackOrReturn()->with('error', 'Data sekolah penerima BJS tidak ditemukan.');
        }

        $currentStatus = (string) ($report['bjs_status'] ?? 'Belum Aktif');
        $targetAction = trim((string) ($this->request->getPost('bjs_action') ?: $this->request->getPost('action')));
        $notes = trim((string) $this->request->getPost('bjs_notes'));

        $newStatus = 'Aktif';
        if ($targetAction === 'revision') {
            $newStatus = 'Perlu Revisi';
        } elseif ($targetAction === 'unverify' || $targetAction === 'nonaktif' || ($targetAction === '' && $currentStatus === 'Aktif')) {
            $newStatus = 'Belum Aktif';
        }

        if ($newStatus === 'Perlu Revisi' && $notes === '') {
            return $redirectBackOrReturn()->with('error', 'Mohon isi komentar/catatan revisi BJS terlebih dahulu untuk pengunggah.');
        }

        $userId = (int) session('user.id');
        $userName = (string) (session('user.name') ?: 'Admin');

        if ($newStatus === 'Aktif') {
            $model->update($id, [
                'bjs_status' => 'Aktif',
                'bjs_verified_at' => date('Y-m-d H:i:s'),
                'bjs_verified_by' => $userId,
                'bjs_notes' => $notes !== '' ? $notes : null,
            ]);
            $msg = "Sukses! Program Beasiswa Juara Sekolah (BJS) untuk {$report['school_name']} telah BERHASIL DIVERIFIKASI dan DIAKTIFKAN oleh {$userName}!";
        } elseif ($newStatus === 'Perlu Revisi') {
            $model->update($id, [
                'bjs_status' => 'Perlu Revisi',
                'bjs_verified_at' => null,
                'bjs_verified_by' => null,
                'bjs_notes' => $notes,
            ]);

            $uploaderId = (int) ($report['created_by'] ?? 0);
            if ($uploaderId > 0) {
                try {
                    $uploaderExists = (new UserModel())->find($uploaderId);
                    if ($uploaderExists) {
                        $notifMsg = 'Revisi BJS Sixty School (' . ($report['school_name'] ?? 'Sekolah') . ') oleh ' . $userName . ': ' . $notes;
                        (new NotificationModel())->insert([
                            'user_id' => $uploaderId,
                            'type' => 'sixty-school',
                            'message' => mb_strlen($notifMsg) > 250 ? mb_substr($notifMsg, 0, 247) . '...' : $notifMsg,
                            'read_at' => null,
                        ]);
                    }
                } catch (\Throwable $e) {
                    // Non-blocking notification failure
                }
            }

            $msg = "Status BJS untuk {$report['school_name']} ditandai Perlu Revisi dengan komentar untuk pengunggah.";
        } else {
            $model->update($id, [
                'bjs_status' => 'Belum Aktif',
                'bjs_verified_at' => null,
                'bjs_verified_by' => null,
                'bjs_notes' => $notes !== '' ? $notes : null,
            ]);
            $msg = "Verifikasi program BJS untuk {$report['school_name']} telah dibatalkan (Status: Belum Aktif).";
        }

        return $redirectBackOrReturn()->with('success', $msg);
    }

    public function getAvailablePmbPeriods(): array
    {
        $defaultPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_pmb_period', 'Agustus 2026 - September 2027');

        // Daftar periode dasar (sedang berjalan dan sebelumnya)
        $basePeriods = [
            'Agustus 2026 - September 2027' => 'Agustus 2026 - September 2027',
            'September 2026 - September 2027' => 'September 2026 - September 2027',
            'September 2025 - September 2026' => 'September 2025 - September 2026',
            'September 2024 - September 2025' => 'September 2024 - September 2025',
        ];

        // Ambil klaster tambahan yang dibuat khusus oleh Superadmin
        $customJson = \App\Models\SystemSettingModel::getSetting('one_campus_custom_pmb_periods', '');
        if ($customJson !== '') {
            $customs = json_decode($customJson, true);
            if (is_array($customs)) {
                foreach ($customs as $cKey => $cLabel) {
                    if (is_string($cKey) && trim($cKey) !== '') {
                        $basePeriods[$cKey] = trim(preg_replace('/\s*\((?:Berjalan|Terbaru|Default)[^\)]*\)/i', '', (string) $cLabel));
                    }
                }
            }
        }

        // Hapus klaster yang telah dihapus oleh Superadmin
        $deletedJson = \App\Models\SystemSettingModel::getSetting('one_campus_deleted_pmb_periods', '[]');
        $deleted = json_decode($deletedJson, true);
        if (is_array($deleted)) {
            foreach ($deleted as $delPeriod) {
                if ($delPeriod !== $defaultPeriod) {
                    unset($basePeriods[$delPeriod]);
                }
            }
        }

        if (! isset($basePeriods[$defaultPeriod])) {
            $basePeriods = [$defaultPeriod => $defaultPeriod] + $basePeriods;
        }

        $periods = [];
        foreach ($basePeriods as $pKey => $pName) {
            $cleanName = trim(preg_replace('/\s*\((?:Berjalan|Terbaru|Default)[^\)]*\)/i', '', (string) $pName));
            if ($pKey === $defaultPeriod) {
                $periods[$pKey] = $cleanName . ' (Berjalan)';
            } else {
                $periods[$pKey] = $cleanName;
            }
        }

        return $periods;
    }

    public function storeOneCampusPmbCluster()
    {
        $userRole = (string) session('user.role');
        if ($userRole !== 'Admin Sistem' && $userRole !== 'Super Admin') {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Hanya Super Admin / Admin Sistem yang berhak membuat klasterisasi PMB baru.');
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
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Nama atau tahun periode klaster PMB baru wajib diisi.');
        }

        // Jika sebelumnya pernah dihapus, pulihkan dari daftar deleted
        $deletedJson = \App\Models\SystemSettingModel::getSetting('one_campus_deleted_pmb_periods', '[]');
        $deleted = json_decode($deletedJson, true);
        if (is_array($deleted) && in_array($periodName, $deleted, true)) {
            $deleted = array_values(array_filter($deleted, fn ($p) => $p !== $periodName));
            \App\Models\SystemSettingModel::setSetting('one_campus_deleted_pmb_periods', json_encode($deleted));
        }

        $customJson = \App\Models\SystemSettingModel::getSetting('one_campus_custom_pmb_periods', '');
        $customs = [];
        if ($customJson !== '') {
            $decoded = json_decode($customJson, true);
            if (is_array($decoded)) {
                $customs = $decoded;
            }
        }

        $customs[$periodName] = $periodName . ' (Terbaru)';
        \App\Models\SystemSettingModel::setSetting('one_campus_custom_pmb_periods', json_encode($customs));

        $setAsDefault = (bool) $this->request->getPost('set_as_default');
        if ($setAsDefault) {
            \App\Models\SystemSettingModel::setSetting('one_campus_default_pmb_period', $periodName, 'Klaster PMB default Sixty School');
        }

        return redirect()->to(site_url('one-campus/schools?pmb_period=' . urlencode($periodName)))
            ->with('success', 'Klasterisasi PMB baru "' . $periodName . '" berhasil dibuat' . ($setAsDefault ? ' dan dijadikan klaster default aktif!' : ' oleh Superadmin!'));
    }

    public function setDefaultOneCampusPmbCluster()
    {
        $userRole = (string) session('user.role');
        if ($userRole !== 'Admin Sistem' && $userRole !== 'Super Admin') {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Hanya Super Admin / Admin Sistem yang berhak mengubah klaster default.');
        }

        $period = trim((string) $this->request->getPost('pmb_period'));
        if ($period === '' || $period === 'all') {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Pilih klaster PMB yang valid untuk dijadikan default.');
        }

        // Jika klaster ini ada di deleted list, pulihkan
        $deletedJson = \App\Models\SystemSettingModel::getSetting('one_campus_deleted_pmb_periods', '[]');
        $deleted = json_decode($deletedJson, true);
        if (is_array($deleted) && in_array($period, $deleted, true)) {
            $deleted = array_values(array_filter($deleted, fn ($p) => $p !== $period));
            \App\Models\SystemSettingModel::setSetting('one_campus_deleted_pmb_periods', json_encode($deleted));
        }

        \App\Models\SystemSettingModel::setSetting('one_campus_default_pmb_period', $period, 'Klaster PMB default Sixty School');

        return redirect()->to(site_url('one-campus/schools?pmb_period=' . urlencode($period)))
            ->with('success', 'Klaster "' . $period . '" berhasil disetel sebagai klaster default Sixty School.');
    }

    public function deleteOneCampusPmbCluster()
    {
        $userRole = (string) session('user.role');
        if ($userRole !== 'Admin Sistem' && $userRole !== 'Super Admin') {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Hanya Super Admin / Admin Sistem yang berhak menghapus klaster.');
        }

        $period = trim((string) $this->request->getPost('pmb_period'));
        if ($period === '' || $period === 'all') {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Pilih klaster PMB yang valid untuk dihapus.');
        }

        $defaultPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_pmb_period', 'Agustus 2026 - September 2027');
        if ($defaultPeriod === $period) {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Klaster default berjalan aktif tidak dapat dihapus. Silakan setel klaster lain sebagai default terlebih dahulu.');
        }

        // 1. Hapus dari custom_pmb_periods jika terdaftar
        $customJson = \App\Models\SystemSettingModel::getSetting('one_campus_custom_pmb_periods', '');
        $customs = $customJson !== '' ? json_decode($customJson, true) : [];
        if (is_array($customs) && isset($customs[$period])) {
            unset($customs[$period]);
            \App\Models\SystemSettingModel::setSetting('one_campus_custom_pmb_periods', json_encode($customs));
        }

        // 2. Tambahkan ke daftar deleted_pmb_periods sehingga klaster bawaan/dasar juga benar-benar terhapus
        $deletedJson = \App\Models\SystemSettingModel::getSetting('one_campus_deleted_pmb_periods', '[]');
        $deleted = json_decode($deletedJson, true);
        if (! is_array($deleted)) {
            $deleted = [];
        }
        if (! in_array($period, $deleted, true)) {
            $deleted[] = $period;
            \App\Models\SystemSettingModel::setSetting('one_campus_deleted_pmb_periods', json_encode(array_values($deleted)));
        }

        // 3. Pindahkan sekolah dan siswa yang berada di klaster yang dihapus ke klaster default aktif
        (new OneCampusSchoolReportModel())
            ->where('pmb_period', $period)
            ->set(['pmb_period' => $defaultPeriod])
            ->update();

        (new \App\Models\OneCampusPmbStudentModel())
            ->where('pmb_period', $period)
            ->set(['pmb_period' => $defaultPeriod])
            ->update();

        return redirect()->to(site_url('one-campus/schools?pmb_period=' . urlencode($defaultPeriod)))
            ->with('success', 'Klaster PMB "' . $period . '" berhasil dihapus.');
    }

    /* =========================================================================
     * KLASTERISASI PROGRAM ONE CAMPUS FIVE SPANDUK
     * ========================================================================= */
    public function getAvailableBannerPeriods(): array
    {
        $defaultPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_banner_period', 'Tahun 2026');

        $basePeriods = [
            'Tahun 2026' => 'Tahun 2026 (Periode Berjalan)',
            'Tahun 2025' => 'Tahun 2025',
            'Tahun 2024' => 'Tahun 2024',
        ];

        $customJson = \App\Models\SystemSettingModel::getSetting('one_campus_custom_banner_periods', '');
        if ($customJson !== '') {
            $customs = json_decode($customJson, true);
            if (is_array($customs)) {
                foreach ($customs as $cKey => $cLabel) {
                    if (is_string($cKey) && trim($cKey) !== '') {
                        $basePeriods[$cKey] = trim(preg_replace('/\s*\((?:Berjalan|Terbaru|Default)[^\)]*\)/i', '', (string) $cLabel));
                    }
                }
            }
        }

        // Hapus klaster spanduk yang telah dihapus oleh Superadmin
        $deletedJson = \App\Models\SystemSettingModel::getSetting('one_campus_deleted_banner_periods', '[]');
        $deleted = json_decode($deletedJson, true);
        if (is_array($deleted)) {
            foreach ($deleted as $delPeriod) {
                if ($delPeriod !== $defaultPeriod) {
                    unset($basePeriods[$delPeriod]);
                }
            }
        }

        if (! isset($basePeriods[$defaultPeriod])) {
            $basePeriods = [$defaultPeriod => $defaultPeriod] + $basePeriods;
        }

        $periods = [];
        foreach ($basePeriods as $pKey => $pName) {
            $cleanName = trim(preg_replace('/\s*\((?:Berjalan|Terbaru|Default)[^\)]*\)/i', '', (string) $pName));
            if ($pKey === $defaultPeriod) {
                $periods[$pKey] = $cleanName . ' (Berjalan)';
            } else {
                $periods[$pKey] = $cleanName;
            }
        }

        return $periods;
    }

    public function storeOneCampusBannerCluster()
    {
        $userRole = (string) session('user.role');
        if ($userRole !== 'Admin Sistem' && $userRole !== 'Super Admin') {
            return redirect()->to(site_url('one-campus/banners'))->with('error', 'Hanya Super Admin / Admin Sistem yang berhak membuat klasterisasi Spanduk baru.');
        }

        $periodName = trim((string) $this->request->getPost('banner_period_name'));
        $year = (int) $this->request->getPost('banner_year');

        if ($periodName === '' && $year > 2000) {
            $periodName = "Tahun {$year}";
        }

        if ($periodName === '') {
            return redirect()->to(site_url('one-campus/banners'))->with('error', 'Nama atau tahun klaster Spanduk baru wajib diisi.');
        }

        // Jika sebelumnya pernah dihapus, pulihkan dari daftar deleted
        $deletedJson = \App\Models\SystemSettingModel::getSetting('one_campus_deleted_banner_periods', '[]');
        $deleted = json_decode($deletedJson, true);
        if (is_array($deleted) && in_array($periodName, $deleted, true)) {
            $deleted = array_values(array_filter($deleted, fn ($p) => $p !== $periodName));
            \App\Models\SystemSettingModel::setSetting('one_campus_deleted_banner_periods', json_encode($deleted));
        }

        $customJson = \App\Models\SystemSettingModel::getSetting('one_campus_custom_banner_periods', '');
        $customs = $customJson !== '' ? json_decode($customJson, true) : [];
        if (!is_array($customs)) $customs = [];

        $customs[$periodName] = $periodName . ' (Terbaru)';
        \App\Models\SystemSettingModel::setSetting('one_campus_custom_banner_periods', json_encode($customs));

        $setAsDefault = (bool) $this->request->getPost('set_as_default');
        if ($setAsDefault) {
            \App\Models\SystemSettingModel::setSetting('one_campus_default_banner_period', $periodName, 'Klaster Spanduk default Five Spanduk');
        }

        return redirect()->to(site_url('one-campus/banners?banner_period=' . urlencode($periodName)))
            ->with('success', 'Klasterisasi Spanduk baru "' . $periodName . '" berhasil dibuat' . ($setAsDefault ? ' dan dijadikan klaster default aktif berjalan!' : '!'));
    }

    public function setDefaultOneCampusBannerCluster()
    {
        $userRole = (string) session('user.role');
        if ($userRole !== 'Admin Sistem' && $userRole !== 'Super Admin') {
            return redirect()->to(site_url('one-campus/banners'))->with('error', 'Hanya Super Admin / Admin Sistem yang berhak mengubah klaster default.');
        }

        $period = trim((string) $this->request->getPost('banner_period'));
        if ($period === '' || $period === 'all') {
            return redirect()->to(site_url('one-campus/banners'))->with('error', 'Pilih klaster Spanduk yang valid untuk dijadikan default.');
        }

        // Jika ada di deleted list, pulihkan
        $deletedJson = \App\Models\SystemSettingModel::getSetting('one_campus_deleted_banner_periods', '[]');
        $deleted = json_decode($deletedJson, true);
        if (is_array($deleted) && in_array($period, $deleted, true)) {
            $deleted = array_values(array_filter($deleted, fn ($p) => $p !== $period));
            \App\Models\SystemSettingModel::setSetting('one_campus_deleted_banner_periods', json_encode($deleted));
        }

        \App\Models\SystemSettingModel::setSetting('one_campus_default_banner_period', $period, 'Klaster Spanduk default Five Spanduk');

        return redirect()->to(site_url('one-campus/banners?banner_period=' . urlencode($period)))
            ->with('success', 'Klaster "' . $period . '" berhasil disetel sebagai klaster default Five Spanduk (waktu berjalan).');
    }

    public function deleteOneCampusBannerCluster()
    {
        $userRole = (string) session('user.role');
        if ($userRole !== 'Admin Sistem' && $userRole !== 'Super Admin') {
            return redirect()->to(site_url('one-campus/banners'))->with('error', 'Hanya Super Admin / Admin Sistem yang berhak menghapus klaster.');
        }

        $period = trim((string) $this->request->getPost('banner_period'));
        if ($period === '' || $period === 'all') {
            return redirect()->to(site_url('one-campus/banners'))->with('error', 'Pilih klaster Spanduk yang valid untuk dihapus.');
        }

        $defaultPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_banner_period', 'Tahun 2026');
        if ($defaultPeriod === $period) {
            return redirect()->to(site_url('one-campus/banners'))->with('error', 'Klaster default aktif tidak dapat dihapus. Silakan setel klaster lain sebagai default terlebih dahulu.');
        }

        // 1. Hapus dari custom_banner_periods
        $customJson = \App\Models\SystemSettingModel::getSetting('one_campus_custom_banner_periods', '');
        $customs = $customJson !== '' ? json_decode($customJson, true) : [];
        if (is_array($customs) && isset($customs[$period])) {
            unset($customs[$period]);
            \App\Models\SystemSettingModel::setSetting('one_campus_custom_banner_periods', json_encode($customs));
        }

        // 2. Tambahkan ke deleted_banner_periods
        $deletedJson = \App\Models\SystemSettingModel::getSetting('one_campus_deleted_banner_periods', '[]');
        $deleted = json_decode($deletedJson, true);
        if (! is_array($deleted)) {
            $deleted = [];
        }
        if (! in_array($period, $deleted, true)) {
            $deleted[] = $period;
            \App\Models\SystemSettingModel::setSetting('one_campus_deleted_banner_periods', json_encode(array_values($deleted)));
        }

        // 3. Pindahkan spanduk ke defaultPeriod
        (new OneCampusBannerReportModel())
            ->where('banner_period', $period)
            ->set(['banner_period' => $defaultPeriod])
            ->update();

        return redirect()->to(site_url('one-campus/banners?banner_period=' . urlencode($defaultPeriod)))
            ->with('success', 'Klaster Spanduk "' . $period . '" berhasil dihapus.');
    }

    public function downloadOneCampusPmbTemplate()
    {
        if (! $this->canUploadOneCampusPmbData()) {
            return redirect()->to(site_url('one-campus/schools'))
                ->with('error', 'Hanya Admin yang berhak mengunduh template data Pendaftar & Mahasiswa Daftar Ulang.');
        }

        $studentRows = [
            [
                'No',
                'Nama Mahasiswa',
                'Asal Sekolah',
                'NPSN',
                'Kode Kampus',
                'Kode UBSI',
                'Kampus',
                'Program Studi',
                'No Pendaftaran',
                'Tgl.Reg',
                'No HP / WhatsApp',
                'Email',
                'Status',
            ],
            [
                '1',
                'Ahmad Fauzi Pratama',
                'SMAN 1 Cibinong',
                '20201234',
                'D2',
                '01',
                'Margonda',
                'Sistem Informasi (S1)',
                'PMB-2026-0012',
                '2026-10-12',
                '081234567890',
                'ahmad.fauzi@gmail.com',
                'Mahasiswa Baru (Daftar Ulang)',
            ],
            [
                '2',
                'Siti Nurhaliza',
                'SMKN 1 Bogor',
                '20205678',
                'A1',
                '02',
                'Fatmawati',
                'Teknologi Informasi (S1)',
                'PMB-2026-0034',
                '2026-10-15',
                '085678901234',
                'siti.nurhaliza@gmail.com',
                'Pendaftar (Proses PMB)',
            ],
            [
                '3',
                'Budi Santoso',
                'SMA PGRI 1 Bekasi',
                '20209988',
                'E1',
                '04',
                'Bekasi',
                'Manajemen Bisnis (S1)',
                'PMB-2026-0078',
                '2026-10-18',
                '087812345678',
                'budi.santoso@yahoo.com',
                'Pendaftar',
            ],
            [
                '4',
                'Rizky Ramadhan',
                'SMAN 38 Jakarta',
                '20101122',
                'A1',
                '02',
                'Fatmawati',
                'Ilmu Komputer (S1)',
                'PMB-2026-0099',
                '2026-10-20',
                '081399887766',
                'rizky.ramadhan@gmail.com',
                'Mahasiswa Baru (Daftar Ulang)',
            ],
            [
                '5',
                'Dewi Lestari',
                'SMAN 1 Bogor',
                '20203344',
                'H2',
                '39',
                'Bogor A',
                'Sistem Informasi (S1)',
                'PMB-2026-0105',
                '2026-10-21',
                '081277665544',
                'dewi.lestari@gmail.com',
                'Mahasiswa Baru (Daftar Ulang)',
            ],
        ];

        $campusMap = $this->getOfficialCampusCodeMap();
        $referenceRows = [
            ['No', 'Kode UBSI', 'Kampus', 'Kode Kampus'],
        ];
        foreach ($campusMap as $cm) {
            $referenceRows[] = [
                (string) $cm['no'],
                (string) $cm['kode_ubsi'],
                (string) $cm['campus'],
                (string) $cm['kode_kampus'],
            ];
        }

        $sheets = [
            'Data Mahasiswa PMB' => $studentRows,
            'Referensi Kode Kampus' => $referenceRows,
        ];

        $filename = 'template-upload-data-pmb-sekolah.xlsx';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($this->xlsxFromMultiSheets($sheets));
    }

    public function uploadOneCampusPmbExcel()
    {
        if (! $this->canUploadOneCampusPmbData()) {
            return redirect()->to(site_url('one-campus/schools'))
                ->with('error', 'Hanya Admin yang berhak mengunggah data Pendaftar & Mahasiswa Daftar Ulang.');
        }

        $file = $this->request->getFile('pmb_file');
        if (! $file || ! $file->isValid()) {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'File data PMB (Excel / PDF) belum dipilih atau file rusak.');
        }

        $extension = strtolower($file->getClientExtension() ?: pathinfo($file->getClientName(), PATHINFO_EXTENSION));
        if (! in_array($extension, ['xlsx', 'csv', 'xls', 'pdf'], true)) {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Format file harus berupa Excel (.xlsx/.xls/.csv) atau PDF (.pdf).');
        }

        if ($file->getSize() > 15 * 1024 * 1024) {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Ukuran file upload maksimal 15 MB.');
        }

        $pmbPeriod = trim((string) $this->request->getPost('pmb_period'));
        if ($pmbPeriod === '') {
            $pmbPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_pmb_period', 'Agustus 2026 - September 2027');
        }

        $defaultCampusId = (int) ($this->request->getPost('campus_id') ?: 0) ?: null;
        $defaultSchoolId = (int) ($this->request->getPost('default_school_id') ?: 0) ?: null;
        $defaultStage = trim((string) ($this->request->getPost('default_stage') ?? ''));
        if (! in_array($defaultStage, ['pendaftar', 'daftar_ulang'], true)) {
            $defaultStage = '';
        }

        $schoolModel = new \App\Models\OneCampusSchoolReportModel();
        $defaultSchool = $defaultSchoolId ? $schoolModel->find($defaultSchoolId) : null;
        if ($defaultSchool && $defaultCampusId === null && ! empty($defaultSchool['campus_id'])) {
            $defaultCampusId = (int) $defaultSchool['campus_id'];
        }

        $normalizedRows = [];
        if ($extension === 'pdf') {
            try {
                $normalizedRows = (new \App\Libraries\PmbPdfParserService())->extractRowsFromPdf($file->getTempName());
            } catch (\Throwable $err) {
                log_message('error', 'Error reading PMB PDF: ' . $err->getMessage());
                return redirect()->to(site_url('one-campus/schools'))->with('error', 'Gagal membaca file PDF: ' . $err->getMessage());
            }
        } else {
            try {
                $rows = $extension === 'csv'
                    ? $this->readEventCsvRows($file->getTempName())
                    : $this->readEventXlsxRows($file->getTempName());
            } catch (\Throwable $err) {
                log_message('error', 'Error reading PMB Excel: ' . $err->getMessage());
                return redirect()->to(site_url('one-campus/schools'))->with('error', 'Gagal membaca file Excel. Pastikan file valid: ' . $err->getMessage());
            }

            if (count($rows) < 2) {
                return redirect()->to(site_url('one-campus/schools'))->with('error', 'File Excel kosong atau tidak memiliki baris data.');
            }

            $headerRowIdx = 0;
            $colIndex = [];
            $scanLimit = min(20, count($rows));
            for ($rIdx = 0; $rIdx < $scanLimit; $rIdx++) {
                $candidateMap = $this->mapOneCampusPmbHeaderRow($rows[$rIdx]);
                if (isset($candidateMap['student_name']) && (count($candidateMap) >= 2 || isset($candidateMap['school_name']) || isset($candidateMap['npsn']))) {
                    $headerRowIdx = $rIdx;
                    $colIndex = $candidateMap;
                    break;
                }
            }

            if ($colIndex === []) {
                $colIndex = $this->mapOneCampusPmbHeaderRow($rows[0]);
            }

            if (! isset($colIndex['student_name']) || (! isset($colIndex['school_name']) && ! $defaultSchool)) {
                return redirect()->to(site_url('one-campus/schools'))->with('error', 'Kolom Wajib "Nama Mahasiswa" dan "Asal Sekolah" tidak ditemukan (atau pilih Sekolah Target bila file hanya berisi data 1 sekolah).');
            }

            for ($i = $headerRowIdx + 1; $i < count($rows); $i++) {
                $row = $rows[$i];
                $hasContent = false;
                foreach ($row as $cellVal) {
                    if (trim((string) $cellVal) !== '') {
                        $hasContent = true;
                        break;
                    }
                }
                if (! $hasContent) {
                    continue;
                }

                $val = static fn (string $key): string => isset($colIndex[$key]) ? trim((string) ($row[$colIndex[$key]] ?? '')) : '';
                $normalizedRows[] = [
                    'student_name' => $val('student_name'),
                    'school_name' => $val('school_name'),
                    'npsn' => $val('npsn'),
                    'city' => $val('city'),
                    'kontak' => $val('kontak'),
                    'student_phone' => $val('student_phone'),
                    'student_email' => $val('student_email'),
                    'pmb_period' => $val('pmb_period'),
                    'kampus_jurusan' => $val('kampus_jurusan'),
                    'campus' => $val('campus'),
                    'kode_ubsi' => $val('kode_ubsi'),
                    'campus_code' => $val('campus_code'),
                    'study_program' => $val('study_program'),
                    'registration_no' => $val('registration_no'),
                    'registered_at' => $val('registered_at'),
                    'status' => $val('status'),
                ];
            }
        }

        if ($normalizedRows === []) {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Tidak ada baris data mahasiswa yang valid di dalam file tersebut.');
        }

        \App\Models\OneCampusPmbStudentModel::ensureRegisteredAtColumnOnce();
        $studentModel = new \App\Models\OneCampusPmbStudentModel();
        $campuses = (new \App\Models\CampusModel())->findAll();
        $batchName = 'Import ' . strtoupper($extension) . ' ' . date('Y-m-d H:i');
        $userId = (int) (session('user.id') ?: 1);

        $insertedCount = 0;
        $updatedCount = 0;
        $skippedNoSchoolCount = 0;
        $affectedSchoolIds = [];
        $affectedSchoolLabels = [];
        $clusterSchoolsCache = [];

        foreach ($normalizedRows as $item) {
            $studentName = trim((string) ($item['student_name'] ?? ''));
            if ($studentName === '') {
                continue;
            }

            $schoolName = trim((string) ($item['school_name'] ?? ''));
            $npsn = trim((string) ($item['npsn'] ?? ''));
            if ($schoolName === '' && $defaultSchool) {
                $schoolName = trim((string) ($defaultSchool['school_name'] ?? ''));
                if ($npsn === '') {
                    $npsn = trim((string) ($defaultSchool['npsn'] ?? ''));
                }
            }
            if ($schoolName === '') {
                $skippedNoSchoolCount++;
                continue;
            }

            $rawItemPeriod = trim((string) ($item['pmb_period'] ?? ''));
            $isFullCluster = $rawItemPeriod !== '' && (bool) preg_match('/202\d\s*[-–]\s*.*202\d/', $rawItemPeriod);
            $schoolClusterPeriod = $isFullCluster ? $rawItemPeriod : $pmbPeriod;
            $studentPeriodDisplay = $rawItemPeriod !== '' ? $rawItemPeriod : $schoolClusterPeriod;

            // Parse Kontak (combined HP & email) if present and normalize Excel leading-zero stripped phones
            $kontakParsed = $this->parseKontakField((string) ($item['kontak'] ?? ''));
            $phone = trim((string) ($item['student_phone'] ?? '')) ?: $kontakParsed['phone'];
            $phone = preg_replace('/\s+/', '', $phone) ?? $phone;
            if (preg_match('/^8\d{7,12}$/', $phone)) {
                $phone = '0' . $phone;
            }
            $email = trim((string) ($item['student_email'] ?? '')) ?: $kontakParsed['email'];

            // Parse combined Kampus/Jurusan field if explicit campus/study_program missing
            $rawKampusJurusan = trim((string) ($item['kampus_jurusan'] ?? ''));
            $rawCampus = trim((string) ($item['campus'] ?? ''));
            $prodi = trim((string) ($item['study_program'] ?? ''));
            if ($rawKampusJurusan !== '' && ($rawCampus === '' || $prodi === '')) {
                $kjParsed = $this->parseKampusJurusanField($rawKampusJurusan, $campuses);
                if ($rawCampus === '') {
                    $rawCampus = $kjParsed['campus_raw'];
                }
                if ($prodi === '') {
                    $prodi = $kjParsed['study_program'];
                }
            }

            $regNo = trim((string) ($item['registration_no'] ?? '')) ?: null;
            $registeredAt = $this->normalizeImportDate((string) ($item['registered_at'] ?? ''));
            $status = trim((string) ($item['status'] ?? ''));
            if ($status === '') {
                $status = match ($defaultStage) {
                    'pendaftar' => 'Pendaftar (Proses PMB)',
                    'daftar_ulang' => 'Mahasiswa Baru (Daftar Ulang)',
                    default => 'Mahasiswa Baru (Daftar Ulang)',
                };
            }

            $rowKodeUbsi = trim((string) ($item['kode_ubsi'] ?? ''));
            $rowCampusCode = trim((string) ($item['campus_code'] ?? ''));
            if ($rowKodeUbsi === '' && $rowCampusCode !== '' && preg_match('/^(\d{1,3})\s*[-_\/]\s*([A-Za-z0-9]+)$/', $rowCampusCode, $cm)) {
                $rowKodeUbsi = $cm[1];
            }
            $matchedCampus = $this->matchOneCampusByHints($campuses, $rowKodeUbsi, $rowCampusCode, $rawCampus, $defaultCampusId);

            $campusId = $matchedCampus ? (int) $matchedCampus['id'] : null;
            $savedKodeUbsi = ($matchedCampus && ! empty($matchedCampus['kode_ubsi'])) ? $matchedCampus['kode_ubsi'] : ($rowKodeUbsi ?: null);
            $savedCampusCode = ($matchedCampus && ! empty($matchedCampus['campus_code'])) ? $matchedCampus['campus_code'] : ($rowCampusCode ?: null);

            // Match school report against full Klaster PMB (preferring BJS Aktif, NPSN, normalized name, and campus)
            if (! isset($clusterSchoolsCache[$schoolClusterPeriod])) {
                $clusterSchoolsCache[$schoolClusterPeriod] = $schoolModel
                    ->where('pmb_period', $schoolClusterPeriod)
                    ->findAll();
            }

            $school = null;
            if ($defaultSchool && trim((string) ($item['school_name'] ?? '')) === '') {
                $school = $defaultSchool;
            }
            if (! $school) {
                $school = $this->findBestMatchingOneCampusSchool(
                    $clusterSchoolsCache[$schoolClusterPeriod],
                    $npsn,
                    $schoolName,
                    $campusId
                );
            }

            $itemCity = trim((string) ($item['city'] ?? ''));
            if ($school) {
                $schoolReportId = (int) $school['id'];
                $schoolUpdates = [];
                if ($campusId !== null && empty($school['campus_id'])) {
                    $schoolUpdates['campus_id'] = $campusId;
                    $school['campus_id'] = $campusId;
                }
                $curSchoolNpsn = trim((string) ($school['npsn'] ?? ''));
                if ($npsn !== '' && ($curSchoolNpsn === '' || $curSchoolNpsn === '-')) {
                    $schoolUpdates['npsn'] = $npsn;
                    $school['npsn'] = $npsn;
                }
                if ($schoolUpdates !== []) {
                    $schoolModel->update($schoolReportId, $schoolUpdates);
                }
                $affectedSchoolLabels[$schoolReportId] = (string) ($school['school_name'] ?? $schoolName)
                    . ' (' . ((string) ($school['bjs_status'] ?? '') === 'Aktif' ? 'BJS Aktif' : ((string) ($school['bjs_status'] ?? 'Belum Aktif'))) . ')';
            } else {
                $newSchoolRow = [
                    'school_name' => $schoolName,
                    'npsn' => $npsn !== '' ? $npsn : null,
                    'city' => $itemCity !== '' ? $itemCity : null,
                    'pmb_period' => $schoolClusterPeriod,
                    'campus_id' => $campusId,
                    'school_type' => 'SMA',
                    'school_status' => 'Negeri',
                    'teacher_name' => 'Kepala Sekolah',
                    'phone' => $phone !== '' ? $phone : '-',
                    'position' => 'Kepala Sekolah',
                    'status' => 'Aktif',
                    'bjs_status' => 'Belum Aktif',
                    'pmb_count' => 0,
                    'created_by' => $userId,
                ];
                $schoolReportId = (int) $schoolModel->insert($newSchoolRow, true);
                $newSchoolRow['id'] = $schoolReportId;
                $clusterSchoolsCache[$schoolClusterPeriod][] = $newSchoolRow;
                $affectedSchoolLabels[$schoolReportId] = $schoolName . ' (Belum Aktif)';
            }

            $affectedSchoolIds[$schoolReportId] = true;

            // Duplicate-safe upsert within same school_report_id
            $existing = null;
            if ($regNo !== null) {
                $existing = $studentModel
                    ->where('school_report_id', $schoolReportId)
                    ->where('registration_no', $regNo)
                    ->first();
            }
            if (! $existing) {
                $candidates = $studentModel
                    ->where('school_report_id', $schoolReportId)
                    ->where('pmb_period', $studentPeriodDisplay)
                    ->findAll();
                foreach ($candidates as $cand) {
                    if (strcasecmp(trim((string) ($cand['student_name'] ?? '')), $studentName) === 0) {
                        $existing = $cand;
                        break;
                    }
                }
            }

            $payload = [
                'school_report_id' => $schoolReportId,
                'school_name' => $schoolName,
                'npsn' => $npsn !== '' ? $npsn : null,
                'pmb_period' => $studentPeriodDisplay,
                'student_name' => $studentName,
                'registration_no' => $regNo,
                'registered_at' => $registeredAt ?: ($existing['registered_at'] ?? null),
                'student_phone' => $phone !== '' ? $phone : ($existing['student_phone'] ?? null),
                'student_email' => $email !== '' ? $email : ($existing['student_email'] ?? null),
                'study_program' => $prodi !== '' ? $prodi : ($existing['study_program'] ?? null),
                'campus_id' => $campusId ?? ($existing['campus_id'] ?? null),
                'kode_ubsi' => $savedKodeUbsi ?: ($existing['kode_ubsi'] ?? null),
                'campus_code' => $savedCampusCode ?: ($existing['campus_code'] ?? null),
                'status' => $status,
                'batch_name' => $batchName,
            ];

            if ($existing) {
                $studentModel->update((int) $existing['id'], $payload);
                $updatedCount++;
            } else {
                $payload['created_by'] = $userId;
                $studentModel->insert($payload);
                $insertedCount++;
            }
        }

        // Recalculate total PMB count for all affected schools
        foreach (array_keys($affectedSchoolIds) as $schId) {
            $totalCount = $studentModel->where('school_report_id', $schId)->countAllResults();
            $schoolModel->update($schId, ['pmb_count' => $totalCount]);
        }

        $this->reconcileOrphanedOneCampusStudents($pmbPeriod);

        if ($insertedCount === 0 && $updatedCount === 0 && $skippedNoSchoolCount > 0) {
            return redirect()->to(site_url('one-campus/schools'))
                ->with('error', "Ditemukan {$skippedNoSchoolCount} baris data mahasiswa di file, tetapi nama Asal Sekolah tidak terdeteksi. Pilih 'Sekolah Target' pada form upload atau pastikan kolom Asal Sekolah terisi.");
        }

        $schoolCount = count($affectedSchoolIds);
        $labelPreview = array_slice(array_values($affectedSchoolLabels), 0, 6);
        $labelText = $labelPreview !== []
            ? ' [' . implode(', ', $labelPreview) . (count($affectedSchoolLabels) > 6 ? ', +' . (count($affectedSchoolLabels) - 6) . ' lainnya' : '') . ']'
            : '';

        return redirect()->to(site_url('one-campus/schools?pmb_period=' . urlencode($pmbPeriod) . '&sort=du_desc'))
            ->with('success', "Sukses! {$insertedCount} data baru ditambahkan dan {$updatedCount} data diperbarui untuk {$schoolCount} sekolah{$labelText} (klaster {$pmbPeriod}).");
    }

    private function normalizeSchoolNameForMatch(string $name): string
    {
        $clean = strtoupper(trim(preg_replace('/[.,\-]+/', ' ', $name) ?? $name));
        $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;
        $clean = preg_replace([
            '/^SMK\s*N(?:EGERI)?\b/',
            '/^SMA\s*N(?:EGERI)?\b/',
            '/^MA\s*N(?:EGERI)?\b/',
            '/^SMK\s*S(?:WASTA)?\b/',
            '/^SMA\s*S(?:WASTA)?\b/',
        ], [
            'SMK NEGERI',
            'SMA NEGERI',
            'MA NEGERI',
            'SMK',
            'SMA',
        ], $clean) ?? $clean;

        return trim($clean);
    }

    /**
     * Rank matching schools in the target PMB cluster, always prioritizing BJS Aktif rows, exact NPSN, and normalized name.
     *
     * @param  array<int, array<string, mixed>>  $candidates
     * @return array<string, mixed>|null
     */
    private function findBestMatchingOneCampusSchool(array $candidates, string $npsn, string $schoolName, ?int $campusId): ?array
    {
        $cleanNpsn = trim($npsn);
        if ($cleanNpsn === '-') {
            $cleanNpsn = '';
        }
        $cleanSchoolName = trim($schoolName);
        $targetNorm = $cleanSchoolName !== '' ? $this->normalizeSchoolNameForMatch($cleanSchoolName) : '';

        $best = null;
        $bestScore = -1;

        foreach ($candidates as $cand) {
            $candNpsn = trim((string) ($cand['npsn'] ?? ''));
            if ($candNpsn === '-') {
                $candNpsn = '';
            }
            $candName = trim((string) ($cand['school_name'] ?? ''));
            $candNorm = $candName !== '' ? $this->normalizeSchoolNameForMatch($candName) : '';

            $npsnMatched = $cleanNpsn !== '' && $candNpsn === $cleanNpsn;
            $exactNameMatched = $cleanSchoolName !== '' && strcasecmp($candName, $cleanSchoolName) === 0;
            $normNameMatched = $targetNorm !== '' && $candNorm === $targetNorm;

            if (! $npsnMatched && ! $exactNameMatched && ! $normNameMatched) {
                continue;
            }

            $score = 0;
            if ((string) ($cand['bjs_status'] ?? '') === 'Aktif') {
                $score += 1000;
            }
            if ($npsnMatched) {
                $score += 200;
            }
            if ($exactNameMatched) {
                $score += 100;
            } elseif ($normNameMatched) {
                $score += 80;
            }
            if ($campusId !== null && (int) ($cand['campus_id'] ?? 0) === $campusId) {
                $score += 50;
            }
            if (! empty($cand['mou_file']) || ! empty($cand['mou_drive_link'])) {
                $score += 20;
            }

            if ($best === null || $score > $bestScore || ($score === $bestScore && (int) ($cand['id'] ?? 0) > (int) ($best['id'] ?? 0))) {
                $best = $cand;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * Re-assign student rows to a target school report while deduplicating against existing students on that target.
     *
     * @param  array<int, object>  $studentsToMove
     */
    private function reassignOneCampusStudentsToSchool(array $studentsToMove, int $targetSchoolId, ?string $fallbackNpsn = null): int
    {
        if ($studentsToMove === [] || $targetSchoolId <= 0) {
            return 0;
        }

        $existingOnTarget = \Illuminate\Support\Facades\DB::table('one_campus_pmb_students')
            ->select('id', 'registration_no', 'student_name', 'pmb_period')
            ->where('school_report_id', $targetSchoolId)
            ->get();

        $seenRegNos = [];
        $seenNamePeriods = [];
        foreach ($existingOnTarget as $ex) {
            $reg = strtoupper(trim((string) ($ex->registration_no ?? '')));
            if ($reg !== '' && $reg !== '-') {
                $seenRegNos[$reg] = true;
            }
            $nameKey = strtolower(trim((string) ($ex->student_name ?? ''))) . '|' . strtolower(trim((string) ($ex->pmb_period ?? '')));
            if ($nameKey !== '|') {
                $seenNamePeriods[$nameKey] = true;
            }
        }

        $movedCount = 0;
        $bestNpsn = trim((string) ($fallbackNpsn ?? ''));
        foreach ($studentsToMove as $st) {
            $stId = (int) ($st->id ?? 0);
            if ($stId <= 0) {
                continue;
            }

            if ($bestNpsn === '' || $bestNpsn === '-') {
                $stNpsn = trim((string) ($st->npsn ?? ''));
                if ($stNpsn !== '' && $stNpsn !== '-') {
                    $bestNpsn = $stNpsn;
                }
            }

            $reg = strtoupper(trim((string) ($st->registration_no ?? '')));
            $nameKey = strtolower(trim((string) ($st->student_name ?? ''))) . '|' . strtolower(trim((string) ($st->pmb_period ?? '')));

            $isDuplicate = ($reg !== '' && $reg !== '-' && isset($seenRegNos[$reg]))
                || ($nameKey !== '|' && isset($seenNamePeriods[$nameKey]));

            if ($isDuplicate) {
                \Illuminate\Support\Facades\DB::table('one_campus_pmb_students')
                    ->where('id', $stId)
                    ->delete();
                continue;
            }

            \Illuminate\Support\Facades\DB::table('one_campus_pmb_students')
                ->where('id', $stId)
                ->update(['school_report_id' => $targetSchoolId]);

            if ($reg !== '' && $reg !== '-') {
                $seenRegNos[$reg] = true;
            }
            if ($nameKey !== '|') {
                $seenNamePeriods[$nameKey] = true;
            }
            $movedCount++;
        }

        $targetRow = \Illuminate\Support\Facades\DB::table('one_campus_school_reports')
            ->select('id', 'npsn')
            ->where('id', $targetSchoolId)
            ->first();

        if ($targetRow) {
            $totalCount = \Illuminate\Support\Facades\DB::table('one_campus_pmb_students')
                ->where('school_report_id', $targetSchoolId)
                ->count();
            $updates = ['pmb_count' => $totalCount];
            $curNpsn = trim((string) ($targetRow->npsn ?? ''));
            if ($bestNpsn !== '' && $bestNpsn !== '-' && ($curNpsn === '' || $curNpsn === '-')) {
                $updates['npsn'] = $bestNpsn;
            }
            \Illuminate\Support\Facades\DB::table('one_campus_school_reports')
                ->where('id', $targetSchoolId)
                ->update($updates);
        }

        return $movedCount;
    }

    /**
     * Automatically reconnect orphaned PMB students whose parent school_report_id was deleted (e.g., duplicate cleanup).
     */
    private function reconcileOrphanedOneCampusStudents(?string $preferredClusterPeriod = null): int
    {
        try {
            \App\Models\OneCampusPmbStudentModel::ensureRegisteredAtColumnOnce();

            $orphans = \Illuminate\Support\Facades\DB::table('one_campus_pmb_students as st')
                ->leftJoin('one_campus_school_reports as sr', 'sr.id', '=', 'st.school_report_id')
                ->select('st.id', 'st.school_report_id', 'st.school_name', 'st.npsn', 'st.pmb_period', 'st.campus_id', 'st.student_name', 'st.registration_no')
                ->whereNull('sr.id')
                ->get();

            if ($orphans->isEmpty()) {
                return 0;
            }

            $allSchools = array_map(
                static fn ($r): array => (array) $r,
                \Illuminate\Support\Facades\DB::table('one_campus_school_reports')->get()->all()
            );
            if ($allSchools === []) {
                return 0;
            }

            $schoolsByPeriod = [];
            foreach ($allSchools as $sch) {
                $p = trim((string) ($sch['pmb_period'] ?? ''));
                $schoolsByPeriod[$p][] = $sch;
            }

            $defaultCluster = \App\Models\SystemSettingModel::getSetting('one_campus_default_pmb_period', 'Agustus 2026 - September 2027');
            $groupedTargets = [];

            foreach ($orphans as $st) {
                $stPeriod = trim((string) ($st->pmb_period ?? ''));
                $pools = [];
                if ($stPeriod !== '' && preg_match('/202\d\s*[-–]\s*.*202\d/', $stPeriod) && isset($schoolsByPeriod[$stPeriod])) {
                    $pools[] = $schoolsByPeriod[$stPeriod];
                }
                if ($preferredClusterPeriod !== null && trim($preferredClusterPeriod) !== '' && isset($schoolsByPeriod[trim($preferredClusterPeriod)])) {
                    $pools[] = $schoolsByPeriod[trim($preferredClusterPeriod)];
                }
                if ($defaultCluster !== '' && isset($schoolsByPeriod[$defaultCluster])) {
                    $pools[] = $schoolsByPeriod[$defaultCluster];
                }
                $pools[] = $allSchools;

                $targetSchool = null;
                foreach ($pools as $pool) {
                    $targetSchool = $this->findBestMatchingOneCampusSchool(
                        $pool,
                        (string) ($st->npsn ?? ''),
                        (string) ($st->school_name ?? ''),
                        $st->campus_id ? (int) $st->campus_id : null
                    );
                    if ($targetSchool !== null) {
                        break;
                    }
                }

                if ($targetSchool !== null) {
                    $tid = (int) ($targetSchool['id'] ?? 0);
                    if ($tid > 0) {
                        $groupedTargets[$tid][] = $st;
                    }
                }
            }

            $relinkedCount = 0;
            foreach ($groupedTargets as $tid => $studentsToMove) {
                $relinkedCount += $this->reassignOneCampusStudentsToSchool($studentsToMove, (int) $tid);
            }

            return $relinkedCount;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * @param  array<int, mixed>  $headerRow
     * @return array<string, int>
     */
    private function mapOneCampusPmbHeaderRow(array $headerRow): array
    {
        $colIndex = [];
        foreach ($headerRow as $idx => $rawHeader) {
            $header = strtolower(trim((string) $rawHeader));
            $header = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
            $cleanHeader = preg_replace('/[^a-z0-9_]/', '', str_replace([' ', '/', '-', '.'], '_', $header)) ?? '';
            $cleanHeader = trim(preg_replace('/_+/', '_', $cleanHeader) ?? $cleanHeader, '_');
            if ($cleanHeader === '') {
                continue;
            }

            if (
                str_contains($cleanHeader, 'nama_mahasiswa')
                || str_contains($cleanHeader, 'nama_siswa')
                || str_contains($cleanHeader, 'nama_mhs')
                || str_contains($cleanHeader, 'nama_lengkap')
                || $cleanHeader === 'nama'
            ) {
                $colIndex['student_name'] = (int) $idx;
            } elseif (
                str_contains($cleanHeader, 'asal_sekolah')
                || str_contains($cleanHeader, 'nama_sekolah')
                || $cleanHeader === 'sekolah'
            ) {
                $colIndex['school_name'] = (int) $idx;
            } elseif (str_contains($cleanHeader, 'npsn')) {
                $colIndex['npsn'] = (int) $idx;
            } elseif (str_contains($cleanHeader, 'kota') || str_contains($cleanHeader, 'kabupaten')) {
                $colIndex['city'] = (int) $idx;
            } elseif (str_contains($cleanHeader, 'kode_ubsi') || $cleanHeader === 'kodeubsi' || $cleanHeader === 'kd_ubsi') {
                $colIndex['kode_ubsi'] = (int) $idx;
            } elseif (str_contains($cleanHeader, 'kode_kampus') || $cleanHeader === 'kodekampus' || $cleanHeader === 'kd_kampus' || $cleanHeader === 'kd_kps' || $cleanHeader === 'kode_kps') {
                $colIndex['campus_code'] = (int) $idx;
            } elseif ($cleanHeader === 'kontak') {
                $colIndex['kontak'] = (int) $idx;
            } elseif (str_contains($cleanHeader, 'hp') || str_contains($cleanHeader, 'wa') || str_contains($cleanHeader, 'telepon') || str_contains($cleanHeader, 'telp') || str_contains($cleanHeader, 'handphone')) {
                $colIndex['student_phone'] = (int) $idx;
            } elseif (str_contains($cleanHeader, 'email')) {
                $colIndex['student_email'] = (int) $idx;
            } elseif ($cleanHeader === 'periode' || str_contains($cleanHeader, 'pmb_period') || str_contains($cleanHeader, 'klaster') || str_contains($cleanHeader, 'gelombang')) {
                $colIndex['pmb_period'] = (int) $idx;
            } elseif (str_contains($cleanHeader, 'kampus_jurusan') || $cleanHeader === 'kampusjurusan' || (str_contains($cleanHeader, 'kampus') && str_contains($cleanHeader, 'jurusan'))) {
                $colIndex['kampus_jurusan'] = (int) $idx;
            } elseif (str_contains($cleanHeader, 'prodi') || str_contains($cleanHeader, 'program_studi') || str_contains($cleanHeader, 'jurusan')) {
                $colIndex['study_program'] = (int) $idx;
            } elseif (str_contains($cleanHeader, 'tgl_reg') || $cleanHeader === 'tglreg' || str_contains($cleanHeader, 'tanggal_reg') || str_contains($cleanHeader, 'tanggal_daftar') || str_contains($cleanHeader, 'tanggal_pendaftaran')) {
                $colIndex['registered_at'] = (int) $idx;
            } elseif (
                str_contains($cleanHeader, 'nim')
                || str_contains($cleanHeader, 'id_pendaftar')
                || str_contains($cleanHeader, 'pendaftaran')
                || str_contains($cleanHeader, 'no_pmb')
                || str_contains($cleanHeader, 'no_reg')
                || str_contains($cleanHeader, 'nomor_daftar')
                || (str_contains($cleanHeader, 'pendaftar') && ! str_contains($cleanHeader, 'tanggal') && ! str_contains($cleanHeader, 'tgl') && ! str_contains($cleanHeader, 'status'))
            ) {
                $colIndex['registration_no'] = (int) $idx;
            } elseif (str_contains($cleanHeader, 'kampus') || str_contains($cleanHeader, 'campus')) {
                $colIndex['campus'] = (int) $idx;
            } elseif (str_contains($cleanHeader, 'status')) {
                $colIndex['status'] = (int) $idx;
            }
        }

        return $colIndex;
    }

    /**
     * @return array{phone: string, email: string}
     */
    private function parseKontakField(string $kontak): array
    {
        $clean = trim($kontak);
        if ($clean === '' || $clean === '-') {
            return ['phone' => '', 'email' => ''];
        }

        $email = '';
        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $clean, $em)) {
            $email = trim($em[0]);
            $clean = trim(str_replace($em[0], '', $clean));
        }

        $phone = '';
        if (preg_match('/(\+?\d[\d\s\-]{7,16}\d)/', $clean, $pm)) {
            $phone = preg_replace('/\s+/', '', $pm[1]) ?? trim($pm[1]);
        }

        return ['phone' => $phone, 'email' => $email];
    }

    /**
     * @param  array<int, array<string, mixed>>  $campuses
     * @return array{campus_raw: string, study_program: string}
     */
    private function parseKampusJurusanField(string $combined, array $campuses): array
    {
        $val = trim($combined);
        if ($val === '' || $val === '-') {
            return ['campus_raw' => '', 'study_program' => ''];
        }

        foreach (['/', '|', ' - '] as $sep) {
            if (str_contains($val, $sep)) {
                $parts = explode($sep, $val, 2);
                $left = trim((string) ($parts[0] ?? ''));
                $right = trim((string) ($parts[1] ?? ''));
                return ['campus_raw' => $left, 'study_program' => $right];
            }
        }

        // Check if value directly matches a known campus name
        if ($this->matchOneCampusByHints($campuses, '', '', $val, null) !== null) {
            return ['campus_raw' => $val, 'study_program' => ''];
        }

        return ['campus_raw' => '', 'study_program' => $val];
    }

    /**
     * @param  array<int, array<string, mixed>>  $campuses
     * @return array<string, mixed>|null
     */
    private function matchOneCampusByHints(array $campuses, string $kodeUbsi, string $campusCode, string $rawCampus, ?int $defaultCampusId): ?array
    {
        $splitAlpha = '';
        $splitCandidate = trim($campusCode) !== '' ? trim($campusCode) : trim($rawCampus);
        if ($splitCandidate !== '' && preg_match('/^(\d{1,3})\s*[-_\/]\s*([A-Za-z0-9]+)$/', $splitCandidate, $m)) {
            if ($kodeUbsi === '') {
                $kodeUbsi = $m[1];
            }
            $splitAlpha = strtoupper($m[2]);
        }

        if ($kodeUbsi !== '') {
            $cleanUbsi = ltrim($kodeUbsi, '0');
            if ($cleanUbsi === '') {
                $cleanUbsi = '0';
            }
            foreach ($campuses as $c) {
                $cUbsi = trim((string) ($c['kode_ubsi'] ?? ''));
                if ($cUbsi !== '') {
                    $cClean = ltrim($cUbsi, '0');
                    if ($cClean === '') {
                        $cClean = '0';
                    }
                    if (strcasecmp($cUbsi, $kodeUbsi) === 0 || $cleanUbsi === $cClean) {
                        return $c;
                    }
                }
            }
        }

        if ($campusCode !== '') {
            $cleanCode = strtoupper(str_replace([' ', '-', '_'], '', $campusCode));
            foreach ($campuses as $c) {
                $cCode = strtoupper(str_replace([' ', '-', '_'], '', (string) ($c['campus_code'] ?? '')));
                if (
                    $cCode !== ''
                    && (
                        $cCode === $cleanCode
                        || ($splitAlpha !== '' && $cCode === $splitAlpha)
                        || str_contains($cCode, $cleanCode)
                        || str_contains($cleanCode, $cCode)
                    )
                ) {
                    return $c;
                }
            }
        }

        $codeAliases = [
            'BKS' => 'bekasi',
            'KRM' => 'kramat',
            'KRW' => 'karawang',
            'JTW' => 'jatiwaringin',
            'DWS' => 'dewi sartika',
            'DSB' => 'dewi sartika',
            'PMD' => 'pemuda',
            'KLM' => 'kalimalang',
            'KBG' => 'kaliabang',
            'KLB' => 'kaliabang',
            'CBT' => 'cibitung',
            'CKR' => 'cikarang',
            'CKP' => 'cikampek',
            'FTM' => 'fatmawati',
            'FTW' => 'fatmawati',
            'CPT' => 'ciputat',
            'BSD' => 'bsd',
            'TGR' => 'tangerang',
            'TNG' => 'tangerang',
            'BGR' => 'bogor',
            'CLB' => 'cilebut',
            'CKG' => 'cengkareng',
            'CGK' => 'cengkareng',
            'SKB' => 'sukabumi',
            'TSM' => 'tasikmalaya',
            'TSK' => 'tasikmalaya',
            'TGL' => 'tegal',
            'PWT' => 'purwokerto',
            'PWK' => 'purwokerto',
            'YGY' => 'yogyakarta',
            'JOG' => 'yogyakarta',
            'SLO' => 'solo',
            'SOL' => 'solo',
            'PTK' => 'pontianak',
            'PNK' => 'pontianak',
            'MGD' => 'margonda',
            'MRG' => 'margonda',
            'RWM' => 'rawamangun',
            'SLP' => 'slipi',
            'CMK' => 'cimone',
            'PDL' => 'pondok labu',
            'SLM' => 'salemba',
        ];

        $aliasKeyCandidates = array_filter([
            $splitAlpha,
            strtoupper(str_replace([' ', '-', '_'], '', $campusCode)),
            strtoupper(str_replace([' ', '-', '_'], '', $rawCampus)),
        ]);
        foreach ($aliasKeyCandidates as $aliasKey) {
            if (isset($codeAliases[$aliasKey])) {
                $needle = $codeAliases[$aliasKey];
                foreach ($campuses as $c) {
                    if (str_contains(strtolower((string) ($c['name'] ?? '')), $needle)) {
                        return $c;
                    }
                }
            }
        }

        if ($rawCampus !== '') {
            $cleanRaw = strtolower(trim(preg_replace('/^(ubsi|unm)?\s*(kampus)?\s*/i', '', $rawCampus)));
            foreach ($campuses as $c) {
                $cName = strtolower((string) ($c['name'] ?? ''));
                $cClean = strtolower(trim(preg_replace('/^(ubsi|unm)?\s*(kampus)?\s*/i', '', $cName)));
                $cUbsi = trim((string) ($c['kode_ubsi'] ?? ''));
                $cCode = strtolower(trim((string) ($c['campus_code'] ?? '')));

                if (
                    strcasecmp($cName, $rawCampus) === 0 ||
                    ($cleanRaw !== '' && (str_contains($cClean, $cleanRaw) || str_contains($cleanRaw, $cClean))) ||
                    ($cUbsi !== '' && strcasecmp($cUbsi, $rawCampus) === 0) ||
                    ($cCode !== '' && strcasecmp($cCode, $rawCampus) === 0)
                ) {
                    return $c;
                }
            }
        }

        if ($defaultCampusId !== null) {
            foreach ($campuses as $c) {
                if ((int) ($c['id'] ?? 0) === $defaultCampusId) {
                    return $c;
                }
            }
        }

        return null;
    }

    private function oneCampusStudentCountsBySchool(array $schoolIds, ?int $campusFilterId = null): array
    {
        \App\Models\OneCampusPmbStudentModel::ensureRegisteredAtColumnOnce();

        $ids = array_values(array_unique(array_filter(array_map('intval', $schoolIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $rows = (new \App\Models\OneCampusPmbStudentModel())
            ->select('one_campus_pmb_students.school_report_id, one_campus_pmb_students.status, one_campus_pmb_students.campus_id, one_campus_school_reports.campus_id AS school_campus_id')
            ->join('one_campus_school_reports', 'one_campus_school_reports.id = one_campus_pmb_students.school_report_id', 'left')
            ->whereIn('one_campus_pmb_students.school_report_id', $ids)
            ->findAll();

        $map = [];
        foreach ($rows as $row) {
            if ($campusFilterId !== null && $campusFilterId > 0) {
                $rowCid = (int) ($row['campus_id'] ?? 0);
                $schoolCid = (int) ($row['school_campus_id'] ?? 0);
                if ($schoolCid !== $campusFilterId && $rowCid !== $campusFilterId) {
                    continue;
                }
            }

            $sid = (int) ($row['school_report_id'] ?? 0);
            if ($sid <= 0) {
                continue;
            }
            if (! isset($map[$sid])) {
                $map[$sid] = ['pendaftar' => 0, 'daftar_ulang' => 0, 'total' => 0];
            }
            $stage = \App\Models\OneCampusPmbStudentModel::classifyStage((string) ($row['status'] ?? ''));
            $map[$sid][$stage]++;
            $map[$sid]['total']++;
        }

        return $map;
    }

    private function formatOneCampusStudentRow(array $row, array $school): array
    {
        $rawStatus = trim((string) ($row['status'] ?? ''));
        $stage = \App\Models\OneCampusPmbStudentModel::classifyStage($rawStatus);
        if ($rawStatus === '') {
            $rawStatus = $stage === 'pendaftar' ? 'Pendaftar (Proses PMB)' : 'Mahasiswa Baru (Daftar Ulang)';
        }

        $phone = trim((string) ($row['student_phone'] ?? ''));
        $email = trim((string) ($row['student_email'] ?? ''));
        $kontakParts = array_values(array_filter([$phone !== '' && $phone !== '-' ? $phone : '', $email !== '' && $email !== '-' ? $email : '']));

        $regRaw = trim((string) ($row['registered_at'] ?? ''));
        if ($regRaw === '') {
            $regRaw = trim((string) ($row['created_at'] ?? ''));
        }
        $regTs = $regRaw !== '' ? strtotime($regRaw) : false;
        $tglReg = $regTs !== false ? date('d-m-Y', $regTs) : '-';

        return [
            'id' => (int) ($row['id'] ?? 0),
            'school_report_id' => (int) ($row['school_report_id'] ?? ($school['id'] ?? 0)),
            'student_name' => (string) ($row['student_name'] ?? '-'),
            'registration_no' => (string) ($row['registration_no'] ?? '-'),
            'student_phone' => $phone !== '' ? $phone : '-',
            'student_email' => $email !== '' ? $email : '-',
            'kontak' => $kontakParts !== [] ? implode(' · ', $kontakParts) : '-',
            'pmb_period' => trim((string) ($row['pmb_period'] ?? '')) ?: (string) ($school['pmb_period'] ?? '-'),
            'batch_name' => (string) ($row['batch_name'] ?? ''),
            'campus_id' => isset($row['campus_id']) ? (int) $row['campus_id'] : null,
            'campus_name' => (string) ($row['campus_name'] ?? '-'),
            'campus_kode_kampus' => (string) ($row['campus_kode_kampus'] ?? ($row['campus_code'] ?? '')),
            'campus_kode_ubsi' => (string) ($row['campus_kode_ubsi'] ?? ($row['kode_ubsi'] ?? '')),
            'campus_code' => (string) ($row['campus_code'] ?? ($row['campus_kode_kampus'] ?? '')),
            'kode_ubsi' => (string) ($row['kode_ubsi'] ?? ($row['campus_kode_ubsi'] ?? '')),
            'study_program' => trim((string) ($row['study_program'] ?? '')) ?: '-',
            'registered_at' => (string) ($row['registered_at'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'tgl_reg' => $tglReg,
            'status' => $rawStatus,
            'stage' => $stage,
        ];
    }

    private function resolveOneCampusSchoolNpsn(array $school): string
    {
        $rawNpsn = trim((string) ($school['npsn'] ?? ''));
        if ($rawNpsn !== '' && $rawNpsn !== '-') {
            return $rawNpsn;
        }

        $schoolName = trim((string) ($school['school_name'] ?? ''));
        if ($schoolName === '') {
            return '';
        }

        $normalizeName = fn (string $name): string => $this->normalizeSchoolNameForMatch($name);

        $variants = [$schoolName];
        $expanded = preg_replace([
            '/^SMKN\b/i',
            '/^SMAN\b/i',
            '/^MAN\b/i',
            '/^SMKS\b/i',
            '/^SMAS\b/i',
        ], [
            'SMK NEGERI',
            'SMA NEGERI',
            'MA NEGERI',
            'SMK',
            'SMA',
        ], $schoolName);
        if (is_string($expanded) && trim($expanded) !== '' && ! in_array(trim($expanded), $variants, true)) {
            $variants[] = trim($expanded);
        }
        $abbreviated = preg_replace([
            '/^SMK\s+NEGERI\b/i',
            '/^SMA\s+NEGERI\b/i',
        ], [
            'SMKN',
            'SMAN',
        ], $schoolName);
        if (is_string($abbreviated) && trim($abbreviated) !== '' && ! in_array(trim($abbreviated), $variants, true)) {
            $variants[] = trim($abbreviated);
        }

        $targetNorm = $normalizeName($schoolName);
        $schoolCity = strtoupper(trim((string) ($school['city'] ?? '')));

        try {
            $nsModel = new \App\Models\NationalSchoolModel();
            $matches = [];
            foreach ($variants as $variant) {
                $candidates = $nsModel->searchSchools($variant, 10);
                foreach ($candidates as $cand) {
                    $candName = trim((string) ($cand['name'] ?? ''));
                    $candNpsn = trim((string) ($cand['npsn'] ?? ''));
                    if ($candNpsn === '') {
                        continue;
                    }
                    if (strcasecmp($candName, $schoolName) === 0 || $normalizeName($candName) === $targetNorm) {
                        $matches[] = $cand;
                    }
                }
                if ($matches !== []) {
                    break;
                }
            }

            if ($matches !== []) {
                if ($schoolCity !== '' && $schoolCity !== '-') {
                    foreach ($matches as $m) {
                        $candCity = strtoupper(trim((string) ($m['city'] ?? '')));
                        if ($candCity !== '' && (str_contains($candCity, $schoolCity) || str_contains($schoolCity, $candCity))) {
                            return trim((string) $m['npsn']);
                        }
                    }
                }
                return trim((string) $matches[0]['npsn']);
            }
        } catch (\Throwable $e) {
            // Safe fallback if national_schools table unavailable
        }

        return '';
    }

    private function computeCampusScopedStudentsData(int $id, array $school, ?int $requestedCampusId = null, string $jurusanFilter = ''): array
    {
        $campusScope = $this->currentOneCampusScope();
        $schoolCampusId = (int) ($school['campus_id'] ?? 0);
        $hasCampusScope = $campusScope !== null && $campusScope > 0;
        $ownsSchool = $hasCampusScope && $schoolCampusId > 0 && $schoolCampusId === $campusScope;
        $campusLocked = $hasCampusScope && ! $ownsSchool;
        $effectiveCampusId = $campusLocked
            ? $campusScope
            : (($requestedCampusId !== null && $requestedCampusId > 0) ? $requestedCampusId : null);

        $studentsRaw = (new \App\Models\OneCampusPmbStudentModel())
            ->withDetails()
            ->where('one_campus_pmb_students.school_report_id', $id)
            ->orderBy('one_campus_pmb_students.registered_at', 'DESC')
            ->orderBy('one_campus_pmb_students.created_at', 'DESC')
            ->orderBy('one_campus_pmb_students.student_name', 'ASC')
            ->findAll();

        $formattedAll = [];
        foreach ($studentsRaw as $row) {
            $rowCid = (int) ($row['campus_id'] ?? 0);
            if ($campusLocked) {
                if ($rowCid !== $campusScope) {
                    continue;
                }
            }
            $formattedAll[] = $this->formatOneCampusStudentRow($row, $school);
        }

        // Distinct campuses & jurusans available in scope (always include submitting campus unless locked to another campus)
        $campusMap = [];
        $schoolCampusName = trim((string) ($school['campus_name'] ?? ''));
        if (! $campusLocked && $schoolCampusId > 0 && $schoolCampusName !== '' && $schoolCampusName !== '-') {
            $campusMap[$schoolCampusId] = ['id' => $schoolCampusId, 'name' => $schoolCampusName];
        }
        $jurusanMap = [];
        $summaryGroups = [];
        foreach ($formattedAll as $st) {
            $cid = (int) ($st['campus_id'] ?? 0);
            $cName = trim((string) ($st['campus_name'] ?? ''));
            if ($cid > 0 && $cName !== '' && $cName !== '-') {
                $campusMap[$cid] = ['id' => $cid, 'name' => $cName];
            }
            $jur = trim((string) ($st['study_program'] ?? ''));
            if ($jur !== '' && $jur !== '-') {
                $jurusanMap[strtolower($jur)] = $jur;
            }

            if ($effectiveCampusId !== null) {
                $stCid = (int) ($st['campus_id'] ?? 0);
                if ($stCid > 0 ? $stCid !== $effectiveCampusId : $schoolCampusId !== $effectiveCampusId) {
                    continue;
                }
            }

            $groupKey = $cid . '|' . strtolower($jur);
            if (! isset($summaryGroups[$groupKey])) {
                $summaryGroups[$groupKey] = [
                    'campus_id' => $cid,
                    'campus_name' => ($cName !== '' && $cName !== '-') ? $cName : ($school['campus_name'] ?? '-'),
                    'study_program' => ($jur !== '' && $jur !== '-') ? $jur : '-',
                    'pendaftar' => 0,
                    'daftar_ulang' => 0,
                    'total' => 0,
                ];
            }
            $summaryGroups[$groupKey][$st['stage']]++;
            $summaryGroups[$groupKey]['total']++;
        }

        $availableCampuses = array_values($campusMap);
        usort($availableCampuses, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        $availableJurusans = array_values($jurusanMap);
        natcasesort($availableJurusans);
        $availableJurusans = array_values($availableJurusans);

        $kampusJurusanSummary = array_values($summaryGroups);
        usort($kampusJurusanSummary, static fn (array $a, array $b): int => ($b['total'] <=> $a['total']) ?: strcasecmp($a['campus_name'] . $a['study_program'], $b['campus_name'] . $b['study_program']));

        $jurusanNorm = strtolower(trim($jurusanFilter));
        $filtered = [];
        $pendaftar = [];
        $daftarUlang = [];
        foreach ($formattedAll as $st) {
            if ($effectiveCampusId !== null) {
                $stCid = (int) ($st['campus_id'] ?? 0);
                if ($stCid > 0 ? $stCid !== $effectiveCampusId : $schoolCampusId !== $effectiveCampusId) {
                    continue;
                }
            }
            if ($jurusanNorm !== '' && strtolower(trim((string) ($st['study_program'] ?? ''))) !== $jurusanNorm) {
                continue;
            }
            $filtered[] = $st;
            if ($st['stage'] === 'pendaftar') {
                $pendaftar[] = $st;
            } else {
                $daftarUlang[] = $st;
            }
        }

        return [
            'owns_school' => $ownsSchool,
            'campus_locked' => $campusLocked,
            'active_campus_id' => $effectiveCampusId,
            'selected_jurusan' => $jurusanFilter,
            'available_campuses' => $availableCampuses,
            'available_jurusans' => $availableJurusans,
            'kampus_jurusan_summary' => $kampusJurusanSummary,
            'all' => $filtered,
            'pendaftar' => $pendaftar,
            'daftar_ulang' => $daftarUlang,
        ];
    }

    public function oneCampusSchoolStudents(int $id)
    {
        \App\Models\OneCampusPmbStudentModel::ensureRegisteredAtColumnOnce();

        $school = (new \App\Models\OneCampusSchoolReportModel())->withCampus()->find($id);
        if (! $school) {
            return $this->response->setStatusCode(404)->setJSON(['status' => 'error', 'message' => 'Data sekolah tidak ditemukan.']);
        }

        $campusScope = $this->currentOneCampusScope();
        $schoolCampusId = (int) ($school['campus_id'] ?? 0);
        if ($campusScope !== null && $campusScope <= 0) {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => 'Akun Anda belum terhubung dengan kampus tertentu.']);
        }

        $this->reconcileOrphanedOneCampusStudents((string) ($school['pmb_period'] ?? '') ?: null);

        $requestedCampusId = (int) ($this->request->getGet('campus_id') ?? 0) ?: null;
        $jurusanFilter = trim((string) ($this->request->getGet('jurusan') ?? ''));
        $scoped = $this->computeCampusScopedStudentsData($id, $school, $requestedCampusId, $jurusanFilter);

        if ($campusScope !== null && $campusScope > 0 && $schoolCampusId !== $campusScope && $scoped['all'] === []) {
            return $this->response->setStatusCode(403)->setJSON([
                'status' => 'error',
                'message' => 'Anda hanya dapat melihat data Pendaftar & Mahasiswa Daftar Ulang dari sekolah mitra kampus Anda.',
            ]);
        }

        $visibleCampuses = $this->visibleOneCampusCampuses((new CampusModel())->orderBy('name', 'ASC')->findAll());
        $campusOptions = array_map(static fn (array $c): array => [
            'id' => (int) ($c['id'] ?? 0),
            'name' => (string) ($c['name'] ?? ''),
            'kode_ubsi' => (string) ($c['kode_ubsi'] ?? ''),
            'campus_code' => (string) ($c['campus_code'] ?? ''),
        ], $visibleCampuses);

        $resolvedNpsn = $this->resolveOneCampusSchoolNpsn($school);

        return $this->response->setJSON([
            'status' => 'success',
            'school' => [
                'id' => (int) $school['id'],
                'school_name' => (string) ($school['school_name'] ?? ''),
                'npsn' => $resolvedNpsn !== '' ? $resolvedNpsn : '-',
                'city' => (string) ($school['city'] ?? '-'),
                'campus_id' => isset($school['campus_id']) ? (int) $school['campus_id'] : null,
                'campus_name' => (string) ($school['campus_name'] ?? '-'),
                'pmb_period' => (string) ($school['pmb_period'] ?? '-'),
                'bjs_status' => (string) ($school['bjs_status'] ?? 'Belum Aktif'),
                'bjs_verifier_name' => (string) ($school['bjs_verifier_name'] ?? ''),
                'bjs_verified_at' => (string) ($school['bjs_verified_at'] ?? ''),
                'pmb_count' => count($scoped['all']),
                'pendaftar_count' => count($scoped['pendaftar']),
                'daftar_ulang_count' => count($scoped['daftar_ulang']),
                'print_url' => site_url('one-campus/schools/' . (int) $school['id'] . '/students/print'),
            ],
            'counts' => [
                'pendaftar' => count($scoped['pendaftar']),
                'daftar_ulang' => count($scoped['daftar_ulang']),
                'total' => count($scoped['all']),
            ],
            'campus_locked' => $scoped['campus_locked'],
            'active_campus_id' => $scoped['active_campus_id'],
            'selected_jurusan' => $scoped['selected_jurusan'],
            'available_campuses' => $scoped['available_campuses'],
            'available_jurusans' => $scoped['available_jurusans'],
            'kampus_jurusan_summary' => $scoped['kampus_jurusan_summary'],
            'pendaftar' => $scoped['pendaftar'],
            'daftar_ulang' => $scoped['daftar_ulang'],
            'students' => $scoped['all'],
            'can_manage' => $this->canUploadOneCampusPmbData(),
            'campuses' => $campusOptions,
        ]);
    }

    public function printOneCampusSchoolStudents(int $id)
    {
        \App\Models\OneCampusPmbStudentModel::ensureRegisteredAtColumnOnce();

        $school = (new \App\Models\OneCampusSchoolReportModel())->withCampus()->find($id);
        if (! $school) {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Data sekolah tidak ditemukan.');
        }

        $campusScope = $this->currentOneCampusScope();
        $schoolCampusId = (int) ($school['campus_id'] ?? 0);
        if ($campusScope !== null && $campusScope <= 0) {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Akun Anda belum terhubung dengan kampus tertentu.');
        }

        $requestedCampusId = (int) ($this->request->getGet('campus_id') ?? 0) ?: null;
        $jurusanFilter = trim((string) ($this->request->getGet('jurusan') ?? ''));
        $scoped = $this->computeCampusScopedStudentsData($id, $school, $requestedCampusId, $jurusanFilter);

        if ($campusScope !== null && $campusScope > 0 && $schoolCampusId !== $campusScope && $scoped['all'] === []) {
            return redirect()->to(site_url('one-campus/schools'))->with('error', 'Anda hanya dapat melihat data Pendaftar & Mahasiswa Daftar Ulang dari sekolah mitra kampus Anda.');
        }

        $resolvedNpsn = $this->resolveOneCampusSchoolNpsn($school);
        if ($resolvedNpsn !== '') {
            $school['npsn'] = $resolvedNpsn;
        }

        $activeCampusName = (string) ($school['campus_name'] ?? '');
        if ($scoped['active_campus_id'] !== null) {
            $allCampuses = (new CampusModel())->findAll();
            $matchedName = (string) ($this->campusNameById($allCampuses, $scoped['active_campus_id']) ?? '');
            if ($matchedName !== '') {
                $activeCampusName = $matchedName;
            }
        }

        $tab = strtolower(trim((string) ($this->request->getGet('tab') ?? 'all')));
        if (! in_array($tab, ['all', 'daftar_ulang', 'pendaftar'], true)) {
            $tab = 'all';
        }
        $autoprint = trim((string) ($this->request->getGet('autoprint') ?? '')) === '1';

        return view('pages.one_campus_school_students_print', [
            'school' => $school,
            'daftarUlang' => $scoped['daftar_ulang'],
            'pendaftar' => $scoped['pendaftar'],
            'selectedTab' => $tab,
            'autoprint' => $autoprint,
            'activeCampusId' => $scoped['active_campus_id'],
            'activeCampusName' => $activeCampusName,
            'selectedJurusan' => $jurusanFilter,
            'kampusJurusanSummary' => $scoped['kampus_jurusan_summary'],
            'availableCampuses' => $scoped['available_campuses'],
            'availableJurusans' => $scoped['available_jurusans'],
            'campusLocked' => $scoped['campus_locked'],
            'printedAt' => date('d M Y, H:i') . ' WIB',
        ]);
    }

    public function storeOneCampusSchoolStudent(int $id)
    {
        \App\Models\OneCampusPmbStudentModel::ensureRegisteredAtColumnOnce();

        $school = (new \App\Models\OneCampusSchoolReportModel())->withCampus()->find($id);
        $isAjax = request()->expectsJson() || request()->ajax() || str_contains(strtolower((string) request()->header('Accept', '')), 'application/json');

        if (! $school || ! $this->canUploadOneCampusPmbData()) {
            $errMsg = ! $school ? 'Data sekolah tidak ditemukan.' : 'Hanya Admin yang berhak menambahkan atau mengelola data Pendaftar & Mahasiswa Daftar Ulang.';
            if ($isAjax) {
                return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => $errMsg]);
            }
            return redirect()->back()->with('error', $errMsg);
        }

        $rules = [
            'student_name' => 'required|max_length[160]',
            'stage' => 'required|in_list[pendaftar,daftar_ulang]',
            'registration_no' => 'permit_empty|max_length[60]',
            'registered_at' => 'permit_empty|valid_date[Y-m-d]',
            'student_phone' => 'permit_empty|max_length[40]',
            'student_email' => 'permit_empty|valid_email|max_length[160]',
            'study_program' => 'permit_empty|max_length[120]',
            'campus_id' => 'permit_empty|is_natural_no_zero',
            'status_label' => 'permit_empty|max_length[50]',
        ];

        if (! $this->validate($rules)) {
            $errMsg = implode(' ', $this->validator->getErrors());
            if ($isAjax) {
                return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => $errMsg]);
            }
            return redirect()->back()->withInput()->with('error', $errMsg);
        }

        $stage = trim((string) $this->request->getPost('stage'));
        $customStatus = trim((string) $this->request->getPost('status_label'));
        $statusText = $customStatus !== ''
            ? $customStatus
            : ($stage === 'pendaftar' ? 'Pendaftar (Proses PMB)' : 'Mahasiswa Baru (Daftar Ulang)');

        $campusId = (int) ($this->request->getPost('campus_id') ?: ($school['campus_id'] ?? 0)) ?: null;
        $campus = $campusId ? (new CampusModel())->find($campusId) : null;
        $registeredAt = trim((string) $this->request->getPost('registered_at')) ?: date('Y-m-d');
        $pmbPeriod = (string) ($school['pmb_period'] ?? \App\Models\SystemSettingModel::getSetting('one_campus_default_pmb_period', 'Agustus 2026 - September 2027'));

        $studentModel = new \App\Models\OneCampusPmbStudentModel();
        $newId = (int) $studentModel->insert([
            'school_report_id' => $id,
            'school_name' => (string) ($school['school_name'] ?? ''),
            'npsn' => $school['npsn'] ?: null,
            'pmb_period' => $pmbPeriod,
            'student_name' => trim((string) $this->request->getPost('student_name')),
            'registration_no' => trim((string) $this->request->getPost('registration_no')) ?: null,
            'registered_at' => $registeredAt,
            'student_phone' => trim((string) $this->request->getPost('student_phone')) ?: null,
            'student_email' => trim((string) $this->request->getPost('student_email')) ?: null,
            'study_program' => trim((string) $this->request->getPost('study_program')) ?: null,
            'campus_id' => $campusId,
            'kode_ubsi' => $campus ? ($campus['kode_ubsi'] ?? null) : null,
            'campus_code' => $campus ? ($campus['campus_code'] ?? null) : null,
            'status' => $statusText,
            'batch_name' => 'Input Manual',
            'created_by' => (int) (session('user.id') ?: 1),
        ], true);

        $allCount = $studentModel->where('school_report_id', $id)->countAllResults();
        (new \App\Models\OneCampusSchoolReportModel())->update($id, ['pmb_count' => $allCount]);

        $countsMap = $this->oneCampusStudentCountsBySchool([$id]);
        $counts = $countsMap[$id] ?? ['pendaftar' => 0, 'daftar_ulang' => 0, 'total' => $allCount];
        $createdRow = $studentModel->withDetails()->find($newId);

        if ($isAjax) {
            return $this->response->setJSON([
                'status' => 'success',
                'message' => 'Data mahasiswa berhasil ditambahkan.',
                'counts' => $counts,
                'student' => $createdRow ? $this->formatOneCampusStudentRow($createdRow, $school) : null,
            ]);
        }

        return redirect()->back()->with('success', 'Data mahasiswa berhasil ditambahkan.');
    }

    public function updateOneCampusStudentStatus(int $id)
    {
        \App\Models\OneCampusPmbStudentModel::ensureRegisteredAtColumnOnce();

        $studentModel = new \App\Models\OneCampusPmbStudentModel();
        $student = $studentModel->find($id);
        $isAjax = request()->expectsJson() || request()->ajax() || str_contains(strtolower((string) request()->header('Accept', '')), 'application/json');

        if (! $student) {
            if ($isAjax) {
                return $this->response->setStatusCode(404)->setJSON(['status' => 'error', 'message' => 'Data mahasiswa tidak ditemukan.']);
            }
            return redirect()->back()->with('error', 'Data mahasiswa tidak ditemukan.');
        }

        $schoolId = (int) ($student['school_report_id'] ?? 0);
        $school = (new \App\Models\OneCampusSchoolReportModel())->find($schoolId);
        if (! $school || ! $this->canUploadOneCampusPmbData()) {
            $errMsg = 'Hanya Admin yang berhak mengubah status data Pendaftar & Mahasiswa Daftar Ulang.';
            if ($isAjax) {
                return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => $errMsg]);
            }
            return redirect()->back()->with('error', $errMsg);
        }

        $stage = trim((string) ($this->request->getPost('stage') ?? ''));
        if (! in_array($stage, ['pendaftar', 'daftar_ulang'], true)) {
            $currentStage = \App\Models\OneCampusPmbStudentModel::classifyStage((string) ($student['status'] ?? ''));
            $stage = $currentStage === 'pendaftar' ? 'daftar_ulang' : 'pendaftar';
        }

        $newStatus = $stage === 'pendaftar' ? 'Pendaftar (Proses PMB)' : 'Mahasiswa Baru (Daftar Ulang)';
        $studentModel->update($id, ['status' => $newStatus]);

        $countsMap = $this->oneCampusStudentCountsBySchool([$schoolId]);
        $counts = $countsMap[$schoolId] ?? ['pendaftar' => 0, 'daftar_ulang' => 0, 'total' => 0];

        if ($isAjax) {
            return $this->response->setJSON([
                'status' => 'success',
                'message' => 'Status diperbarui menjadi ' . $newStatus,
                'stage' => $stage,
                'new_status' => $newStatus,
                'counts' => $counts,
            ]);
        }

        return redirect()->back()->with('success', 'Status mahasiswa diperbarui menjadi ' . $newStatus . '.');
    }

    public function lookupNationalSchool()
    {
        $query = trim((string) ($this->request->getGet('q') ?: $this->request->getGet('npsn')));
        if ($query === '') {
            return $this->response->setJSON([
                'status' => 'empty',
                'exact_match' => null,
                'suggestions' => [],
            ]);
        }

        $model = new \App\Models\NationalSchoolModel();
        $exactMatch = null;

        if (ctype_digit($query) && strlen($query) === 8) {
            $exact = $model->findByNpsn($query);
            if ($exact) {
                $exactMatch = $this->formatNationalSchoolItem($exact);
            }
        }

        $rawSuggestions = $model->searchSchools($query, 15);
        $suggestions = [];
        foreach ($rawSuggestions as $item) {
            $formatted = $this->formatNationalSchoolItem($item);
            $suggestions[] = $formatted;
            if ($exactMatch === null && $formatted['npsn'] === $query) {
                $exactMatch = $formatted;
            }
        }

        return $this->response->setJSON([
            'status' => 'success',
            'query' => $query,
            'exact_match' => $exactMatch,
            'suggestions' => $suggestions,
        ]);
    }

    private function formatNationalSchoolItem(array $item): array
    {
        $statusUpper = strtoupper(trim((string) ($item['school_status'] ?? '')));
        $normalizedStatus = ($statusUpper === 'NEGERI') ? 'Negeri' : 'Swasta';

        $typeUpper = strtoupper(trim((string) ($item['school_type'] ?? '')));
        if (str_contains($typeUpper, 'SMK') || str_contains($typeUpper, 'MAK')) {
            $normalizedType = 'SMK';
        } elseif (str_contains($typeUpper, 'SMA')) {
            $normalizedType = 'SMA';
        } elseif (str_contains($typeUpper, 'MA')) {
            $normalizedType = 'MA';
        } else {
            $normalizedType = 'Lainnya';
        }

        $city = trim((string) ($item['city'] ?? ''));

        return [
            'id' => (int) $item['id'],
            'npsn' => (string) ($item['npsn'] ?? ''),
            'name' => (string) ($item['name'] ?? ''),
            'school_name' => (string) ($item['name'] ?? ''),
            'city' => $city,
            'school_type' => $normalizedType,
            'raw_school_type' => $typeUpper,
            'school_status' => $normalizedStatus,
            'raw_school_status' => $statusUpper,
            'district' => (string) ($item['district'] ?? ''),
            'subdistrict' => (string) ($item['subdistrict'] ?? ''),
            'address' => (string) ($item['address'] ?? ''),
            'stage' => (string) ($item['stage'] ?? ''),
            'supervising_ministry' => (string) ($item['supervising_ministry'] ?? ''),
        ];
    }

    public function deleteOneCampusStudent(int $id)
    {
        $studentModel = new \App\Models\OneCampusPmbStudentModel();
        $student = $studentModel->find($id);
        $isAjax = request()->expectsJson() || request()->ajax() || str_contains(strtolower((string) request()->header('Accept', '')), 'application/json');

        if (! $student) {
            if ($isAjax) {
                return $this->response->setStatusCode(404)->setJSON(['status' => 'error', 'message' => 'Data mahasiswa tidak ditemukan.']);
            }
            return redirect()->back()->with('error', 'Data mahasiswa tidak ditemukan.');
        }

        $schoolId = (int) ($student['school_report_id'] ?? 0);
        if (! $this->canUploadOneCampusPmbData()) {
            $errMsg = 'Hanya Admin yang berhak menghapus data Pendaftar & Mahasiswa Daftar Ulang.';
            if ($isAjax) {
                return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => $errMsg]);
            }
            return redirect()->back()->with('error', $errMsg);
        }

        $studentModel->delete($id);

        if ($schoolId > 0) {
            $remaining = $studentModel
                ->where('school_report_id', $schoolId)
                ->countAllResults();
            (new \App\Models\OneCampusSchoolReportModel())->update($schoolId, ['pmb_count' => $remaining]);
        }

        $countsMap = $schoolId > 0 ? $this->oneCampusStudentCountsBySchool([$schoolId]) : [];
        $counts = $countsMap[$schoolId] ?? ['pendaftar' => 0, 'daftar_ulang' => 0, 'total' => 0];

        if ($isAjax) {
            return $this->response->setJSON([
                'status' => 'success',
                'message' => 'Data mahasiswa ' . ($student['student_name'] ?? '') . ' berhasil dihapus.',
                'counts' => $counts,
            ]);
        }

        return redirect()->back()->with('success', 'Data mahasiswa ' . ($student['student_name'] ?? '') . ' berhasil dihapus.');
    }

    private function uploadedSchoolMouFromRequest(string $field, ?string $npsn = null): ?string
    {
        $file = $this->request->getFile($field);
        if (! $file || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if (! $file->isValid()) {
            throw new \RuntimeException('File MOU gagal diupload. Silakan coba kembali.');
        }

        $extension = strtolower($file->getClientExtension() ?: $file->guessExtension() ?: '');
        if ($extension !== 'pdf') {
            throw new \RuntimeException('Dokumen MOU wajib dalam format PDF (.pdf).');
        }

        if ($file->getSize() > 15 * 1024 * 1024) {
            throw new \RuntimeException('Ukuran file MOU maksimal 15 MB.');
        }

        $targetDir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'mou_documents';
        if (! is_dir($targetDir)) {
            mkdir($targetDir, 0775, true);
        }

        $safeNpsn = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($npsn ?: 'sekolah')) ?: 'sekolah';
        $fileName = 'mou-' . trim($safeNpsn, '-') . '-' . date('YmdHis') . '.pdf';
        $file->move($targetDir, $fileName, true);

        return 'uploads/mou_documents/' . $fileName;
    }

    public function storeOneCampusBanner()
    {
        $rules = [
            'campus_id' => 'permit_empty|is_natural_no_zero',
            'location' => 'required|max_length[220]',
            'installed_at' => 'required|valid_date[Y-m-d\TH:i]',
            'theme' => 'required|max_length[180]',
            'drive_photo_link' => 'required|valid_url_strict|max_length[500]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $bannerPeriod = trim((string) $this->request->getPost('banner_period'));
        if ($bannerPeriod === '') {
            $bannerPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_banner_period', 'Tahun 2026');
        }

        (new OneCampusBannerReportModel())->insert([
            'campus_id' => $this->oneCampusInputCampusId(),
            'location' => $this->request->getPost('location'),
            'installed_at' => str_replace('T', ' ', (string) $this->request->getPost('installed_at')) . ':00',
            'theme' => $this->request->getPost('theme'),
            'banner_period' => $bannerPeriod,
            'drive_photo_link' => $this->request->getPost('drive_photo_link'),
            'created_by' => (int) session('user.id'),
        ]);

        return redirect()->to(site_url('one-campus/banners'))->with('success', 'Laporan One Campus Five Spanduk berhasil disimpan.');
    }

    public function updateOneCampusBanner(int $id)
    {
        $model = new OneCampusBannerReportModel();
        $report = $model->find($id);
        if (! $report || ! $this->canManageOneCampusReport($report)) {
            return redirect()->to(site_url('one-campus/banners'))->with('error', 'Data spanduk tidak ditemukan atau tidak bisa diakses.');
        }

        $rules = [
            'campus_id' => 'permit_empty|is_natural_no_zero',
            'location' => 'required|max_length[220]',
            'installed_at' => 'required|valid_date[Y-m-d\TH:i]',
            'theme' => 'required|max_length[180]',
            'drive_photo_link' => 'required|valid_url_strict|max_length[500]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $bannerPeriod = trim((string) $this->request->getPost('banner_period'));
        if ($bannerPeriod === '') {
            $bannerPeriod = $report['banner_period'] ?? \App\Models\SystemSettingModel::getSetting('one_campus_default_banner_period', 'Tahun 2026');
        }

        $model->update($id, [
            'campus_id' => $this->oneCampusInputCampusId($report['campus_id'] ?? null),
            'location' => $this->request->getPost('location'),
            'installed_at' => str_replace('T', ' ', (string) $this->request->getPost('installed_at')) . ':00',
            'theme' => $this->request->getPost('theme'),
            'banner_period' => $bannerPeriod,
            'drive_photo_link' => $this->request->getPost('drive_photo_link'),
        ]);

        return redirect()->to(site_url('one-campus/banners'))->with('success', 'Laporan One Campus Five Spanduk berhasil diperbarui.');
    }

    public function deleteOneCampusBanner(int $id)
    {
        $model = new OneCampusBannerReportModel();
        $report = $model->find($id);
        if (! $report || ! $this->canManageOneCampusReport($report)) {
            return redirect()->to(site_url('one-campus/banners'))->with('error', 'Data spanduk tidak ditemukan atau tidak bisa diakses.');
        }

        $model->delete($id);

        return redirect()->to(site_url('one-campus/banners'))->with('success', 'Laporan One Campus Five Spanduk berhasil dihapus.');
    }

    public function storeOneCampusOjt()
    {
        $rules = [
            'campus_id' => 'permit_empty|is_natural_no_zero',
            'student_name' => 'required|max_length[160]',
            'origin_school' => 'required|max_length[180]',
            'major' => 'permit_empty|max_length[120]',
            'phone' => 'permit_empty|max_length[40]',
            'ojt_start_month' => 'required|valid_date[Y-m-d]',
            'ojt_end_month' => 'required|valid_date[Y-m-d]',
            'notes' => 'permit_empty|max_length[2000]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        try {
            $period = $this->oneCampusOjtPeriodPayload();
        } catch (\InvalidArgumentException $error) {
            return redirect()->back()->withInput()->with('error', $error->getMessage());
        }

        (new OneCampusOjtReportModel())->insert([
            'campus_id' => $this->oneCampusInputCampusId(),
            'student_name' => $this->request->getPost('student_name'),
            'origin_school' => $this->request->getPost('origin_school'),
            'major' => $this->request->getPost('major'),
            'phone' => $this->request->getPost('phone'),
            'ojt_period' => $period['label'],
            'ojt_start_month' => $period['start'],
            'ojt_end_month' => $period['end'],
            'notes' => $this->request->getPost('notes'),
            'created_by' => (int) session('user.id'),
        ]);

        return redirect()->to(site_url('one-campus/ojt'))->with('success', 'Laporan One Campus Five OJT berhasil disimpan.');
    }

    public function editOneCampusOjt(int $id)
    {
        $model = new OneCampusOjtReportModel();
        $ojt = $model->find($id);
        if (! $ojt || ! $this->canManageOneCampusReport($ojt)) {
            return redirect()->to(site_url('one-campus/ojt'))->with('error', 'Data OJT tidak ditemukan atau tidak bisa diakses.');
        }

        $campuses = (new CampusModel())->orderBy('name', 'ASC')->findAll();
        $visibleCampuses = $this->visibleOneCampusCampuses($campuses);

        return $this->render('pages/one_campus_ojt_edit', [
            'title' => 'Kelola Data One Campus Five OJT',
            'active' => 'one-campus-ojt',
            'ojt' => $ojt,
            'campuses' => $visibleCampuses,
        ]);
    }

    public function updateOneCampusOjt(int $id)
    {
        $model = new OneCampusOjtReportModel();
        $report = $model->find($id);
        if (! $report || ! $this->canManageOneCampusReport($report)) {
            return redirect()->to(site_url('one-campus/ojt'))->with('error', 'Data OJT tidak ditemukan atau tidak bisa diakses.');
        }

        $rules = [
            'campus_id' => 'permit_empty|is_natural_no_zero',
            'student_name' => 'required|max_length[160]',
            'origin_school' => 'required|max_length[180]',
            'major' => 'permit_empty|max_length[120]',
            'phone' => 'permit_empty|max_length[40]',
            'ojt_start_month' => 'required|valid_date[Y-m-d]',
            'ojt_end_month' => 'required|valid_date[Y-m-d]',
            'notes' => 'permit_empty|max_length[2000]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        try {
            $period = $this->oneCampusOjtPeriodPayload();
        } catch (\InvalidArgumentException $error) {
            return redirect()->back()->withInput()->with('error', $error->getMessage());
        }

        $model->update($id, [
            'campus_id' => $this->oneCampusInputCampusId($report['campus_id'] ?? null),
            'student_name' => $this->request->getPost('student_name'),
            'origin_school' => $this->request->getPost('origin_school'),
            'major' => $this->request->getPost('major'),
            'phone' => $this->request->getPost('phone'),
            'ojt_period' => $period['label'],
            'ojt_start_month' => $period['start'],
            'ojt_end_month' => $period['end'],
            'notes' => $this->request->getPost('notes'),
        ]);

        return redirect()->to(site_url('one-campus/ojt'))->with('success', 'Laporan One Campus Five OJT berhasil diperbarui.');
    }

    public function deleteOneCampusOjt(int $id)
    {
        $model = new OneCampusOjtReportModel();
        $report = $model->find($id);
        if (! $report || ! $this->canManageOneCampusReport($report)) {
            return redirect()->to(site_url('one-campus/ojt'))->with('error', 'Data OJT tidak ditemukan atau tidak bisa diakses.');
        }

        $model->delete($id);

        return redirect()->to(site_url('one-campus/ojt'))->with('success', 'Laporan One Campus Five OJT berhasil dihapus.');
    }

    public function analytics(): string
    {
        $data = $this->applicationData();
        $selectedCampusId = $this->selectedOneCampusId($data['campuses']);
        $campusScope = $this->currentEventCampusScope();
        if ($campusScope !== null) {
            $selectedCampusId = $campusScope > 0 ? $campusScope : null;
        }
        $selectedYear = $this->selectedAnalyticsYear();
        $selectedMonth = $this->selectedAnalyticsMonth();
        $events = $this->filterEventsByCampus($data['events'], $selectedCampusId);
        $events = $this->filterEventsByYear($events, $selectedYear);
        $events = $this->filterEventsByMonth($events, $selectedMonth);
        $eventCodes = array_fill_keys(array_map(static fn (array $event): string => (string) $event['id'], $events), true);
        $reports = array_values(array_filter($data['reports'], static fn (array $report): bool => isset($eventCodes[(string) ($report['event_id'] ?? '')])));
        $crmRows = $this->crmFollowUpRows($events);
        $crmSummary = $this->analyticsCrmSummary($crmRows);
        $allSchoolReports = (new OneCampusSchoolReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll();
        $allOjtReports = (new OneCampusOjtReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll();
        $allBannerReports = (new OneCampusBannerReportModel())->withCampus()->orderBy('installed_at', 'DESC')->findAll();
        $schoolReports = $this->filterOneCampusAnalyticsRows(
            $allSchoolReports,
            $selectedCampusId,
            $selectedYear,
            $selectedMonth,
            'created_at'
        );
        $ojtReports = $this->filterOjtReportsActiveInPeriod(
            $allOjtReports,
            $selectedCampusId,
            $selectedYear,
            $selectedMonth
        );
        $bannerReports = $this->filterOneCampusAnalyticsRows(
            $allBannerReports,
            $selectedCampusId,
            $selectedYear,
            $selectedMonth,
            'installed_at'
        );

        return $this->render('pages/analytics', [
            'title' => 'Analytics',
            'active' => 'analytics',
            'stats' => $this->analyticsStats($events, $reports, $crmSummary),
            'eventDistribution' => $this->analyticsEventDistribution($events, $data['categoryOptions']),
            'oneCampusSections' => $this->analyticsOneCampusSections($schoolReports, $ojtReports, $bannerReports),
            'events' => $events,
            'campuses' => $data['campuses'],
            'selectedAnalyticsCampusId' => $selectedCampusId,
            'selectedAnalyticsCampusName' => $selectedCampusId === null ? 'Semua kampus' : $this->campusNameById($data['campuses'], $selectedCampusId),
            'selectedAnalyticsYear' => $selectedYear,
            'selectedAnalyticsMonth' => $selectedMonth,
            'analyticsYears' => $this->analyticsYears($data['events'], $allSchoolReports, $allOjtReports, $allBannerReports),
            'selectedAnalyticsPeriodLabel' => $this->analyticsPeriodLabel($selectedYear, $selectedMonth),
            'crmSummary' => $crmSummary,
            'crmRows' => $this->analyticsCrmRows($crmRows),
        ]);
    }

    public function specialAnalytics(): string
    {
        if (! in_array((string) session('user.role'), ['Admin Sistem', 'DMER'], true)) {
            return redirect()->to(site_url('dashboard'))->with('error', 'Role Anda tidak memiliki akses ke Analisis Khusus.');
        }

        $data = $this->applicationData();
        $allSchoolReports = (new OneCampusSchoolReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll();
        $allOjtReports = (new OneCampusOjtReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll();
        $allBannerReports = (new OneCampusBannerReportModel())->withCampus()->orderBy('installed_at', 'DESC')->findAll();
        $periodType = $this->selectedSpecialAnalyticsPeriodType();
        $selectedYear = $this->selectedAnalyticsYear() ?: date('Y');
        $selectedMonth = $periodType === 'month' ? ($this->selectedAnalyticsMonth() ?: date('m')) : '';
        $state = $this->specialAnalyticsState($data['events'], $data['campuses'], $selectedYear, $selectedMonth);
        $crmRows = $this->crmFollowUpRows($state['eventsInPeriod']);
        $crmSummary = $this->analyticsCrmSummary($crmRows);

        return $this->render('pages/special_analytics', [
            'title' => 'Analisis Khusus',
            'active' => 'special-analytics',
            'periodType' => $periodType,
            'selectedYear' => $selectedYear,
            'selectedMonth' => $selectedMonth,
            'analyticsYears' => $this->analyticsYears($data['events'], $allSchoolReports, $allOjtReports, $allBannerReports),
            'periodLabel' => $this->analyticsPeriodLabel($selectedYear, $selectedMonth),
            'summary' => $state['summary'],
            'campusRows' => $state['campusRows'],
            'notifications' => $state['notifications'],
            'monthLabels' => $state['monthLabels'],
            'crmSummary' => $crmSummary,
            'crmRows' => $this->analyticsCrmRows($crmRows),
        ]);
    }

    public function exportSpecialStrategyReport()
    {
        if (! in_array((string) session('user.role'), ['Admin Sistem', 'DMER'], true)) {
            return redirect()->to(site_url('dashboard'))->with('error', 'Role Anda tidak memiliki akses download Analisis Khusus.');
        }

        $year = $this->selectedAnalyticsYear() ?: date('Y');
        $month = $this->selectedAnalyticsMonth() ?: date('m');
        $date = new \DateTimeImmutable($year . '-' . $month . '-01');
        $data = $this->applicationData();

        // One Campus Sixty School (OCTS): hitung berdasarkan klaster PMB yang sedang aktif
        $activePmbPeriod = \App\Models\SystemSettingModel::getSetting('one_campus_default_pmb_period', 'Agustus 2026 - September 2027');
        $allSchoolReports = (new OneCampusSchoolReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll();
        $schoolReports = array_values(array_filter(
            $allSchoolReports,
            static fn (array $row): bool => (trim((string) ($row['pmb_period'] ?? '')) ?: $activePmbPeriod) === $activePmbPeriod
        ));

        $ojtReports = $this->filterOjtReportsActiveInMonth(
            (new OneCampusOjtReportModel())->withCampus()->orderBy('created_at', 'DESC')->findAll(),
            $year,
            $month
        );

        // One Campus Five Spanduk (OCFS): pastikan jumlah sesuai bulan pemasangan spanduknya (installed_at)
        $bannerReports = $this->filterOneCampusAnalyticsRows(
            (new OneCampusBannerReportModel())->withCampus()->orderBy('installed_at', 'DESC')->findAll(),
            null,
            $year,
            $month,
            'installed_at'
        );
        $rows = $this->specialStrategyReportRows(
            $data['events'],
            $data['campuses'],
            $schoolReports,
            $ojtReports,
            $bannerReports,
            $year,
            $month
        );
        $filename = 'laporan-5-strategi-dmer-' . $this->safeFileSegment($date->format('M-y')) . '.xls';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($this->specialStrategyExcelHtml($rows, $date, $activePmbPeriod));
    }

    public function notifications(): string
    {
        $currentUserId = (int) session('user.id');
        $builder = (new NotificationModel())
            ->orderBy('created_at', 'DESC');
        if ($currentUserId > 0) {
            $builder->groupStart()
                ->where('user_id', $currentUserId)
                ->orWhere('user_id', 1)
                ->groupEnd();
        } else {
            $builder->where('user_id', 1);
        }
        $notifications = $builder->findAll(50);

        return $this->render('pages/notifications', [
            'title' => 'Notifikasi',
            'active' => 'notifications',
            'notifications' => $notifications,
        ]);
    }

    public function markNotificationsRead()
    {
        $currentUserId = (int) session('user.id');
        $model = new NotificationModel();
        if ($currentUserId > 0) {
            $model->groupStart()
                ->where('user_id', $currentUserId)
                ->orWhere('user_id', 1)
                ->groupEnd();
        } else {
            $model->where('user_id', 1);
        }

        $model->where('read_at', null)
            ->set(['read_at' => date('Y-m-d H:i:s')])
            ->update();

        return redirect()->to(site_url('notifications'))->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }

    public function users(): string
    {
        $data = $this->applicationData();

        return $this->render('pages/users', [
            'title' => 'Users',
            'active' => 'users',
            'users' => $data['users'],
            'crmUsers' => (new CrmUserModel())
                ->select('crm_users.*, campuses.name AS campus_name, registrars.name AS registered_by_name')
                ->join('campuses', 'campuses.id = crm_users.campus_id', 'left')
                ->join('users AS registrars', 'registrars.id = crm_users.registered_by', 'left')
                ->withDeleted()
                ->orderBy('crm_users.status', 'DESC')
                ->orderBy('campuses.name', 'ASC')
                ->orderBy('crm_users.role', 'ASC')
                ->orderBy('crm_users.full_name', 'ASC')
                ->findAll(),
            'accessOptions' => $this->accessOptions(),
            'roles' => (new RoleModel())->orderBy('is_system', 'DESC')->orderBy('name', 'ASC')->findAll(),
            'campuses' => $data['campuses'],
        ]);
    }

    public function exportUsers()
    {
        if (session('user.role') !== 'Admin Sistem') {
            return redirect()->to(site_url('dashboard'))->with('error', 'Hanya Admin Sistem yang dapat mengunduh data user.');
        }

        $users = (new UserModel())->withDeleted()->orderBy('name', 'ASC')->findAll();
        $campuses = (new CampusModel())->orderBy('name', 'ASC')->findAll();
        $campusNamesById = [];
        foreach ($campuses as $campus) {
            $campusNamesById[(int) ($campus['id'] ?? 0)] = (string) ($campus['name'] ?? '');
        }
        $accessOptions = $this->accessOptions();

        $rows = [[
            'No',
            'Nama',
            'Username',
            'Email',
            'Role',
            'Kampus Pelaksana',
            'Status',
            'Status Arsip',
            'Akses Utama',
            'Terakhir Login',
            'Tanggal Dibuat',
        ]];

        foreach (array_values($users) as $idx => $user) {
            $campusId = (int) ($user['campus_id'] ?? 0);
            $campusName = $campusId > 0 ? ($campusNamesById[$campusId] ?? '-') : '-';

            $decodedAccess = json_decode((string) ($user['access_permissions'] ?? '[]'), true);
            $accessLabels = is_array($decodedAccess)
                ? array_values(array_filter(array_map(
                    static fn (mixed $perm): string => (string) ($accessOptions[(string) $perm] ?? $perm),
                    $decodedAccess
                ), static fn (string $label): bool => trim($label) !== ''))
                : [];

            $rows[] = [
                (string) ($idx + 1),
                (string) ($user['name'] ?? '-'),
                (string) (($user['username'] ?? '') ?: '-'),
                (string) ($user['email'] ?? '-'),
                (string) ($user['role'] ?? '-'),
                $campusName,
                (string) ($user['status'] ?? '-'),
                ! empty($user['deleted_at']) ? 'Terhapus' : 'Aktif',
                $accessLabels !== [] ? implode(', ', $accessLabels) : '-',
                ! empty($user['last_login_at']) ? (string) $user['last_login_at'] : '-',
                ! empty($user['created_at']) ? (string) $user['created_at'] : '-',
            ];
        }

        $filename = 'daftar-user-eventhub-' . date('Ymd-His') . '.xlsx';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($this->xlsxFromRows($rows, 'Daftar User'));
    }

    public function exportCrmUsers()
    {
        if (session('user.role') !== 'Admin Sistem') {
            return redirect()->to(site_url('dashboard'))->with('error', 'Hanya Admin Sistem yang dapat mengunduh data akun CRM.');
        }

        $crmUsers = (new CrmUserModel())
            ->select('crm_users.*, campuses.name AS campus_name, registrars.name AS registered_by_name')
            ->join('campuses', 'campuses.id = crm_users.campus_id', 'left')
            ->join('users AS registrars', 'registrars.id = crm_users.registered_by', 'left')
            ->withDeleted()
            ->orderBy('crm_users.status', 'DESC')
            ->orderBy('campuses.name', 'ASC')
            ->orderBy('crm_users.role', 'ASC')
            ->orderBy('crm_users.full_name', 'ASC')
            ->findAll();

        $rows = [[
            'No',
            'Nama Lengkap',
            'Username',
            'Role CRM',
            'Kampus Agent',
            'Status',
            'Status Arsip',
            'Didaftarkan Oleh',
            'Terakhir Login',
            'Tanggal Dibuat',
        ]];

        foreach (array_values($crmUsers) as $idx => $crmUser) {
            $rows[] = [
                (string) ($idx + 1),
                (string) ($crmUser['full_name'] ?? '-'),
                (string) ($crmUser['username'] ?? '-'),
                (string) ($crmUser['role'] ?? '-'),
                (string) (($crmUser['campus_name'] ?? '') ?: 'Tanpa kampus'),
                (string) ($crmUser['status'] ?? '-'),
                ! empty($crmUser['deleted_at']) ? 'Terhapus' : 'Aktif',
                (string) (($crmUser['registered_by_name'] ?? '') ?: 'Admin Sistem'),
                ! empty($crmUser['last_login_at']) ? (string) $crmUser['last_login_at'] : '-',
                ! empty($crmUser['created_at']) ? (string) $crmUser['created_at'] : '-',
            ];
        }

        $filename = 'daftar-user-crm-' . date('Ymd-His') . '.xlsx';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($this->xlsxFromRows($rows, 'Akun CRM Agent'));
    }

    public function impersonateUser($id)
    {
        $currentRole = (string) session('user.role');
        $impersonator = session('impersonator');
        $isSuperAdmin = $currentRole === 'Admin Sistem' || (($impersonator['role'] ?? '') === 'Admin Sistem');

        if (! $isSuperAdmin) {
            return redirect()->to(site_url('dashboard'))->with('error', 'Hanya Super Admin yang memiliki akses fasilitas impersonate.');
        }

        $userModel = new UserModel();
        $targetUser = $userModel->withDeleted()->find((int) $id);
        if (! $targetUser) {
            return redirect()->to(site_url('users'))->with('error', 'User tujuan tidak ditemukan.');
        }

        if (! empty($targetUser['deleted_at']) || ($targetUser['status'] ?? '') !== 'Aktif') {
            return redirect()->to(site_url('users'))->with('error', 'Hanya akun user yang berstatus Aktif yang dapat di-impersonate.');
        }

        $originalAdmin = $impersonator ?: session('user');
        if ((int) $targetUser['id'] === (int) $originalAdmin['id']) {
            return redirect()->to(site_url('users'))->with('error', 'Anda sudah berada di akun tersebut.');
        }

        $permissions = [];
        $decoded = json_decode((string) ($targetUser['access_permissions'] ?? '[]'), true);
        if (is_array($decoded) && ! empty($decoded)) {
            $permissions = $decoded;
        } else {
            $role = (new RoleModel())->where('name', $targetUser['role'])->first();
            $decodedRole = json_decode((string) ($role['default_permissions'] ?? '[]'), true);
            $permissions = is_array($decodedRole) ? $decodedRole : ['dashboard'];
        }

        if (! in_array('dashboard', $permissions, true)) {
            array_unshift($permissions, 'dashboard');
        }

        $sessionData = [
            'isLoggedIn' => true,
            'is_impersonating' => true,
            'impersonator' => [
                'id' => (int) $originalAdmin['id'],
                'name' => (string) $originalAdmin['name'],
                'username' => (string) ($originalAdmin['username'] ?? ''),
                'email' => (string) $originalAdmin['email'],
                'role' => (string) $originalAdmin['role'],
                'campus_id' => $originalAdmin['campus_id'] ?? null,
                'permissions' => $originalAdmin['permissions'] ?? ['dashboard'],
            ],
            'user' => [
                'id' => (int) $targetUser['id'],
                'name' => (string) $targetUser['name'],
                'username' => (string) ($targetUser['username'] ?? ''),
                'email' => (string) $targetUser['email'],
                'role' => (string) $targetUser['role'],
                'campus_id' => $targetUser['campus_id'] ?? null,
                'permissions' => $permissions,
            ],
        ];

        if (method_exists(session(), 'set')) {
            session()->set($sessionData);
            session()->remove('crmLoggedIn');
            session()->remove('crmUser');
        } else {
            session()->put($sessionData);
            session()->forget(['crmLoggedIn', 'crmUser']);
        }

        (new \App\Libraries\EventHubCrmBridge())->signIn();

        return redirect()->to(site_url('dashboard'))->with('success', 'Mode Impersonate Aktif: Anda sedang masuk dan memantau sistem sebagai ' . $targetUser['name'] . ' (' . $targetUser['role'] . ').');
    }

    public function leaveImpersonation()
    {
        $impersonator = session('impersonator');
        if (! $impersonator) {
            return redirect()->to(site_url('dashboard'))->with('error', 'Anda tidak sedang dalam sesi impersonate.');
        }

        $targetUserName = (string) (session('user.name') ?: 'User');

        $sessionData = [
            'isLoggedIn' => true,
            'user' => $impersonator,
        ];

        if (method_exists(session(), 'set')) {
            session()->set($sessionData);
            session()->remove('impersonator');
            session()->remove('is_impersonating');
            session()->remove('crmLoggedIn');
            session()->remove('crmUser');
        } else {
            session()->put($sessionData);
            session()->forget(['impersonator', 'is_impersonating', 'crmLoggedIn', 'crmUser']);
        }

        (new \App\Libraries\EventHubCrmBridge())->signIn();

        return redirect()->to(site_url('users'))->with('success', 'Telah keluar dari akun ' . $targetUserName . ' dan kembali ke akun Super Admin (' . $impersonator['name'] . ').');
    }

    public function masterData(): string
    {
        CampusModel::ensureLocationColumnsOnce();
        CampusModel::seedDefaultCampusLocationsOnce();

        return $this->render('pages/master_data', [
            'title' => 'Master Data',
            'active' => 'master-data',
            'campuses' => (new CampusModel())->withDeleted()->orderBy('name', 'ASC')->findAll(),
            'categories' => (new EventCategoryModel())->withDeleted()->orderBy('name', 'ASC')->findAll(),
        ]);
    }

    public function seedCampusLocations()
    {
        CampusModel::ensureLocationColumnsOnce();
        $updated = CampusModel::seedDefaultCampusLocationsOnce(true);

        return redirect()->to(site_url('master-data'))->with(
            'success',
            $updated > 0
                ? "Berhasil mengisi alamat lengkap, koordinat & zona wilayah untuk {$updated} kampus."
                : 'Seluruh data alamat & zona kampus sudah lengkap terisi.'
        );
    }

    private function extractCampusLocationPayload(string $campusName, bool $fillMissingDefaults = false): array
    {
        $address = trim((string) $this->request->getPost('address'));
        $city = trim((string) $this->request->getPost('city'));
        $coverageCities = trim((string) $this->request->getPost('coverage_cities'));
        $coverageDistricts = trim((string) $this->request->getPost('coverage_districts'));
        $rawLat = trim((string) $this->request->getPost('latitude'));
        $rawLng = trim((string) $this->request->getPost('longitude'));

        $lat = is_numeric($rawLat) ? round((float) $rawLat, 7) : null;
        $lng = is_numeric($rawLng) ? round((float) $rawLng, 7) : null;
        if ($lat !== null && ($lat < -90.0 || $lat > 90.0)) {
            $lat = null;
        }
        if ($lng !== null && ($lng < -180.0 || $lng > 180.0)) {
            $lng = null;
        }

        if ($fillMissingDefaults) {
            $default = \App\Libraries\SchoolMapGeoService::defaultCampusProfile($campusName);
            if ($default !== null) {
                if ($address === '') {
                    $address = $default['address'];
                }
                if ($city === '') {
                    $city = $default['city'];
                }
                if ($lat === null || $lng === null) {
                    $lat = $default['lat'];
                    $lng = $default['lng'];
                }
                if ($coverageCities === '') {
                    $coverageCities = $default['coverage_cities'];
                }
                if ($coverageDistricts === '') {
                    $coverageDistricts = $default['coverage_districts'];
                }
            }
        }

        return [
            'address' => $address !== '' ? $address : null,
            'city' => $city !== '' ? strtoupper($city) : null,
            'latitude' => $lat,
            'longitude' => $lng,
            'coverage_cities' => $coverageCities !== '' ? strtoupper($coverageCities) : null,
            'coverage_districts' => $coverageDistricts !== '' ? strtoupper($coverageDistricts) : null,
        ];
    }

    public function storeCampus()
    {
        CampusModel::ensureLocationColumnsOnce();

        $name = $this->normalizedCampusName((string) $this->request->getPost('name'));
        if ($name === '') {
            return redirect()->back()->withInput()->with('error', 'Nama kampus wajib diisi.');
        }

        $locationPayload = $this->extractCampusLocationPayload($name, true);
        $campusModel = new CampusModel();
        $existing = $campusModel->withDeleted()->where('name', $name)->first();
        if ($existing && ! empty($existing['deleted_at'])) {
            db_connect()
                ->table('campuses')
                ->where('id', $existing['id'])
                ->update(array_merge([
                    'name' => $name,
                    'created_by' => (int) session('user.id'),
                    'deleted_at' => null,
                    'updated_at' => date('Y-m-d H:i:s'),
                ], $locationPayload));

            return redirect()->to(site_url('master-data'))->with('success', 'Kampus berhasil diaktifkan kembali.');
        }

        if ($existing) {
            return redirect()->back()->withInput()->with('error', 'Nama kampus sudah terdaftar.');
        }

        $ok = $campusModel->insert(array_merge([
            'name' => $name,
            'created_by' => (int) session('user.id'),
        ], $locationPayload));

        if (! $ok) {
            return redirect()->back()->withInput()->with('error', implode(' ', $campusModel->errors()));
        }

        return redirect()->to(site_url('master-data'))->with('success', 'Kampus pelaksana berhasil ditambahkan.');
    }

    public function updateCampus(int $id)
    {
        CampusModel::ensureLocationColumnsOnce();

        $campusModel = new CampusModel();
        $campus = $campusModel->withDeleted()->find($id);
        if (! $campus) {
            return redirect()->to(site_url('master-data'))->with('error', 'Kampus tidak ditemukan.');
        }

        $name = $this->normalizedCampusName((string) $this->request->getPost('name'));
        if ($name === '') {
            return redirect()->to(site_url('master-data'))->with('error', 'Nama kampus wajib diisi.');
        }

        $duplicate = $campusModel->withDeleted()->where('name', $name)->where('id !=', $id)->first();
        if ($duplicate) {
            return redirect()->to(site_url('master-data'))->with('error', 'Nama kampus sudah dipakai.');
        }

        $payload = ['name' => $name];
        if ($this->request->getPost('address') !== null || $this->request->getPost('city') !== null || $this->request->getPost('coverage_cities') !== null) {
            $payload = array_merge($payload, $this->extractCampusLocationPayload($name, false));
        }

        $campusModel->update($id, $payload);

        return redirect()->to(site_url('master-data'))->with('success', 'Data kampus berhasil diperbarui.');
    }

    public function deleteCampus(int $id)
    {
        $campusModel = new CampusModel();
        $campus = $campusModel->find($id);
        if (! $campus) {
            return redirect()->to(site_url('master-data'))->with('error', 'Kampus tidak ditemukan atau sudah dinonaktifkan.');
        }

        $used = (new EventModel())->where('campus_id', $id)->countAllResults();
        if ($used > 0) {
            return redirect()->to(site_url('master-data'))->with('error', 'Kampus masih dipakai oleh event dan tidak dapat dinonaktifkan.');
        }

        $usedByUsers = (new UserModel())->withDeleted()->where('campus_id', $id)->countAllResults();
        if ($usedByUsers > 0) {
            return redirect()->to(site_url('master-data'))->with('error', 'Kampus masih dipakai oleh user dan tidak dapat dinonaktifkan.');
        }

        $campusModel->delete($id);

        return redirect()->to(site_url('master-data'))->with('success', 'Kampus berhasil dinonaktifkan.');
    }

    public function storeEventCategory()
    {
        $name = $this->normalizedCategoryName((string) $this->request->getPost('name'));
        if ($name === '') {
            return redirect()->back()->withInput()->with('error', 'Nama kategori wajib diisi.');
        }

        $categoryModel = new EventCategoryModel();
        $existing = $categoryModel->withDeleted()->where('name', $name)->first();
        if ($existing && ! empty($existing['deleted_at'])) {
            db_connect()
                ->table('event_categories')
                ->where('id', $existing['id'])
                ->update([
                    'name' => $name,
                    'created_by' => (int) session('user.id'),
                    'deleted_at' => null,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

            return redirect()->to(site_url('master-data'))->with('success', 'Kategori event berhasil diaktifkan kembali.');
        }

        if ($existing) {
            return redirect()->back()->withInput()->with('error', 'Nama kategori sudah terdaftar.');
        }

        $ok = $categoryModel->insert([
            'name' => $name,
            'created_by' => (int) session('user.id'),
        ]);

        if (! $ok) {
            return redirect()->back()->withInput()->with('error', implode(' ', $categoryModel->errors()));
        }

        return redirect()->to(site_url('master-data'))->with('success', 'Kategori event berhasil ditambahkan.');
    }

    public function updateEventCategory(int $id)
    {
        $categoryModel = new EventCategoryModel();
        $category = $categoryModel->withDeleted()->find($id);
        if (! $category) {
            return redirect()->to(site_url('master-data'))->with('error', 'Kategori tidak ditemukan.');
        }

        $name = $this->normalizedCategoryName((string) $this->request->getPost('name'));
        if ($name === '') {
            return redirect()->to(site_url('master-data'))->with('error', 'Nama kategori wajib diisi.');
        }

        $duplicate = $categoryModel->withDeleted()->where('name', $name)->where('id !=', $id)->first();
        if ($duplicate) {
            return redirect()->to(site_url('master-data'))->with('error', 'Nama kategori sudah dipakai.');
        }

        $oldName = (string) $category['name'];
        $categoryModel->update($id, ['name' => $name]);

        if ($oldName !== $name) {
            db_connect()
                ->table('events')
                ->where('category', $oldName)
                ->update([
                    'category' => $name,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
        }

        return redirect()->to(site_url('master-data'))->with('success', 'Kategori event berhasil diperbarui.');
    }

    public function deleteEventCategory(int $id)
    {
        $categoryModel = new EventCategoryModel();
        $category = $categoryModel->find($id);
        if (! $category) {
            return redirect()->to(site_url('master-data'))->with('error', 'Kategori tidak ditemukan atau sudah dinonaktifkan.');
        }

        $used = (new EventModel())->where('category', $category['name'])->countAllResults();
        if ($used > 0) {
            return redirect()->to(site_url('master-data'))->with('error', 'Kategori masih dipakai oleh event dan tidak dapat dinonaktifkan.');
        }

        $categoryModel->delete($id);

        return redirect()->to(site_url('master-data'))->with('success', 'Kategori event berhasil dinonaktifkan.');
    }

    public function storeUser()
    {
        $password = (string) $this->request->getPost('password');

        if ($password === '') {
            $password = 'password';
        }

        $role = $this->activeRoleByName((string) $this->request->getPost('role'));
        if (! $role) {
            return redirect()->back()->withInput()->with('error', 'Kategori role tidak valid atau sudah dihapus.');
        }

        $userModel = new UserModel();
        $permissions = $this->selectedPermissions('access_permissions', $this->permissionsFromRole($role));
        $campusId = $this->userCampusIdForRole($role['name']);
        $newStatus = (string) ($this->request->getPost('status') ?: 'Aktif');
        if ($this->roleRequiresCampus($role['name']) && $newStatus === 'Aktif' && $campusId === null) {
            return redirect()->back()->withInput()->with('error', 'Pilih kampus pelaksana untuk role ' . $role['name'] . '.');
        }

        $ok = $userModel->insert([
            'name' => $this->request->getPost('name'),
            'username' => strtolower(trim((string) $this->request->getPost('username'))),
            'email' => strtolower(trim((string) $this->request->getPost('email'))),
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => $role['name'],
            'campus_id' => $campusId,
            'access_permissions' => json_encode($permissions),
            'status' => $newStatus,
        ]);

        if (! $ok) {
            return redirect()->back()->withInput()->with('error', implode(' ', $userModel->errors()));
        }

        return redirect()->to(site_url('users'))->with('success', 'User baru berhasil dibuat.');
    }

    public function updateUser(int $id)
    {
        $userModel = new UserModel();
        $user = $userModel->withDeleted()->find($id);

        if (! $user) {
            return redirect()->to(site_url('users'))->with('error', 'User tidak ditemukan.');
        }

        $newRole = (string) $this->request->getPost('role');
        $role = $this->activeRoleByName($newRole);
        if (! $role) {
            return redirect()->to(site_url('users'))->with('error', 'Kategori role tidak valid atau sudah dihapus.');
        }

        $newRole = $role['name'];
        $newStatus = (string) $this->request->getPost('status');
        $permissions = $this->selectedPermissions('access_permissions', $this->permissionsFromRole($role));
        $campusId = $this->userCampusIdForRole($newRole, $user['campus_id'] ?? null);
        if ($this->roleRequiresCampus($newRole) && $newStatus === 'Aktif' && $campusId === null) {
            return redirect()->to(site_url('users'))->with('error', 'Pilih kampus pelaksana untuk role ' . $newRole . '.');
        }

        if ((int) session('user.id') === $id && ($newRole !== 'Admin Sistem' || $newStatus !== 'Aktif' || ! in_array('users', $permissions, true))) {
            return redirect()->to(site_url('users'))->with('error', 'Anda tidak dapat mengubah role/status atau menghapus akses Users dari akun admin yang sedang dipakai.');
        }

        if ($user['role'] === 'Admin Sistem' && ($newRole !== 'Admin Sistem' || $newStatus !== 'Aktif') && $this->activeAdminCount($id) === 0) {
            return redirect()->to(site_url('users'))->with('error', 'Minimal harus ada satu Admin Sistem aktif.');
        }

        $newEmail = strtolower(trim((string) $this->request->getPost('email')));
        $newName = (string) $this->request->getPost('name');
        $newPassword = (string) $this->request->getPost('password');
        $shouldEmailActivation = ($user['status'] ?? '') === 'Review' && $newStatus === 'Aktif';

        if ($newPassword !== '' && strlen($newPassword) < 6) {
            return redirect()->to(site_url('users'))->withInput()->with('error', 'Password baru minimal 6 karakter.');
        }

        $userData = [
            'id' => $id,
            'name' => $newName,
            'username' => strtolower(trim((string) $this->request->getPost('username'))),
            'email' => $newEmail,
            'role' => $newRole,
            'campus_id' => $campusId,
            'access_permissions' => json_encode($permissions),
            'status' => $newStatus,
        ];

        if ($newPassword !== '') {
            $userData['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
        }

        $ok = $userModel->update($id, $userData);

        if (! $ok) {
            return redirect()->back()->withInput()->with('error', implode(' ', $userModel->errors()));
        }

        $emailSent = true;
        if ($shouldEmailActivation) {
            $emailSent = $this->sendUserActivationEmail($newEmail, $newName);

            (new NotificationModel())->insert([
                'user_id' => $id,
                'type' => 'user',
                'message' => 'Akun Anda telah aktif dan dapat digunakan untuk login.',
            ]);
        }

        if ((int) session('user.id') === $id) {
            session()->put('user.name', $newName);
            session()->put('user.username', strtolower(trim((string) $this->request->getPost('username'))));
            session()->put('user.email', $newEmail);
            session()->put('user.role', $newRole);
            session()->put('user.campus_id', $campusId);
            session()->put('user.permissions', $newRole === 'Admin Sistem' ? array_keys($this->accessOptions()) : $permissions);
        }

        $message = 'User berhasil diperbarui.';
        if ($shouldEmailActivation) {
            $message .= $emailSent ? ' Email aktivasi telah dikirim ke user.' : ' Namun email aktivasi gagal dikirim. Periksa konfigurasi email.';
        }

        return redirect()->to(site_url('users'))->with($emailSent ? 'success' : 'error', $message);
    }

    public function deleteUser(int $id)
    {
        $userModel = new UserModel();
        $user = $userModel->find($id);

        if (! $user) {
            return redirect()->to(site_url('users'))->with('error', 'User tidak ditemukan atau sudah dihapus.');
        }

        if ((int) session('user.id') === $id) {
            return redirect()->to(site_url('users'))->with('error', 'Anda tidak dapat menghapus akun yang sedang dipakai.');
        }

        if ($user['role'] === 'Admin Sistem' && $this->activeAdminCount($id) === 0) {
            return redirect()->to(site_url('users'))->with('error', 'Minimal harus ada satu Admin Sistem aktif.');
        }

        $userModel->update($id, ['status' => 'Nonaktif']);
        $userModel->delete($id);

        return redirect()->to(site_url('users'))->with('success', 'User berhasil dihapus secara soft delete.');
    }

    public function forceDeleteUser(int $id)
    {
        $userModel = new UserModel();
        $user = $userModel->withDeleted()->find($id);

        if (! $user) {
            return redirect()->to(site_url('users'))->with('error', 'User tidak ditemukan.');
        }

        if ((int) session('user.id') === $id) {
            return redirect()->to(site_url('users'))->with('error', 'Anda tidak dapat menghapus permanen akun yang sedang dipakai.');
        }

        if (empty($user['deleted_at'])) {
            return redirect()->to(site_url('users'))->with('error', 'Nonaktifkan user terlebih dahulu sebelum menghapus permanen dari database.');
        }

        if ($user['role'] === 'Admin Sistem' && $this->activeAdminCount($id) === 0) {
            return redirect()->to(site_url('users'))->with('error', 'Minimal harus ada satu Admin Sistem aktif.');
        }

        $userModel->delete($id, true);

        return redirect()->to(site_url('users'))->with('success', 'User berhasil dihapus permanen dari database.');
    }

    public function restoreUser(int $id)
    {
        $userModel = new UserModel();
        $user = $userModel->withDeleted()->find($id);

        if (! $user) {
            return redirect()->to(site_url('users'))->with('error', 'User tidak ditemukan.');
        }

        db_connect()
            ->table('users')
            ->where('id', $id)
            ->update([
                'deleted_at' => null,
                'status' => 'Aktif',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

        return redirect()->to(site_url('users'))->with('success', 'User berhasil diaktifkan ulang.');
    }

    public function resetUserPassword(int $id)
    {
        $password = (string) $this->request->getPost('password');

        if (strlen($password) < 6) {
            return redirect()->to(site_url('users'))->with('error', 'Password baru minimal 6 karakter.');
        }

        $userModel = new UserModel();
        $user = $userModel->withDeleted()->find($id);

        if (! $user) {
            return redirect()->to(site_url('users'))->with('error', 'User tidak ditemukan.');
        }

        $updated = db_connect()
            ->table('users')
            ->where('id', $id)
            ->where('deleted_at', null)
            ->update([
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

        if (! $updated) {
            return redirect()->to(site_url('users'))->with('error', 'Password user gagal direset. Coba lagi.');
        }

        return redirect()->to(site_url('users'))->with('success', 'Password user berhasil direset.');
    }

    public function storeCrmUser()
    {
        $password = (string) $this->request->getPost('password');

        if (strlen($password) < 6) {
            return redirect()->to(site_url('users'))->withInput()->with('error', 'Password akun CRM minimal 6 karakter.');
        }

        $model = new CrmUserModel();
        $ok = $model->insert([
            'username' => strtolower(trim((string) ($this->request->getPost('crm_username') ?: $this->request->getPost('username')))),
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'full_name' => trim((string) $this->request->getPost('full_name')),
            'role' => $this->normalizedCrmRole((string) $this->request->getPost('role')),
            'status' => $this->normalizedCrmStatus((string) $this->request->getPost('status')),
            'campus_id' => $this->optionalCrmCampusId(),
            'registered_by' => (int) session('user.id'),
        ]);

        if (! $ok) {
            return redirect()->to(site_url('users'))->withInput()->with('error', implode(' ', $model->errors()));
        }

        return redirect()->to(site_url('users'))->with('success', 'Akun CRM berhasil dibuat.');
    }

    public function updateCrmUser(int $id)
    {
        $model = new CrmUserModel();
        $user = $model->withDeleted()->find($id);

        if (! $user) {
            return redirect()->to(site_url('users'))->with('error', 'Akun CRM tidak ditemukan.');
        }

        $ok = $model->update($id, [
            'id' => $id,
            'username' => strtolower(trim((string) $this->request->getPost('username'))),
            'full_name' => trim((string) $this->request->getPost('full_name')),
            'role' => $this->normalizedCrmRole((string) $this->request->getPost('role')),
            'status' => $this->normalizedCrmStatus((string) $this->request->getPost('status')),
            'campus_id' => $this->optionalCrmCampusId($user['campus_id'] ?? null),
        ]);

        if (! $ok) {
            return redirect()->to(site_url('users'))->withInput()->with('error', implode(' ', $model->errors()));
        }

        return redirect()->to(site_url('users'))->with('success', 'Akun CRM berhasil diperbarui.');
    }

    public function deleteCrmUser(int $id)
    {
        $model = new CrmUserModel();
        $user = $model->find($id);

        if (! $user) {
            return redirect()->to(site_url('users'))->with('error', 'Akun CRM tidak ditemukan atau sudah dihapus.');
        }

        if (($user['status'] ?? '') !== 'Inactive') {
            return redirect()->to(site_url('users'))->with('error', 'Nonaktifkan akun CRM terlebih dahulu sebelum menghapus.');
        }

        $model->delete($id);

        return redirect()->to(site_url('users'))->with('success', 'Akun CRM berhasil dihapus.');
    }

    public function forceDeleteCrmUser(int $id)
    {
        $model = new CrmUserModel();
        $user = $model->withDeleted()->find($id);

        if (! $user) {
            return redirect()->to(site_url('users'))->with('error', 'Akun CRM tidak ditemukan.');
        }

        if ((int) session('crmUser.id') === $id) {
            return redirect()->to(site_url('users'))->with('error', 'Anda tidak dapat menghapus permanen akun CRM yang sedang dipakai.');
        }

        if (empty($user['deleted_at'])) {
            return redirect()->to(site_url('users'))->with('error', 'Nonaktifkan akun CRM terlebih dahulu sebelum menghapus dari database.');
        }

        $model->delete($id, true);

        return redirect()->to(site_url('users'))->with('success', 'Akun CRM berhasil dihapus permanen dari database.');
    }

    public function restoreCrmUser(int $id)
    {
        $model = new CrmUserModel();
        $user = $model->withDeleted()->find($id);

        if (! $user) {
            return redirect()->to(site_url('users'))->with('error', 'Akun CRM tidak ditemukan.');
        }

        db_connect()
            ->table('crm_users')
            ->where('id', $id)
            ->update([
                'deleted_at' => null,
                'status' => 'Active',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

        return redirect()->to(site_url('users'))->with('success', 'Akun CRM berhasil diaktifkan ulang.');
    }

    public function resetCrmUserPassword(int $id)
    {
        $password = (string) $this->request->getPost('password');

        if (strlen($password) < 6) {
            return redirect()->to(site_url('users'))->with('error', 'Password CRM baru minimal 6 karakter.');
        }

        $model = new CrmUserModel();
        $user = $model->withDeleted()->find($id);

        if (! $user) {
            return redirect()->to(site_url('users'))->with('error', 'Akun CRM tidak ditemukan.');
        }

        $updated = db_connect()
            ->table('crm_users')
            ->where('id', $id)
            ->where('deleted_at', null)
            ->update([
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

        if (! $updated) {
            return redirect()->to(site_url('users'))->with('error', 'Password akun CRM gagal direset. Coba lagi.');
        }

        return redirect()->to(site_url('users'))->with('success', 'Password akun CRM berhasil direset.');
    }

    public function storeRole()
    {
        $roleModel = new RoleModel();
        $name = $this->normalizedRoleName((string) $this->request->getPost('name'));
        $permissions = $this->selectedPermissions('default_permissions');

        $ok = $roleModel->insert([
            'name' => $name,
            'description' => trim((string) $this->request->getPost('description')) ?: null,
            'is_system' => 0,
            'default_permissions' => json_encode($permissions),
        ]);

        if (! $ok) {
            return redirect()->back()->withInput()->with('error', implode(' ', $roleModel->errors()));
        }

        return redirect()->to(site_url('users'))->with('success', 'Kategori role berhasil ditambahkan.');
    }

    public function updateRole(int $id)
    {
        $roleModel = new RoleModel();
        $role = $roleModel->find($id);

        if (! $role) {
            return redirect()->to(site_url('users'))->with('error', 'Kategori role tidak ditemukan.');
        }

        $name = $role['name'];
        if ((int) $role['is_system'] !== 1) {
            $name = $this->normalizedRoleName((string) $this->request->getPost('name'));
        }

        $permissions = $role['name'] === 'Admin Sistem'
            ? array_keys($this->accessOptions())
            : $this->selectedPermissions('default_permissions');

        $ok = $roleModel->update($id, [
            'id' => $id,
            'name' => $name,
            'description' => trim((string) $this->request->getPost('description')) ?: null,
            'default_permissions' => json_encode($permissions),
        ]);

        if (! $ok) {
            return redirect()->back()->withInput()->with('error', implode(' ', $roleModel->errors()));
        }

        if ($name !== $role['name']) {
            db_connect()
                ->table('users')
                ->where('role', $role['name'])
                ->update([
                    'role' => $name,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
        }

        return redirect()->to(site_url('users'))->with('success', 'Kategori role berhasil diperbarui.');
    }

    public function deleteRole(int $id)
    {
        $roleModel = new RoleModel();
        $role = $roleModel->find($id);

        if (! $role) {
            return redirect()->to(site_url('users'))->with('error', 'Kategori role tidak ditemukan atau sudah dihapus.');
        }

        if ((int) $role['is_system'] === 1 || $role['name'] === 'Admin Sistem') {
            return redirect()->to(site_url('users'))->with('error', 'Role sistem tidak dapat dihapus.');
        }

        $usersInRole = (new UserModel())->withDeleted()->where('role', $role['name'])->countAllResults();
        if ($usersInRole > 0) {
            return redirect()->to(site_url('users'))->with('error', 'Role masih dipakai oleh user. Pindahkan user ke role lain terlebih dahulu.');
        }

        $roleModel->delete($id, true);

        return redirect()->to(site_url('users'))->with('success', 'Kategori role berhasil dihapus.');
    }

    private function render(string $view, array $data = []): string
    {
        $currentUserId = (int) session('user.id');
        if (! isset($data['unreadNotificationsCount'])) {
            $unreadQuery = (new NotificationModel())->where('read_at', null);
            if ($currentUserId > 0) {
                $unreadQuery->groupStart()
                    ->where('user_id', $currentUserId)
                    ->orWhere('user_id', 1)
                    ->groupEnd();
                $data['unreadNotificationsCount'] = $unreadQuery->countAllResults();
            } else {
                $data['unreadNotificationsCount'] = 0;
            }
        }
        $data['content'] = view($view, $data);
        $data['currentUser'] = session('user') ?: [
            'name' => 'Guest',
            'role' => 'Guest',
            'email' => '',
            'permissions' => [],
        ];
        $data['demoRoles'] = (new RoleModel())->orderBy('is_system', 'DESC')->orderBy('name', 'ASC')->findAll();

        return view('layouts/dashboard', $data)->render();
    }

    private function manageableTaskEvents(): array
    {
        $builder = (new EventModel())->withCreator()->orderBy('events.event_date', 'DESC');
        $this->applyEventCampusScope($builder);
        $events = $builder->findAll();

        return array_values(array_filter($events, fn (array $event): bool => $this->canManageEventChecklist($event)));
    }

    private function applicationData(): array
    {
        $this->completePastApprovedEvents();
        $eventBuilder = (new EventModel())->withCreator()->orderBy('event_date', 'ASC');
        $this->applyEventCampusScope($eventBuilder);
        $rawEvents = $eventBuilder->findAll();
        foreach ($rawEvents as $rawEvent) {
            $this->eventCodeCache[(int) $rawEvent['id']] = (string) $rawEvent['code'];
        }
        $events = array_map(fn (array $event) => $this->normalizeEvent($event), $rawEvents);
        $campuses = $this->visibleCampuses((new CampusModel())->orderBy('name', 'ASC')->findAll());
        $categoryOptions = (new EventCategoryModel())->orderBy('name', 'ASC')->findAll();
        $users = (new UserModel())->withDeleted()->orderBy('name', 'ASC')->findAll();
        $proposals = array_map(fn (array $item) => $this->normalizeDocument($item), (new ProposalModel())->findAll());
        $reports = $this->reportsForCompletedEvents($events);
        $calendarIntegrations = (new CalendarIntegrationModel())->findAll();
        $notifications = (new NotificationModel())
            ->where('user_id', (int) session('user.id'))
            ->orWhere('user_id', 1)
            ->orderBy('created_at', 'DESC')
            ->findAll(8);

        return [
            'stats' => $this->stats($rawEvents, $reports),
            'categories' => $this->categories($rawEvents),
            'categoryOptions' => $categoryOptions,
            'campuses' => $campuses,
            'users' => $users,
            'events' => $events,
            'proposals' => $proposals,
            'reports' => $reports,
            'notifications' => $notifications,
            'activities' => $this->activities($events, $reports),
            'calendarIntegrations' => $this->calendarIntegrationsByEvent($calendarIntegrations),
        ];
    }

    private function completePastApprovedEvents(): void
    {
        db_connect()
            ->table('events')
            ->where('status', 'disetujui')
            ->groupStart()
                ->where('event_end_date <', date('Y-m-d'))
                ->orGroupStart()
                    ->where('event_end_date', null)
                    ->where('event_date <', date('Y-m-d'))
                ->groupEnd()
            ->groupEnd()
            ->where('deleted_at', null)
            ->update([
                'status' => 'selesai',
                'progress' => 100,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
    }

    private function eventDateRangeInput(): array
    {
        $start = trim((string) $this->request->getPost('event_date'));
        $end = trim((string) $this->request->getPost('event_end_date'));
        $usesRange = (string) $this->request->getPost('use_date_range') === '1';

        if (! $usesRange) {
            return ['start' => $start, 'end' => null, 'error' => ''];
        }

        if ($end === '') {
            return ['start' => $start, 'end' => null, 'error' => 'Tanggal akhir pelaksanaan wajib diisi untuk event rentang hari.'];
        }

        if ($start !== '' && $end < $start) {
            return ['start' => $start, 'end' => null, 'error' => 'Tanggal akhir pelaksanaan tidak boleh lebih awal dari tanggal awal pelaksanaan.'];
        }

        return ['start' => $start, 'end' => $end, 'error' => ''];
    }

    private function normalizeEvent(array $event): array
    {
        $eventDate = (string) ($event['event_date'] ?? '');
        $eventEndDate = (string) ($event['event_end_date'] ?? '');
        $campus = trim((string) ($event['campus_name'] ?? $event['campus'] ?? ''));
        if ($campus === '' || $campus === 'Belum ditentukan') {
            $campusId = (int) ($event['campus_id'] ?? 0);
            if ($campusId > 0) {
                $campusRow = (new CampusModel())->find($campusId);
                if ($campusRow && ! empty($campusRow['name'])) {
                    $campus = (string) $campusRow['name'];
                }
            }
        }
        if ($campus === '') {
            $campus = 'UBSI Kampus Pelaksana';
        }

        return [
            'id' => $event['code'],
            'db_id' => $event['id'],
            'title' => $event['title'],
            'category' => $event['category'],
            'campus_id' => $event['campus_id'] ?? null,
            'campus' => $campus,
            'campus_name' => $campus,
            'calendar_campus' => $this->calendarCampusKey($campus),
            'date' => $eventDate,
            'end_date' => $eventEndDate,
            'date_label' => $this->eventDateLabel($eventDate, $eventEndDate),
            'date_compact_label' => $this->eventDateCompactLabel($eventDate, $eventEndDate),
            'time' => substr((string) $event['event_time'], 0, 5),
            'location' => $event['location'],
            'status' => strtolower(trim((string) $event['status'])),
            'created_by' => $event['creator_name'] ?? $event['created_by'],
            'participants_count' => (int) $event['participants_count'],
            'budget' => 'Rp ' . number_format((float) $event['budget'], 0, ',', '.'),
            'progress' => (int) $event['progress'],
            'description' => $event['description'] ?? '',
            'can_delete' => $this->canDeleteEvent($event),
        ];
    }

    private function eventDateLabel(string $start, ?string $end = null): string
    {
        if ($start === '') {
            return '-';
        }

        $startLabel = date('d M Y', strtotime($start));
        $end = trim((string) $end);

        if ($end === '' || $end === $start) {
            return $startLabel;
        }

        return $startLabel . ' - ' . date('d M Y', strtotime($end));
    }

    private function eventDateCompactLabel(string $start, ?string $end = null): string
    {
        if ($start === '') {
            return '-';
        }

        $startLabel = date('d M', strtotime($start));
        $end = trim((string) $end);

        if ($end === '' || $end === $start) {
            return $startLabel;
        }

        return $startLabel . ' - ' . date('d M', strtotime($end));
    }

    private function normalizeDocument(array $item): array
    {
        return [
            'id' => $item['code'],
            'db_id' => $item['id'],
            'event_id' => $this->eventCode((int) $item['event_id']),
            'status' => $item['status'],
            'content' => $item['content'] ?? '',
            'document_link' => $item['document_link'] ?? '',
            'template_name' => $item['template_name'] ?? null,
            'template_path' => $item['template_path'] ?? null,
            'generated_path' => $item['generated_path'] ?? null,
            'generated_at' => $item['generated_at'] ?? null,
            'ai_model' => $item['ai_model'] ?? null,
            'ai_notes' => $item['ai_notes'] ?? null,
            'updated_at' => $item['updated_at'] ?? '',
        ];
    }

    private function selectedEventFilters(): array
    {
        $category = trim((string) $this->request->getGet('category'));
        $status = trim((string) $this->request->getGet('status'));
        if (strtolower($category) === 'semua kategori') {
            $category = '';
        }
        if (strtolower($status) === 'semua status') {
            $status = '';
        }

        return [
            'q' => trim((string) $this->request->getGet('q')),
            'category' => $category,
            'status' => $status,
        ];
    }

    private function eventState(array $events, array $filters = []): array
    {
        $events = $this->filterEventList($events, $filters);

        usort($events, static function (array $left, array $right): int {
            return strcmp((string) ($right['date'] ?? ''), (string) ($left['date'] ?? ''))
                ?: strcmp((string) ($right['id'] ?? ''), (string) ($left['id'] ?? ''));
        });

        $perPage = 10;
        $total = count($events);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $currentPage = max(1, (int) $this->request->getGet('page'));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;

        return [
            'events' => array_slice($events, $offset, $perPage),
            'pagination' => [
                'current' => $currentPage,
                'perPage' => $perPage,
                'total' => $total,
                'totalPages' => $totalPages,
                'from' => $total === 0 ? 0 : $offset + 1,
                'to' => min($offset + $perPage, $total),
            ],
        ];
    }

    private function filterEventList(array $events, array $filters): array
    {
        $query = strtolower(trim((string) ($filters['q'] ?? '')));
        $category = trim((string) ($filters['category'] ?? ''));
        $status = strtolower(trim((string) ($filters['status'] ?? '')));

        return array_values(array_filter($events, static function (array $event) use ($query, $category, $status): bool {
            if ($category !== '' && (string) ($event['category'] ?? '') !== $category) {
                return false;
            }

            if ($status !== '' && (string) ($event['status'] ?? '') !== $status) {
                return false;
            }

            if ($query === '') {
                return true;
            }

            $haystack = strtolower(implode(' ', [
                (string) ($event['id'] ?? ''),
                (string) ($event['title'] ?? ''),
                (string) ($event['category'] ?? ''),
                (string) ($event['campus'] ?? ''),
                (string) ($event['location'] ?? ''),
                (string) ($event['created_by'] ?? ''),
                (string) ($event['status'] ?? ''),
            ]));

            return str_contains($haystack, $query);
        }));
    }

    private function approvalState(array $events): array
    {
        $statusCounts = [
            'draft' => 0,
            'diajukan' => 0,
            'disetujui' => 0,
            'ditolak' => 0,
            'selesai' => 0,
        ];

        foreach ($events as $event) {
            $status = (string) ($event['status'] ?? '');
            if (isset($statusCounts[$status])) {
                $statusCounts[$status]++;
            }
        }

        usort($events, static function (array $left, array $right): int {
            $leftIsPending = ((string) ($left['status'] ?? '') === 'diajukan') ? 1 : 0;
            $rightIsPending = ((string) ($right['status'] ?? '') === 'diajukan') ? 1 : 0;

            return ($rightIsPending <=> $leftIsPending)
                ?: strcmp((string) ($right['date'] ?? ''), (string) ($left['date'] ?? ''))
                ?: strcmp((string) ($right['id'] ?? ''), (string) ($left['id'] ?? ''));
        });

        $perPage = 10;
        $total = count($events);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $currentPage = max(1, (int) $this->request->getGet('page'));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;

        return [
            'events' => array_slice($events, $offset, $perPage),
            'pagination' => [
                'current' => $currentPage,
                'perPage' => $perPage,
                'total' => $total,
                'totalPages' => $totalPages,
                'from' => $total === 0 ? 0 : $offset + 1,
                'to' => min($offset + $perPage, $total),
            ],
            'statusCounts' => $statusCounts,
        ];
    }

    private function normalizeReport(array $item): array
    {
        return [
            'id' => $item['code'],
            'db_id' => $item['id'],
            'event_id' => $this->eventCode((int) $item['event_id']),
            'realization_status' => $item['realization_status'],
            'score' => (int) $item['score'],
            'notes' => $item['notes'] ?? '',
            'document_link' => $item['document_link'] ?? '',
            'promotion_link' => $item['promotion_link'] ?? '',
            'publication_link' => $item['publication_link'] ?? '',
            'updated_at' => $item['updated_at'] ?? '',
        ];
    }

    private function optionalCampusId(): ?int
    {
        $campusId = (int) $this->request->getPost('campus_id');

        if ($campusId <= 0) {
            return null;
        }

        return (new CampusModel())->find($campusId) ? $campusId : null;
    }

    private function oneCampusInputCampusId(mixed $fallback = null): ?int
    {
        $campusScope = $this->currentOneCampusScope();
        if ($campusScope !== null) {
            return $campusScope > 0 ? $campusScope : null;
        }

        $campusId = (int) ($this->request->getPost('campus_id') ?: $fallback);
        if ($campusId <= 0) {
            return null;
        }

        return (new CampusModel())->find($campusId) ? $campusId : null;
    }

    private function canManageOneCampusReport(array $report): bool
    {
        $campusScope = $this->currentOneCampusScope();
        if ($campusScope === null) {
            return true;
        }

        return $campusScope > 0 && (int) ($report['campus_id'] ?? 0) === $campusScope;
    }

    private function currentOneCampusScope(): ?int
    {
        $role = (string) session('user.role');
        if (in_array($role, ['Admin Sistem', 'DMER'], true)) {
            return null;
        }

        if ($this->isGlobalMarkomCampus()) {
            return null;
        }

        $campusId = (int) session('user.campus_id');
        if ($campusId > 0) {
            return $campusId;
        }

        return $this->roleRequiresCampus($role) ? 0 : null;
    }

    private function visibleOneCampusCampuses(array $campuses): array
    {
        $campusScope = $this->currentOneCampusScope();
        if ($campusScope === null) {
            return $campuses;
        }

        return array_values(array_filter($campuses, static fn (array $campus): bool => (int) ($campus['id'] ?? 0) === $campusScope));
    }

    private function oneCampusOjtPeriodPayload(): array
    {
        $startInput = (string) $this->request->getPost('ojt_start_month');
        $endInput = (string) $this->request->getPost('ojt_end_month');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $startInput) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $endInput) !== 1) {
            throw new \InvalidArgumentException('Format tanggal OJT tidak valid.');
        }

        if ($endInput < $startInput) {
            throw new \InvalidArgumentException('Tanggal akhir OJT tidak boleh lebih awal dari tanggal awal.');
        }

        $startDate = new \DateTimeImmutable(substr($startInput, 0, 7) . '-01');
        $endDate = new \DateTimeImmutable(substr($endInput, 0, 7) . '-01');

        return [
            'start' => $startDate->format('Y-m-d'),
            'end' => $endDate->format('Y-m-d'),
            'label' => $this->formatOjtPeriod($startDate, $endDate),
        ];
    }

    private function optionalCrmCampusId(mixed $fallback = null): ?int
    {
        $campusId = (int) ($this->request->getPost('crm_campus_id') ?: $this->request->getPost('campus_id') ?: $fallback);

        if ($campusId <= 0) {
            return null;
        }

        return (new CampusModel())->find($campusId) ? $campusId : null;
    }

    private function userCampusIdForRole(string $roleName, mixed $fallback = null): ?int
    {
        if (! $this->roleRequiresCampus($roleName)) {
            return null;
        }

        $campusId = (int) ($this->request->getPost('campus_id') ?: $fallback);
        if ($campusId <= 0) {
            return null;
        }

        return (new CampusModel())->find($campusId) ? $campusId : null;
    }

    private function roleRequiresCampus(string $roleName): bool
    {
        return strtolower($this->normalizedRoleName($roleName)) === 'kepala kampus' || $this->isMarkomRole($roleName);
    }

    private function currentEventCampusScope(): ?int
    {
        $role = (string) session('user.role');
        if (! $this->roleRequiresCampus($role)) {
            return null;
        }

        if ($this->isMarkomRole($role) && $this->isGlobalMarkomCampus()) {
            return null;
        }

        $campusId = (int) session('user.campus_id');

        return $campusId > 0 ? $campusId : 0;
    }

    private function applyEventCampusScope($builder): void
    {
        $campusScope = $this->currentEventCampusScope();
        if ($campusScope !== null) {
            $builder->where('events.campus_id', $campusScope);
        }
    }

    private function canViewEvent(array $event): bool
    {
        $campusScope = $this->currentEventCampusScope();
        if ($campusScope === null) {
            return true;
        }

        return $campusScope > 0 && (int) ($event['campus_id'] ?? 0) === $campusScope;
    }

    private function canUseEventCampus(int $campusId): bool
    {
        $campusScope = $this->currentEventCampusScope();

        return $campusScope === null || ($campusScope > 0 && $campusId === $campusScope);
    }

    private function visibleCampuses(array $campuses): array
    {
        $campusScope = $this->currentEventCampusScope();
        if ($campusScope === null) {
            return $campuses;
        }

        return array_values(array_filter($campuses, static fn (array $campus): bool => (int) ($campus['id'] ?? 0) === $campusScope));
    }

    private function isGlobalMarkomCampus(): bool
    {
        if (! $this->isMarkomRole((string) session('user.role'))) {
            return false;
        }

        $campusId = (int) session('user.campus_id');
        if ($campusId <= 0) {
            return false;
        }

        $campus = (new CampusModel())->find($campusId);
        $name = strtolower((string) ($campus['name'] ?? ''));

        return str_contains($name, 'wilayah 1') && str_contains($name, 'jabodetabek');
    }

    private function isMarkomRole(string $roleName): bool
    {
        return in_array(strtolower($this->normalizedRoleName($roleName)), ['markom', 'marketing akademik'], true);
    }

    private function selectedOneCampusId(array $campuses): ?int
    {
        $campusId = (int) $this->request->getGet('campus_id');
        if ($campusId <= 0) {
            return null;
        }

        foreach ($campuses as $campus) {
            if ((int) ($campus['id'] ?? 0) === $campusId) {
                return $campusId;
            }
        }

        return null;
    }

    private function campusNameById(array $campuses, ?int $campusId): string
    {
        if ($campusId === null) {
            return '';
        }

        foreach ($campuses as $campus) {
            if ((int) ($campus['id'] ?? 0) === $campusId) {
                return 'ID ' . $campusId . ' - ' . (string) ($campus['name'] ?? '');
            }
        }

        return '';
    }

    private function filterOneCampusReportsByCampus(array $reports, ?int $campusId): array
    {
        if ($campusId === null) {
            return $reports;
        }

        return array_values(array_filter($reports, static fn (array $report): bool => (int) ($report['campus_id'] ?? 0) === $campusId));
    }

    private function documentByEvent($model, int $eventId): ?array
    {
        $item = $model->where('event_id', $eventId)->first();

        if (! $item) {
            return null;
        }

        if ($model instanceof ReportModel) {
            return $this->normalizeReport($item);
        }

        return $this->normalizeDocument($item);
    }

    private function ensureEventChecklist(int $eventId, int $creatorId): void
    {
        $templateModel = new EventChecklistTemplateModel();
        $itemModel = new EventChecklistItemModel();
        $templates = $templateModel
            ->where('is_active', 1)
            ->orderBy('sort_order', 'ASC')
            ->findAll();
        $now = date('Y-m-d H:i:s');

        foreach ($templates as $template) {
            $exists = $itemModel
                ->where('event_id', $eventId)
                ->where('template_id', $template['id'])
                ->first();

            if ($exists) {
                continue;
            }

            $itemModel->insert([
                'event_id' => $eventId,
                'template_id' => $template['id'],
                'name' => $template['name'],
                'phase' => $template['phase'],
                'pic_user_id' => $creatorId > 0 ? $creatorId : null,
                'is_assigned' => 0,
                'assigned_at' => null,
                'deadline' => null,
                'status' => 'pending',
                'notes' => null,
                'completed_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function groupChecklistItems(array $items): array
    {
        $groups = [
            'Pra Event' => [],
            'Event' => [],
            'Pasca Event' => [],
        ];

        foreach ($items as $item) {
            $phase = $item['phase'] ?: 'Pra Event';
            if (! array_key_exists($phase, $groups)) {
                $groups[$phase] = [];
            }
            $groups[$phase][] = $item;
        }

        return array_filter($groups, static fn (array $group): bool => $group !== []);
    }

    private function checklistDocumentUploads(array $items): array
    {
        $uploads = [
            'proposal' => null,
            'report' => null,
            'foto' => null,
            'video' => null,
        ];

        foreach ($items as $item) {
            $key = match (strtolower(trim((string) ($item['name'] ?? '')))) {
                'proposal' => 'proposal',
                'laporan' => 'report',
                'link dokumentasi foto' => 'foto',
                'link dokumentasi video' => 'video',
                'link upload dokumentasi after event' => 'video',
                default => null,
            };

            if ($key === null) {
                continue;
            }

            if ($uploads[$key] !== null && empty($item['drive_link'])) {
                continue;
            }

            $uploads[$key] = [
                'name' => $item['name'] ?? '',
                'status' => $item['status'] ?? 'pending',
                'drive_link' => $item['drive_link'] ?? '',
                'submitted_at' => $item['submitted_at'] ?? '',
                'pic_name' => $item['pic_name'] ?? '',
            ];
        }

        return $uploads;
    }

    private function reportChecklistLinks(array $reports, array $events): array
    {
        $eventIdsByCode = [];
        foreach ($events as $event) {
            $eventIdsByCode[$event['id']] = (int) ($event['db_id'] ?? 0);
        }

        $eventIds = [];
        foreach ($reports as $report) {
            $eventId = $eventIdsByCode[$report['event_id']] ?? 0;
            if ($eventId > 0) {
                $eventIds[] = $eventId;
            }
        }

        $eventIds = array_values(array_unique($eventIds));
        if ($eventIds === []) {
            return [];
        }

        $names = $this->completionReportChecklistNames();

        $items = (new EventChecklistItemModel())
            ->whereIn('event_id', $eventIds)
            ->whereIn('name', array_values($names))
            ->findAll();

        $linksByEventId = [];
        foreach ($items as $item) {
            $key = array_search($item['name'], $names, true);
            if ($key === false) {
                continue;
            }

            $linksByEventId[(int) $item['event_id']][$key] = [
                'label' => $item['name'],
                'link' => $item['drive_link'] ?? '',
                'status' => $item['status'] ?? 'pending',
                'submitted_at' => $item['submitted_at'] ?? '',
            ];
        }

        $linksByReport = [];
        foreach ($reports as $report) {
            $eventId = $eventIdsByCode[$report['event_id']] ?? 0;
            $linksByReport[$report['id']] = $linksByEventId[$eventId] ?? [];
        }

        return $linksByReport;
    }

    private function completionReportChecklistNames(): array
    {
        return [
            'laporan' => 'Laporan',
            'proposal' => 'Proposal',
            'foto' => 'Link Dokumentasi Foto',
            'video' => 'Link Dokumentasi Video',
        ];
    }

    private function reportsForCompletedEvents(array $events): array
    {
        $reports = [];
        $reportableEvents = array_values(array_filter(
            $events,
            fn (array $event): bool => $this->isReportableEvent($event) && (int) ($event['db_id'] ?? 0) > 0,
        ));
        $eventIds = array_values(array_unique(array_map(
            static fn (array $event): int => (int) $event['db_id'],
            $reportableEvents,
        )));
        $existingByEvent = [];

        if ($eventIds !== []) {
            foreach ((new ReportModel())->whereIn('event_id', $eventIds)->findAll() as $report) {
                $existingByEvent[(int) $report['event_id']] = $report;
            }
        }

        foreach ($reportableEvents as $event) {
            $eventId = (int) $event['db_id'];
            $report = $existingByEvent[$eventId] ?? $this->ensureCompletedEventReport($eventId);
            $status = trim((string) ($report['realization_status'] ?? ''));
            if (in_array($status, ['', 'Belum tersedia', 'Menunggu pelaksanaan'], true)) {
                (new ReportModel())->update($report['id'], [
                    'realization_status' => 'Menunggu laporan',
                    'notes' => $report['notes'] ?: 'Event telah terlaksana. Laporan dapat dilengkapi dari dokumen dan checklist pasca event.',
                ]);
                $report['realization_status'] = 'Menunggu laporan';
            }
            $reports[] = $this->normalizeReport($report);
        }

        return $reports;
    }

    private function isReportableEvent(array $event): bool
    {
        return ($event['status'] ?? '') === 'selesai';
    }

    private function canSubmitPostEventDocuments(array $event): bool
    {
        $date = (string) (($event['end_date'] ?? '') ?: ($event['date'] ?? ''));
        if (! in_array(($event['status'] ?? ''), ['disetujui', 'selesai'], true)) {
            return false;
        }

        return ($event['status'] ?? '') === 'selesai'
            || (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && $date <= date('Y-m-d'));
    }

    private function reportState(array $reports, array $events, bool $paginate = true): array
    {
        $eventMap = [];
        $campusOptions = [];

        foreach ($events as $event) {
            $eventMap[$event['id']] = $event;
            $campus = (string) ($event['campus'] ?? '');
            if ($campus !== '') {
                $campusOptions[$campus] = $campus;
            }
        }

        ksort($campusOptions);

        $selectedCampus = trim((string) $this->request->getGet('campus'));
        $selectedMonth = trim((string) $this->request->getGet('month'));
        $selectedSort = trim((string) $this->request->getGet('sort')) ?: 'month_desc';
        $selectedCategoryScope = trim((string) $this->request->getGet('category_scope'));

        if (! preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
            $selectedMonth = '';
        }

        $allowedCategoryScopes = ['academic', 'non_academic', 'without_academic_non_academic'];
        if (! in_array($selectedCategoryScope, $allowedCategoryScopes, true)) {
            $selectedCategoryScope = '';
        }

        $allowedSorts = ['campus_asc', 'campus_desc', 'month_asc', 'month_desc'];
        if (! in_array($selectedSort, $allowedSorts, true)) {
            $selectedSort = 'month_desc';
        }

        $filtered = array_values(array_filter($reports, function (array $report) use ($eventMap, $selectedCampus, $selectedMonth, $selectedCategoryScope): bool {
            $event = $eventMap[$report['event_id']] ?? null;
            if (! $event) {
                return false;
            }

            if ($selectedCampus !== '' && ($event['campus'] ?? '') !== $selectedCampus) {
                return false;
            }

            if ($selectedMonth !== '' && substr((string) ($event['date'] ?? ''), 0, 7) !== $selectedMonth) {
                return false;
            }

            if (! $this->reportCategoryScopeMatches((string) ($event['category'] ?? ''), $selectedCategoryScope)) {
                return false;
            }

            return true;
        }));

        usort($filtered, function (array $left, array $right) use ($eventMap, $selectedSort): int {
            $leftEvent = $eventMap[$left['event_id']] ?? [];
            $rightEvent = $eventMap[$right['event_id']] ?? [];

            return match ($selectedSort) {
                'campus_asc' => strcmp((string) ($leftEvent['campus'] ?? ''), (string) ($rightEvent['campus'] ?? '')) ?: strcmp((string) ($leftEvent['date'] ?? ''), (string) ($rightEvent['date'] ?? '')),
                'campus_desc' => strcmp((string) ($rightEvent['campus'] ?? ''), (string) ($leftEvent['campus'] ?? '')) ?: strcmp((string) ($rightEvent['date'] ?? ''), (string) ($leftEvent['date'] ?? '')),
                'month_asc' => strcmp((string) ($leftEvent['date'] ?? ''), (string) ($rightEvent['date'] ?? '')) ?: strcmp((string) ($leftEvent['campus'] ?? ''), (string) ($rightEvent['campus'] ?? '')),
                default => strcmp((string) ($rightEvent['date'] ?? ''), (string) ($leftEvent['date'] ?? '')) ?: strcmp((string) ($leftEvent['campus'] ?? ''), (string) ($rightEvent['campus'] ?? '')),
            };
        });

        $perPage = 15;
        $total = count($filtered);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $currentPage = max(1, (int) $this->request->getGet('page'));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;
        $paginated = $paginate ? array_slice($filtered, $offset, $perPage) : $filtered;
        $query = [
            'campus' => $selectedCampus,
            'month' => $selectedMonth,
            'sort' => $selectedSort,
            'category_scope' => $selectedCategoryScope,
        ];
        $query = array_filter($query, static fn (string $value): bool => $value !== '');

        return [
            'reports' => $paginated,
            'eventMap' => $eventMap,
            'campusOptions' => array_values($campusOptions),
            'selectedCampus' => $selectedCampus,
            'selectedMonth' => $selectedMonth,
            'selectedSort' => $selectedSort,
            'selectedCategoryScope' => $selectedCategoryScope,
            'pagination' => [
                'current' => $currentPage,
                'perPage' => $perPage,
                'total' => $total,
                'totalPages' => $totalPages,
                'from' => $total === 0 ? 0 : $offset + 1,
                'to' => min($offset + $perPage, $total),
                'query' => $query,
            ],
        ];
    }

    private function reportCategoryScopeMatches(string $category, string $scope): bool
    {
        if ($scope === '') {
            return true;
        }

        $isAcademic = $this->isAcademicReportCategory($category);
        $isNonAcademic = $this->isNonAcademicReportCategory($category);

        return match ($scope) {
            'academic' => $isAcademic,
            'non_academic' => $isNonAcademic,
            'without_academic_non_academic' => ! $isAcademic && ! $isNonAcademic,
            default => true,
        };
    }

    private function isAcademicReportCategory(string $category): bool
    {
        return $this->normalizedReportCategoryKey($category) === 'akademik';
    }

    private function isNonAcademicReportCategory(string $category): bool
    {
        return in_array($this->normalizedReportCategoryKey($category), ['nonakademik', 'nonacademic'], true);
    }

    private function normalizedReportCategoryKey(string $category): string
    {
        return strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $category));
    }

    private function reportCategoryScopeFilename(string $scope): string
    {
        return match ($scope) {
            'academic' => 'kategori-akademik',
            'non_academic' => 'kategori-non-akademik',
            'without_academic_non_academic' => 'tanpa-kategori-akademik-non-akademik',
            default => '',
        };
    }

    private function reportExportRows(array $reports, array $eventMap, array $checklistLinks): array
    {
        $rowsByDate = [];

        foreach ($reports as $report) {
            $event = $eventMap[$report['event_id']] ?? [];
            $links = $checklistLinks[$report['id']] ?? [];
            $dateKey = (string) ($event['date'] ?? $event['date_label'] ?? $report['event_id'] ?? '');
            if ($dateKey === '') {
                $dateKey = 'report-' . (string) ($report['id'] ?? count($rowsByDate));
            }

            $row = [
                'report_id' => (string) ($report['id'] ?? ''),
                'event_code' => (string) ($report['event_id'] ?? ''),
                'event_title' => (string) ($event['title'] ?? $report['event_id'] ?? ''),
                'category' => (string) ($event['category'] ?? ''),
                'campus' => (string) ($event['campus'] ?? ''),
                'event_date' => (string) ($event['date_label'] ?? $event['date'] ?? ''),
                'realization_status' => (string) ($report['realization_status'] ?? ''),
                'score' => (string) ($report['score'] ?? ''),
                'participants_count' => (string) ($event['participants_count'] ?? ''),
                'location' => (string) ($event['location'] ?? ''),
                'notes' => (string) ($report['notes'] ?? ''),
                'report_link' => (string) ($links['laporan']['link'] ?? $report['document_link'] ?? ''),
                'proposal_link' => (string) ($links['proposal']['link'] ?? ''),
                'photo_link' => (string) ($links['foto']['link'] ?? ''),
                'video_link' => (string) ($links['video']['link'] ?? ''),
                'promotion_link' => (string) ($report['promotion_link'] ?? ''),
                'publication_link' => (string) ($report['publication_link'] ?? ''),
            ];

            if (! isset($rowsByDate[$dateKey])) {
                $rowsByDate[$dateKey] = $row;
                continue;
            }

            $rowsByDate[$dateKey] = $this->mergeReportExportRows($rowsByDate[$dateKey], $row);
        }

        return array_values($rowsByDate);
    }

    private function mergeReportExportRows(array $existing, array $incoming): array
    {
        foreach ($incoming as $key => $value) {
            if ($key === 'event_date') {
                continue;
            }

            $existing[$key] = $this->joinUniqueExportValues((string) ($existing[$key] ?? ''), (string) $value);
        }

        return $existing;
    }

    private function joinUniqueExportValues(string $left, string $right): string
    {
        $values = [];
        foreach ([$left, $right] as $chunk) {
            foreach (explode('; ', $chunk) as $value) {
                $value = trim($value);
                if ($value !== '' && ! in_array($value, $values, true)) {
                    $values[] = $value;
                }
            }
        }

        return implode('; ', $values);
    }

    private function crmResultsExportRows(string $selectedCampus = ''): array
    {
        $leadBuilder = (new CrmLeadModel())
            ->select('crm_leads.*, events.code AS event_code, events.title AS event_title, events.category AS event_category, events.event_date, events.event_end_date, events.location AS event_location, campuses.name AS campus_name, crm_users.full_name AS agent_name, crm_upload_batches.batch_code, crm_upload_batches.file_name')
            ->join('events', 'events.id = crm_leads.event_id', 'left')
            ->join('campuses', 'campuses.id = events.campus_id', 'left')
            ->join('crm_users', 'crm_users.id = crm_leads.agent_id', 'left')
            ->join('crm_upload_batches', 'crm_upload_batches.id = crm_leads.batch_id', 'left');

        if ($selectedCampus !== '') {
            $leadBuilder->where('campuses.name', $selectedCampus);
        }

        $leads = $leadBuilder
            ->orderBy('campuses.name', 'ASC')
            ->orderBy('events.event_date', 'DESC')
            ->orderBy('events.code', 'ASC')
            ->orderBy('crm_leads.id', 'ASC')
            ->findAll();
        $rows = [];
        $logsByLeadId = $this->crmLeadExportLogsByLeadId(array_column($leads, 'id'));

        foreach ($leads as $index => $lead) {
            $eventDate = (string) ($lead['event_date'] ?? '');
            $eventEndDate = (string) ($lead['event_end_date'] ?? '');
            $stage = (string) ($lead['stage'] ?? '');
            $label = trim((string) ($lead['label'] ?? ''));
            $leadId = (int) ($lead['id'] ?? 0);

            $rows[] = [
                'no' => (string) ($index + 1),
                'campus' => (string) ($lead['campus_name'] ?? 'Tanpa kampus'),
                'event_code' => (string) ($lead['event_code'] ?? ''),
                'event_title' => (string) ($lead['event_title'] ?? ''),
                'event_category' => (string) ($lead['event_category'] ?? ''),
                'event_date' => $eventDate !== '' ? $this->eventDateLabel($eventDate, $eventEndDate) : '',
                'event_location' => (string) ($lead['event_location'] ?? ''),
                'student_name' => (string) ($lead['student_name'] ?? ''),
                'school_origin' => (string) ($lead['school_origin'] ?? ''),
                'whatsapp' => (string) ($lead['whatsapp'] ?? ''),
                'stage' => $stage,
                'label' => $label,
                'result' => $this->crmLeadResultLabel($stage, $label),
                'result_score' => (string) $this->crmLeadResultScore($stage, $label),
                'agent' => (string) ($lead['agent_name'] ?? 'Belum diassign'),
                'notes' => (string) ($lead['notes'] ?? ''),
                'rejection_reason' => (string) ($lead['rejection_reason'] ?? ''),
                'responded_at' => (string) ($lead['responded_at'] ?? ''),
                'change_log' => implode("\n", $logsByLeadId[$leadId] ?? []),
                'uploaded_batch' => (string) ($lead['batch_code'] ?? ''),
                'source_file' => (string) ($lead['file_name'] ?? ''),
                'created_at' => (string) ($lead['created_at'] ?? ''),
                'updated_at' => (string) ($lead['updated_at'] ?? ''),
            ];
        }

        return $rows;
    }

    private function crmLeadExportLogsByLeadId(array $leadIds): array
    {
        $leadIds = array_values(array_filter(array_map('intval', $leadIds), static fn (int $id): bool => $id > 0));
        $db = db_connect();
        if ($leadIds === [] || ! $db->tableExists('crm_lead_logs')) {
            return [];
        }

        $logs = $db->table('crm_lead_logs')
            ->select('crm_lead_logs.*, crm_users.full_name AS actor_name')
            ->join('crm_users', 'crm_users.id = crm_lead_logs.user_id', 'left')
            ->whereIn('crm_lead_logs.lead_id', $leadIds)
            ->orderBy('crm_lead_logs.created_at', 'ASC')
            ->orderBy('crm_lead_logs.id', 'ASC')
            ->get()
            ->getResultArray();
        $mapped = [];

        foreach ($logs as $log) {
            $leadId = (int) ($log['lead_id'] ?? 0);
            if ($leadId <= 0) {
                continue;
            }

            $line = trim(implode(' - ', array_filter([
                (string) ($log['created_at'] ?? ''),
                (string) ($log['actor_name'] ?? 'User CRM'),
                (string) ($log['summary'] ?? ''),
            ], static fn (string $value): bool => $value !== '')));

            if (! empty($log['new_rejection_reason'])) {
                $line .= ' | Alasan: ' . $log['new_rejection_reason'];
            }

            $mapped[$leadId][] = $line;
        }

        return $mapped;
    }

    private function reportsExcelHtml(array $rows, bool $showCampusColumn): string
    {
        $columns = [
            'report_id' => 'Report',
            'event_code' => 'Kode Event',
            'event_title' => 'Nama Event',
            'category' => 'Kategori Event',
            'event_date' => 'Tanggal Pelaksanaan',
            'realization_status' => 'Status Realisasi',
            'score' => 'Skor',
            'participants_count' => 'Peserta',
            'location' => 'Lokasi',
            'notes' => 'Catatan',
            'report_link' => 'Laporan',
            'proposal_link' => 'Proposal',
            'photo_link' => 'Link Dokumentasi Foto',
            'video_link' => 'Link Dokumentasi Video',
            'promotion_link' => 'Link Promosi',
            'publication_link' => 'Link Publikasi',
        ];

        if ($showCampusColumn) {
            $columns = array_slice($columns, 0, 4, true)
                + ['campus' => 'Kampus Pelaksana']
                + array_slice($columns, 4, null, true);
        }

        $html = [
            '<!doctype html>',
            '<html><head><meta charset="UTF-8"></head><body>',
            '<table border="1">',
            '<thead><tr>',
        ];

        foreach ($columns as $label) {
            $html[] = '<th>' . esc($label) . '</th>';
        }

        $html[] = '</tr></thead><tbody>';

        foreach ($rows as $row) {
            $html[] = '<tr>';
            foreach (array_keys($columns) as $key) {
                $value = (string) ($row[$key] ?? '');
                if ($key === 'event_date' && $value !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
                    $value = date('d M Y', strtotime($value));
                }
                $html[] = '<td>' . esc($value !== '' ? $value : '-') . '</td>';
            }
            $html[] = '</tr>';
        }

        if ($rows === []) {
            $html[] = '<tr><td colspan="' . count($columns) . '">Belum ada laporan sesuai filter.</td></tr>';
        }

        $html[] = '</tbody></table></body></html>';

        return implode('', $html);
    }

    private function crmResultsExcelHtml(array $rows, string $selectedCampus = ''): string
    {
        $columns = [
            'no' => 'No',
            'campus' => 'Kampus',
            'event_code' => 'Kode Event',
            'event_title' => 'Nama Event',
            'event_category' => 'Kategori Event',
            'event_date' => 'Tanggal Pelaksanaan',
            'event_location' => 'Lokasi Event',
            'student_name' => 'Nama Siswa',
            'school_origin' => 'Asal Sekolah',
            'whatsapp' => 'WhatsApp',
            'stage' => 'Tahap CRM',
            'label' => 'Label CRM',
            'result' => 'Hasil CRM',
            'result_score' => 'Skor Hasil',
            'agent' => 'Agent CRM',
            'notes' => 'Catatan',
            'rejection_reason' => 'Alasan/Keterangan Label',
            'responded_at' => 'Tanggal Follow Up',
            'change_log' => 'Log Perubahan',
            'uploaded_batch' => 'Batch Upload',
            'source_file' => 'File Sumber',
            'created_at' => 'Tanggal Input',
            'updated_at' => 'Terakhir Update',
        ];
        $html = [
            '<!doctype html>',
            '<html><head><meta charset="UTF-8"></head><body>',
            '<table border="1">',
            '<thead>',
            '<tr><th colspan="' . count($columns) . '">Data Hasil CRM ' . esc($selectedCampus !== '' ? $selectedCampus : 'Seluruh Kampus') . '</th></tr>',
            '<tr><th colspan="' . count($columns) . '">Diekspor pada ' . esc(date('d M Y H:i')) . '</th></tr>',
            '<tr>',
        ];

        foreach ($columns as $label) {
            $html[] = '<th>' . esc($label) . '</th>';
        }

        $html[] = '</tr></thead><tbody>';

        foreach ($rows as $row) {
            $html[] = '<tr>';
            foreach (array_keys($columns) as $key) {
                $html[] = '<td>' . esc((string) (($row[$key] ?? '') !== '' ? $row[$key] : '-')) . '</td>';
            }
            $html[] = '</tr>';
        }

        if ($rows === []) {
            $html[] = '<tr><td colspan="' . count($columns) . '">Belum ada data CRM dari kampus mana pun.</td></tr>';
        }

        $html[] = '</tbody></table></body></html>';

        return implode('', $html);
    }

    private function crmLeadResultLabel(string $stage, string $label): string
    {
        if ($label !== '') {
            return $label;
        }

        return match ($stage) {
            'Tahap 3' => 'Tahap 3',
            'Tahap 2' => 'Tahap 2 belum berlabel',
            default => 'Fresh',
        };
    }

    private function crmLeadResultScore(string $stage, string $label): int
    {
        if ($label === 'Closing') {
            return 100;
        }

        if ($label === 'Menolak') {
            return 5;
        }

        if ($label === 'Tidak Merespon') {
            return 20;
        }

        if ($label !== '' || $stage === 'Tahap 2') {
            return 55;
        }

        if ($stage === 'Tahap 3') {
            return 80;
        }

        return 0;
    }

    private function eventsExcelHtml(array $events): string
    {
        $columns = [
            'id' => 'Kode Event',
            'title' => 'Nama Event',
            'category' => 'Kategori Event',
            'campus' => 'Kampus Pelaksana',
            'date' => 'Tanggal Pelaksanaan',
            'time' => 'Jam',
            'location' => 'Lokasi',
            'created_by' => 'PIC',
            'participants_count' => 'Peserta',
            'status' => 'Status',
            'progress' => 'Progress',
            'budget' => 'Anggaran',
            'description' => 'Deskripsi',
        ];

        $html = [
            '<!doctype html>',
            '<html><head><meta charset="UTF-8"></head><body>',
            '<table border="1">',
            '<thead><tr>',
        ];

        foreach ($columns as $label) {
            $html[] = '<th>' . esc($label) . '</th>';
        }

        $html[] = '</tr></thead><tbody>';

        foreach ($events as $event) {
            $html[] = '<tr>';
            foreach (array_keys($columns) as $key) {
                $value = (string) ($event[$key] ?? '');
                if ($key === 'date' && ! empty($event['date_label'])) {
                    $value = (string) $event['date_label'];
                } elseif ($key === 'date' && $value !== '') {
                    $value = date('d M Y', strtotime($value));
                }
                if ($key === 'progress' && $value !== '') {
                    $value .= '%';
                }
                $html[] = '<td>' . esc($value !== '' ? $value : '-') . '</td>';
            }
            $html[] = '</tr>';
        }

        if ($events === []) {
            $html[] = '<tr><td colspan="' . count($columns) . '">Belum ada event disetujui atau selesai.</td></tr>';
        }

        $html[] = '</tbody></table></body></html>';

        return implode('', $html);
    }

    private function eventImportColumns(): array
    {
        return [
            'code' => 'Kode event. Kosongkan untuk dibuat otomatis.',
            'title' => 'Nama event.',
            'category' => 'Nama kategori dari master data.',
            'kampus_pelaksana' => 'Nama kampus pelaksana dari master data.',
            'event_date' => 'Tanggal mulai, format YYYY-MM-DD.',
            'event_end_date' => 'Tanggal akhir, boleh kosong.',
            'event_time' => 'Jam mulai, format HH:MM.',
            'location' => 'Lokasi event.',
            'status' => 'draft, diajukan, disetujui, ditolak, atau selesai.',
            'created_by' => 'ID user PIC/pembuat event.',
            'participants_count' => 'Jumlah peserta.',
            'budget' => 'Anggaran.',
            'progress' => 'Progress 0-100.',
            'description' => 'Deskripsi event.',
            'approved_by' => 'ID user approver, boleh kosong.',
            'approved_at' => 'Waktu approval, boleh kosong.',
            'rejected_reason' => 'Alasan ditolak, boleh kosong.',
        ];
    }

    private function prepareEventImportRows(array $rows): array
    {
        $headers = $this->normalizeImportHeaders($rows[0] ?? []);
        $required = ['title', 'category', 'event_date', 'event_time', 'location'];
        $missing = array_diff($required, $headers);
        if (! in_array('campus_id', $headers, true) && ! in_array('campus_name', $headers, true)) {
            $missing[] = 'kampus_pelaksana';
        }
        if ($missing !== []) {
            return [
                'rows' => [],
                'errors' => ['Kolom wajib belum ada: ' . implode(', ', $missing) . '.'],
            ];
        }

        $categories = [];
        foreach ((new EventCategoryModel())->findAll() as $category) {
            $categoryName = (string) $category['name'];
            $categories[strtolower($this->normalizedCategoryName($categoryName))] = $categoryName;

            $categoryImportKey = $this->categoryImportKey($categoryName);
            if ($categoryImportKey !== '') {
                $categories[$categoryImportKey] = $categoryName;
            }
        }

        $campusesById = [];
        $campusesByName = [];
        foreach ((new CampusModel())->findAll() as $campus) {
            $campusId = (int) ($campus['id'] ?? 0);
            $campusName = strtolower($this->normalizedCampusName((string) ($campus['name'] ?? '')));
            $campusImportKey = $this->campusImportKey((string) ($campus['name'] ?? ''));
            if ($campusId > 0) {
                $campusesById[$campusId] = $campusId;
            }
            if ($campusName !== '') {
                $campusesByName[$campusName] = $campusId;
            }
            if ($campusImportKey !== '') {
                $campusesByName[$campusImportKey] = $campusId;
            }
        }
        $userIds = array_map(static fn (array $user): int => (int) $user['id'], (new UserModel())->withDeleted()->findAll());
        $existingCodes = array_map(
            static fn (array $event): string => strtoupper((string) $event['code']),
            (new EventModel())->withDeleted()->select('code')->findAll()
        );
        $reservedEventCodes = array_fill_keys($existingCodes, true);
        $allowedStatuses = ['draft', 'diajukan', 'disetujui', 'ditolak', 'selesai'];
        $prepared = [];
        $errors = [];
        $currentUserId = (int) session('user.id');

        foreach (array_slice($rows, 1) as $index => $values) {
            $line = $index + 2;
            if ($this->isImportRowBlank($values)) {
                continue;
            }

            $row = [];
            foreach ($headers as $columnIndex => $header) {
                $row[$header] = trim((string) ($values[$columnIndex] ?? ''));
            }

            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                continue;
            }

            if (strlen($title) < 3 && $this->isSkippableImportTitle($title)) {
                continue;
            }

            $code = strtoupper(trim((string) ($row['code'] ?? '')));
            if ($code !== '') {
                if (strlen($code) > 30) {
                    $errors[] = 'Baris ' . $line . ': code maksimal 30 karakter.';
                }
                if (isset($reservedEventCodes[$code])) {
                    $errors[] = 'Baris ' . $line . ': code ' . $code . ' sudah dipakai.';
                }
                $reservedEventCodes[$code] = true;
            } else {
                $code = $this->nextAvailableCode('EVT', 'events', $reservedEventCodes);
            }

            if (strlen($title) < 3 || strlen($title) > 180) {
                $errors[] = 'Baris ' . $line . ': title "' . $title . '" wajib 3-180 karakter.';
            }

            $categoryKey = strtolower($this->normalizedCategoryName((string) ($row['category'] ?? '')));
            if ($categoryKey !== '' && ! isset($categories[$categoryKey])) {
                $categoryKey = $this->categoryImportKey((string) ($row['category'] ?? ''));
            }
            if ($categoryKey === '' || ! isset($categories[$categoryKey])) {
                $errors[] = 'Baris ' . $line . ': category harus sesuai master data.';
            }

            $campusId = $this->campusIdFromImportRow($row, $campusesById, $campusesByName);
            if ($campusId <= 0) {
                $campusValue = trim((string) ($row['campus_name'] ?? $row['campus_id'] ?? ''));
                $errors[] = 'Baris ' . $line . ': kampus_pelaksana "' . ($campusValue !== '' ? $campusValue : '-') . '" tidak valid.';
            }

            $eventDate = $this->normalizeImportDate((string) ($row['event_date'] ?? ''));
            if ($eventDate === null) {
                $errors[] = 'Baris ' . $line . ': event_date tidak valid.';
            }

            $eventEndDate = $this->normalizeImportDate((string) ($row['event_end_date'] ?? ''));
            if (($row['event_end_date'] ?? '') !== '' && $eventEndDate === null) {
                $errors[] = 'Baris ' . $line . ': event_end_date tidak valid.';
            }
            if ($eventDate !== null && $eventEndDate !== null && $eventEndDate < $eventDate) {
                $errors[] = 'Baris ' . $line . ': event_end_date tidak boleh lebih awal dari event_date.';
            }

            $eventTime = $this->normalizeImportTime((string) ($row['event_time'] ?? ''));
            if ($eventTime === null) {
                $errors[] = 'Baris ' . $line . ': event_time tidak valid.';
            }

            $location = trim((string) ($row['location'] ?? ''));
            if ($location === '' || strlen($location) > 180) {
                $errors[] = 'Baris ' . $line . ': location wajib diisi maksimal 180 karakter.';
            }

            $status = strtolower(trim((string) ($row['status'] ?? '')));
            $status = $status !== '' ? $status : 'draft';
            if (! in_array($status, $allowedStatuses, true)) {
                $errors[] = 'Baris ' . $line . ': status tidak valid.';
            }

            $createdBy = (int) ($row['created_by'] ?? 0);
            $createdBy = $createdBy > 0 ? $createdBy : $currentUserId;
            if (! in_array($createdBy, $userIds, true)) {
                $errors[] = 'Baris ' . $line . ': created_by tidak valid.';
            }

            $approvedBy = (int) ($row['approved_by'] ?? 0);
            if ($approvedBy > 0 && ! in_array($approvedBy, $userIds, true)) {
                $errors[] = 'Baris ' . $line . ': approved_by tidak valid.';
            }
            if ($approvedBy <= 0 && in_array($status, ['disetujui', 'selesai'], true)) {
                $approvedBy = $currentUserId;
            }

            $approvedAt = $this->normalizeImportDateTime((string) ($row['approved_at'] ?? ''));
            if (($row['approved_at'] ?? '') !== '' && $approvedAt === null) {
                $errors[] = 'Baris ' . $line . ': approved_at tidak valid.';
            }
            if ($approvedAt === null && in_array($status, ['disetujui', 'selesai'], true)) {
                $approvedAt = date('Y-m-d H:i:s');
            }

            $prepared[] = [
                'code' => $code,
                'title' => $title,
                'category' => $categories[$categoryKey] ?? (string) ($row['category'] ?? ''),
                'campus_id' => $campusId,
                'event_date' => $eventDate ?? date('Y-m-d'),
                'event_end_date' => $eventEndDate,
                'event_time' => $eventTime ?? '00:00:00',
                'location' => $location,
                'status' => $status,
                'created_by' => $createdBy,
                'participants_count' => max(0, (int) $this->numericImportValue((string) ($row['participants_count'] ?? '0'))),
                'budget' => max(0, $this->numericImportValue((string) ($row['budget'] ?? '0'))),
                'progress' => $this->progressForImportRow($row, $status),
                'description' => trim((string) ($row['description'] ?? '')),
                'approved_by' => $approvedBy > 0 ? $approvedBy : null,
                'approved_at' => $approvedAt,
                'rejected_reason' => trim((string) ($row['rejected_reason'] ?? '')) ?: null,
            ];
        }

        if ($prepared === [] && $errors === []) {
            $errors[] = 'Tidak ada baris data event yang valid untuk diimport.';
        }

        return ['rows' => $prepared, 'errors' => $errors];
    }

    private function progressForImportRow(array $row, string $status): int
    {
        $value = trim((string) ($row['progress'] ?? ''));
        if ($value !== '') {
            return max(0, min(100, (int) round($this->numericImportValue($value))));
        }

        return match ($status) {
            'diajukan' => 40,
            'disetujui' => 75,
            'selesai' => 100,
            default => 20,
        };
    }

    private function proposalStatusForEventStatus(string $status): string
    {
        return match ($status) {
            'diajukan' => 'review admin',
            'disetujui', 'selesai' => 'siap export',
            'ditolak' => 'ditolak',
            default => 'draft',
        };
    }

    private function campusIdFromImportRow(array $row, array $campusesById, array $campusesByName): int
    {
        $campusId = (int) ($row['campus_id'] ?? 0);
        if ($campusId > 0 && isset($campusesById[$campusId])) {
            return $campusId;
        }

        $campusName = strtolower($this->normalizedCampusName((string) ($row['campus_name'] ?? '')));
        if ($campusName !== '' && isset($campusesByName[$campusName])) {
            return (int) $campusesByName[$campusName];
        }

        $campusImportKey = $this->campusImportKey((string) ($row['campus_name'] ?? ''));
        if ($campusImportKey !== '' && isset($campusesByName[$campusImportKey])) {
            return (int) $campusesByName[$campusImportKey];
        }

        if ($campusImportKey !== '') {
            $matches = [];
            foreach ($campusesByName as $key => $id) {
                if ($key === '') {
                    continue;
                }

                if (str_contains($key, $campusImportKey) || str_contains($campusImportKey, $key)) {
                    $matches[(int) $id] = (int) $id;
                }
            }

            if (count($matches) === 1) {
                return (int) array_values($matches)[0];
            }
        }

        return 0;
    }

    private function campusImportKey(string $name): string
    {
        $name = strtolower($this->normalizedCampusName($name));
        $name = preg_replace('/\b(universitas|bina|sarana|informatika|ubsi|bsi|kampus|psdku)\b/', ' ', $name) ?? $name;
        $name = preg_replace('/[^a-z0-9]+/', ' ', $name) ?? $name;

        return trim((string) preg_replace('/\s+/', ' ', $name));
    }

    private function categoryImportKey(string $name): string
    {
        $name = strtolower($this->normalizedCategoryName($name));
        $name = preg_replace('/\b(campus|online|nice)\b/', ' ', $name) ?? $name;
        $name = preg_replace('/[^a-z0-9]+/', ' ', $name) ?? $name;

        return trim((string) preg_replace('/\s+/', ' ', $name));
    }

    private function readEventCsvRows(string $path): array
    {
        $handle = fopen($path, 'rb');
        if (! $handle) {
            return [];
        }

        $rows = [];
        $delimiter = null;
        while (($line = fgetcsv($handle)) !== false) {
            if ($delimiter === null) {
                $delimiter = $this->detectImportCsvDelimiter($line);
            }
            if ($delimiter !== ',' && count($line) === 1) {
                $line = str_getcsv((string) $line[0], $delimiter);
            }
            $rows[] = $line;
        }
        fclose($handle);

        return $rows;
    }

    private function readEventXlsxRows(string $path): array
    {
        $sharedStrings = $this->xlsxSharedStringsFromXml($this->xlsxEntryContents($path, 'xl/sharedStrings.xml'));
        $sheetXml = $this->xlsxEntryContents($path, 'xl/worksheets/sheet1.xml');
        if (! is_string($sheetXml) || $sheetXml === '') {
            return [];
        }

        $xml = simplexml_load_string($sheetXml);
        if ($xml === false) {
            return [];
        }

        $namespace = $this->xlsxSpreadsheetNamespace($xml);
        $sheetRows = [];
        if ($namespace !== null) {
            $xml->registerXPathNamespace('xlsx', $namespace);
            $sheetRows = $xml->xpath('/xlsx:worksheet/xlsx:sheetData/xlsx:row') ?: [];
        } elseif (isset($xml->sheetData)) {
            $sheetRows = iterator_to_array($xml->sheetData->row, false);
        }
        $rows = [];
        foreach ($sheetRows as $row) {
            $values = [];
            $fallbackIndex = 0;
            if ($namespace !== null) {
                $row->registerXPathNamespace('xlsx', $namespace);
                $cells = $row->xpath('xlsx:c') ?: [];
            } else {
                $cells = iterator_to_array($row->c, false);
            }

            foreach ($cells as $cell) {
                $reference = (string) $cell['r'];
                $columnIndex = $reference !== '' ? $this->xlsxColumnIndex($reference) : $fallbackIndex;
                $values[$columnIndex] = trim($this->xlsxCellValue($cell, $sharedStrings));
                $fallbackIndex++;
            }

            ksort($values);
            $rows[] = $this->denseImportRowValues($values);
        }

        return $rows;
    }

    private function normalizeImportHeaders(array $headers): array
    {
        $aliases = [
            'kode_event' => 'code',
            'nama_event' => 'title',
            'judul' => 'title',
            'kategori_event' => 'category',
            'kampus' => 'campus_name',
            'kampus_pelaksana' => 'campus_name',
            'nama_kampus' => 'campus_name',
            'campus' => 'campus_name',
            'campus_name' => 'campus_name',
            'tanggal_pelaksanaan' => 'event_date',
            'tanggal_mulai' => 'event_date',
            'tanggal_akhir' => 'event_end_date',
            'jam' => 'event_time',
            'waktu' => 'event_time',
            'lokasi' => 'location',
            'pic' => 'created_by',
            'pic_user_id' => 'created_by',
            'peserta' => 'participants_count',
            'jumlah_peserta' => 'participants_count',
            'anggaran' => 'budget',
            'deskripsi' => 'description',
            'approver' => 'approved_by',
            'waktu_approval' => 'approved_at',
            'alasan_ditolak' => 'rejected_reason',
        ];

        return array_map(static function ($header) use ($aliases): string {
            $header = strtolower(trim((string) $header));
            $header = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
            $header = preg_replace('/[^a-z0-9]+/', '_', $header) ?? $header;
            $header = trim($header, '_');

            return $aliases[$header] ?? $header;
        }, $headers);
    }

    private function normalizeImportDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $serial = (int) floor((float) $value);
            if ($serial > 0) {
                return (new \DateTimeImmutable('1899-12-30'))->modify('+' . $serial . ' days')->format('Y-m-d');
            }
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($date instanceof \DateTimeImmutable) {
                return $date->format('Y-m-d');
            }
        }

        $timestamp = strtotime($value);

        return $timestamp !== false ? date('Y-m-d', $timestamp) : null;
    }

    private function normalizeImportTime(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $float = (float) $value;
            $fraction = $float - floor($float);
            if ($fraction > 0) {
                $seconds = (int) round($fraction * 86400);

                return gmdate('H:i:s', $seconds);
            }
        }

        foreach (['H:i:s', 'H:i', 'h:i A', 'h:i a'] as $format) {
            $time = \DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($time instanceof \DateTimeImmutable) {
                return $time->format('H:i:s');
            }
        }

        $timestamp = strtotime($value);

        return $timestamp !== false ? date('H:i:s', $timestamp) : null;
    }

    private function normalizeImportDateTime(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $serial = (float) $value;
            $days = (int) floor($serial);
            $seconds = (int) round(($serial - $days) * 86400);

            return (new \DateTimeImmutable('1899-12-30'))->modify('+' . $days . ' days')->modify('+' . $seconds . ' seconds')->format('Y-m-d H:i:s');
        }

        $timestamp = strtotime($value);

        return $timestamp !== false ? date('Y-m-d H:i:s', $timestamp) : null;
    }

    private function numericImportValue(string $value): float
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }

        $value = preg_replace('/[^\d,.\-]/', '', $value) ?? '';
        if (str_contains($value, ',') && str_contains($value, '.')) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } elseif (str_contains($value, ',')) {
            $value = str_replace(',', '.', $value);
        }

        return is_numeric($value) ? (float) $value : 0;
    }

    private function isImportRowBlank(array $values): bool
    {
        foreach ($values as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function isSkippableImportTitle(string $title): bool
    {
        $normalized = strtolower(trim($title));
        if ($normalized === '') {
            return true;
        }

        if (preg_match('/^[\d\W_]+$/', $normalized) === 1) {
            return true;
        }

        return in_array($normalized, [
            'no',
            'no.',
            'tgl',
            'date',
            'hari',
            'bulan',
            'total',
            'sub',
            'pic',
            'ket',
        ], true);
    }

    private function detectImportCsvDelimiter(array $firstLine): string
    {
        if (count($firstLine) > 1) {
            return ',';
        }

        $raw = (string) ($firstLine[0] ?? '');
        $bestDelimiter = ',';
        $bestCount = 0;
        foreach ([',', ';', "\t"] as $delimiter) {
            $count = substr_count($raw, $delimiter);
            if ($count > $bestCount) {
                $bestCount = $count;
                $bestDelimiter = $delimiter;
            }
        }

        return $bestDelimiter;
    }

    private function getOfficialCampusCodeMap(): array
    {
        return [
            ['no' => 1, 'kode_ubsi' => '01', 'campus' => 'Margonda', 'kode_kampus' => 'D2'],
            ['no' => 2, 'kode_ubsi' => '02', 'campus' => 'Fatmawati', 'kode_kampus' => 'A1'],
            ['no' => 3, 'kode_ubsi' => '03', 'campus' => 'Tangerang', 'kode_kampus' => 'C1'],
            ['no' => 4, 'kode_ubsi' => '04', 'campus' => 'Bekasi', 'kode_kampus' => 'E1'],
            ['no' => 5, 'kode_ubsi' => '05', 'campus' => 'Kaliabang', 'kode_kampus' => 'E2'],
            ['no' => 6, 'kode_ubsi' => '06', 'campus' => 'Kalimalang', 'kode_kampus' => 'F3'],
            ['no' => 7, 'kode_ubsi' => '07', 'campus' => 'Kramat 98 / Salemba 22', 'kode_kampus' => 'B2/B4'],
            ['no' => 8, 'kode_ubsi' => '09', 'campus' => 'Jogjakarta', 'kode_kampus' => 'K1'],
            ['no' => 9, 'kode_ubsi' => '11', 'campus' => 'Jatiwaringin', 'kode_kampus' => 'F1'],
            ['no' => 10, 'kode_ubsi' => '12', 'campus' => 'Ciledug', 'kode_kampus' => 'G1'],
            ['no' => 11, 'kode_ubsi' => '13', 'campus' => 'Bogor B', 'kode_kampus' => 'H1'],
            ['no' => 12, 'kode_ubsi' => '14', 'campus' => 'karawang', 'kode_kampus' => 'E5'],
            ['no' => 13, 'kode_ubsi' => '15', 'campus' => 'Cikampek', 'kode_kampus' => 'E6'],
            ['no' => 14, 'kode_ubsi' => '17', 'campus' => 'Tasikmalaya', 'kode_kampus' => 'J1'],
            ['no' => 15, 'kode_ubsi' => '21', 'campus' => 'Purwokerto', 'kode_kampus' => 'K6'],
            ['no' => 16, 'kode_ubsi' => '24', 'campus' => 'Cikarang', 'kode_kampus' => 'E4'],
            ['no' => 17, 'kode_ubsi' => '25', 'campus' => 'Cengkareng', 'kode_kampus' => 'M1'],
            ['no' => 18, 'kode_ubsi' => '26', 'campus' => 'Slipi', 'kode_kampus' => 'M2'],
            ['no' => 19, 'kode_ubsi' => '27', 'campus' => 'BSD', 'kode_kampus' => 'N1'],
            ['no' => 20, 'kode_ubsi' => '28', 'campus' => 'Sukabumi', 'kode_kampus' => 'O1'],
            ['no' => 21, 'kode_ubsi' => '29', 'campus' => 'Ciputat', 'kode_kampus' => 'C3'],
            ['no' => 22, 'kode_ubsi' => '30', 'campus' => 'Pontianak', 'kode_kampus' => 'P1'],
            ['no' => 23, 'kode_ubsi' => '31', 'campus' => 'DWS B', 'kode_kampus' => 'F4'],
            ['no' => 24, 'kode_ubsi' => '35', 'campus' => 'Tegal', 'kode_kampus' => 'K7'],
            ['no' => 25, 'kode_ubsi' => '37', 'campus' => 'Pemuda', 'kode_kampus' => 'B7'],
            ['no' => 26, 'kode_ubsi' => '38', 'campus' => 'Cibitung', 'kode_kampus' => 'E3'],
            ['no' => 27, 'kode_ubsi' => '39', 'campus' => 'Bogor A', 'kode_kampus' => 'H2'],
        ];
    }

    private function xlsxFromMultiSheets(array $sheets): string
    {
        if (! class_exists(\ZipArchive::class)) {
            $first = reset($sheets);
            return $this->csvFromRows($first['rows'] ?? (is_array($first) ? $first : []));
        }

        $sheetEntries = [];
        $typesOverrides = [];
        $workbookSheets = [];
        $workbookRels = [];

        $sheetIdx = 1;
        foreach ($sheets as $sName => $sData) {
            $sheetName = is_string($sName) ? $sName : ($sData['name'] ?? ('Sheet' . $sheetIdx));
            $rows = (is_array($sData) && isset($sData['rows'])) ? $sData['rows'] : (is_array($sData) ? $sData : []);

            $sheetRows = [];
            foreach ($rows as $rowIndex => $row) {
                $cells = [];
                foreach (array_values((array) $row) as $columnIndex => $value) {
                    $cellReference = $this->xlsxColumnName($columnIndex + 1) . ($rowIndex + 1);
                    $cells[] = '<c r="' . $cellReference . '" t="inlineStr"><is><t>' . $this->xmlValue((string) $value) . '</t></is></c>';
                }
                $sheetRows[] = '<row r="' . ($rowIndex + 1) . '">' . implode('', $cells) . '</row>';
            }

            $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<sheetData>' . implode('', $sheetRows) . '</sheetData>'
                . '</worksheet>';

            $safeSheetName = $this->xmlValue(substr(preg_replace('/[\\\\\\/?*\\[\\]:]/', ' ', (string) $sheetName) ?: ('Sheet' . $sheetIdx), 0, 31));
            $sheetFile = 'sheet' . $sheetIdx . '.xml';

            $sheetEntries['xl/worksheets/' . $sheetFile] = $sheetXml;
            $typesOverrides[] = '<Override PartName="/xl/worksheets/' . $sheetFile . '" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $workbookSheets[] = '<sheet name="' . $safeSheetName . '" sheetId="' . $sheetIdx . '" r:id="rId' . $sheetIdx . '"/>';
            $workbookRels[] = '<Relationship Id="rId' . $sheetIdx . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/' . $sheetFile . '"/>';

            $sheetIdx++;
        }

        $entries = array_merge([
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' . implode('', $typesOverrides) . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . implode('', $workbookSheets) . '</sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . implode('', $workbookRels) . '</Relationships>',
        ], $sheetEntries);

        $tempBase = defined('WRITEPATH') && is_dir(WRITEPATH . 'cache') ? (WRITEPATH . 'cache') : sys_get_temp_dir();
        $path = @tempnam($tempBase, 'event-template-multi-');
        if ($path === false) {
            $path = @tempnam(sys_get_temp_dir(), 'event-template-multi-');
        }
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

    private function xlsxFromRows(array $rows, string $sheetName = 'Event'): string
    {
        if (! class_exists(\ZipArchive::class)) {
            return $this->csvFromRows($rows);
        }

        $sheetRows = [];
        $hyperlinks = [];
        $hyperlinkRels = [];
        foreach ($rows as $rowIndex => $row) {
            $cells = [];
            foreach (array_values($row) as $columnIndex => $value) {
                $cellReference = $this->xlsxColumnName($columnIndex + 1) . ($rowIndex + 1);
                $textValue = (string) $value;
                $cells[] = '<c r="' . $cellReference . '" t="inlineStr"><is><t>' . $this->xmlValue($textValue) . '</t></is></c>';

                $trimmedUrl = trim($textValue);
                if (preg_match('/^https?:\/\//i', $trimmedUrl) === 1) {
                    $encodedUrl = str_replace(' ', '%20', $trimmedUrl);
                    if (filter_var($encodedUrl, FILTER_VALIDATE_URL) !== false) {
                        $relId = 'rId' . (count($hyperlinkRels) + 1);
                        $hyperlinks[] = '<hyperlink ref="' . $cellReference . '" r:id="' . $relId . '"/>';
                        $hyperlinkRels[] = '<Relationship Id="' . $relId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink" Target="' . $this->xmlValue($encodedUrl) . '" TargetMode="External"/>';
                    }
                }
            }
            $sheetRows[] = '<row r="' . ($rowIndex + 1) . '">' . implode('', $cells) . '</row>';
        }

        $hyperlinksXml = $hyperlinks !== [] ? '<hyperlinks>' . implode('', $hyperlinks) . '</hyperlinks>' : '';
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetData>' . implode('', $sheetRows) . '</sheetData>'
            . $hyperlinksXml
            . '</worksheet>';

        $safeSheetName = $this->xmlValue(substr(preg_replace('/[\\\\\\/?*\\[\\]:]/', ' ', $sheetName) ?: 'Event', 0, 31));

        $entries = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $safeSheetName . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/worksheets/sheet1.xml' => $sheetXml,
        ];
        if ($hyperlinkRels !== []) {
            $entries['xl/worksheets/_rels/sheet1.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . implode('', $hyperlinkRels) . '</Relationships>';
        }

        $tempDir = defined('WRITEPATH') && is_dir(WRITEPATH . 'cache') ? (WRITEPATH . 'cache') : sys_get_temp_dir();
        $path = @tempnam($tempDir, 'event-template-');
        if ($path === false) {
            $path = @tempnam(sys_get_temp_dir(), 'event-template-');
        }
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

    private function xlsxEntryContents(string $path, string $entryName): ?string
    {
        if (class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            if ($zip->open($path) !== true) {
                return null;
            }

            $contents = $zip->getFromName($entryName);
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

        while ($offset < $end && substr($data, $offset, 4) === "PK\x01\x02") {
            $flags = $this->zipUint16($data, $offset + 8);
            $method = $this->zipUint16($data, $offset + 10);
            $compressedSize = $this->zipUint32($data, $offset + 20);
            $nameLength = $this->zipUint16($data, $offset + 28);
            $extraLength = $this->zipUint16($data, $offset + 30);
            $commentLength = $this->zipUint16($data, $offset + 32);
            $localHeaderOffset = $this->zipUint32($data, $offset + 42);
            $name = substr($data, $offset + 46, $nameLength);

            if ($name === $entryName) {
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

    private function xlsxSpreadsheetNamespace(\SimpleXMLElement $xml): ?string
    {
        $spreadsheetNamespace = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        foreach ($xml->getNamespaces(true) as $namespace) {
            if ($namespace === $spreadsheetNamespace) {
                return $spreadsheetNamespace;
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

    private function xlsxSharedStringsFromXml(?string $xml): array
    {
        if (! is_string($xml) || $xml === '') {
            return [];
        }

        $shared = simplexml_load_string($xml);
        if ($shared === false) {
            return [];
        }

        $namespace = $this->xlsxSpreadsheetNamespace($shared);
        $sharedItems = $this->xlsxChildren($shared, $namespace);
        $strings = [];
        foreach ($sharedItems->si as $item) {
            $itemChildren = $this->xlsxChildren($item, $namespace);
            if (isset($itemChildren->t)) {
                $strings[] = trim((string) $itemChildren->t);
                continue;
            }

            $text = '';
            if (isset($itemChildren->r)) {
                foreach ($itemChildren->r as $run) {
                    $runChildren = $this->xlsxChildren($run, $namespace);
                    $text .= (string) $runChildren->t;
                }
            }
            $strings[] = trim($text);
        }

        return $strings;
    }

    private function xlsxCellValue(\SimpleXMLElement $cell, array $sharedStrings): string
    {
        $type = (string) $cell['t'];
        $namespace = $this->xlsxSpreadsheetNamespace($cell);
        $cellChildren = $this->xlsxChildren($cell, $namespace);
        if ($type === 's') {
            return $sharedStrings[(int) ((string) $cellChildren->v)] ?? '';
        }

        if ($type === 'inlineStr') {
            if (! isset($cellChildren->is)) {
                return '';
            }

            $inlineString = $this->xlsxChildren($cellChildren->is, $namespace);
            if (isset($inlineString->t)) {
                return (string) $inlineString->t;
            }

            $text = '';
            if (isset($inlineString->r)) {
                foreach ($inlineString->r as $run) {
                    $runChildren = $this->xlsxChildren($run, $namespace);
                    $text .= (string) $runChildren->t;
                }
            }

            return $text;
        }

        return (string) $cellChildren->v;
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

    private function denseImportRowValues(array $values): array
    {
        $max = $values === [] ? -1 : max(array_keys($values));
        $dense = [];
        for ($index = 0; $index <= $max; $index++) {
            $dense[] = $values[$index] ?? '';
        }

        return $dense;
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

    private function xmlValue(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function safeFileSegment(string $value): string
    {
        $value = strtolower(trim($value));
        $value = (string) preg_replace('/[^a-z0-9]+/i', '-', $value);
        $value = trim($value, '-');

        return $value !== '' ? $value : 'data';
    }

    private function crmFollowUpRows(array $events): array
    {
        $eventMap = [];
        foreach ($events as $event) {
            $eventId = (int) ($event['db_id'] ?? 0);
            if ($eventId <= 0) {
                continue;
            }

            $eventMap[$eventId] = [
                'event_id' => $eventId,
                'event_code' => $event['id'],
                'title' => $event['title'],
                'campus' => $event['campus'] ?? '-',
                'date' => $event['date'] ?? '',
                'date_label' => $event['date_label'] ?? '',
                'total' => 0,
                'fresh' => 0,
                'stage2_responded' => 0,
                'stage2_no_response' => 0,
                'rejected' => 0,
                'closing' => 0,
                'score' => 0,
                'tone' => 'red',
            ];
        }

        if ($eventMap === []) {
            return [];
        }

        $leads = (new CrmLeadModel())
            ->whereIn('event_id', array_keys($eventMap))
            ->findAll();

        foreach ($leads as $lead) {
            $eventId = (int) ($lead['event_id'] ?? 0);
            if (! isset($eventMap[$eventId])) {
                continue;
            }

            $stage = (string) ($lead['stage'] ?? '');
            $label = trim((string) ($lead['label'] ?? ''));
            $eventMap[$eventId]['total']++;
            $isClosing = $label === 'Closing'
                || ($stage === 'Tahap 3' && ! in_array($label, ['Menolak', 'Tidak Merespon'], true));

            if ($isClosing) {
                $eventMap[$eventId]['closing']++;
                continue;
            }

            if ($label === 'Menolak') {
                $eventMap[$eventId]['rejected']++;
                continue;
            }

            if ($label === 'Tidak Merespon') {
                $eventMap[$eventId]['stage2_no_response']++;
                continue;
            }

            if ($stage === 'Tahap 2' && $label !== '') {
                $eventMap[$eventId]['stage2_responded']++;
                continue;
            }

            if ($stage === 'Tahap 2') {
                $eventMap[$eventId]['stage2_no_response']++;
                continue;
            }

            $eventMap[$eventId]['fresh']++;
        }

        foreach ($eventMap as $row) {
            if ($row['total'] <= 0) {
                continue;
            }

            $weighted = ($row['closing'] * 100)
                + ($row['stage2_responded'] * 55)
                + ($row['stage2_no_response'] * 20)
                + ($row['rejected'] * 5);
            $row['score'] = (int) round($weighted / max(1, $row['total']));
            $row['tone'] = $row['score'] >= 70 ? 'green' : ($row['score'] >= 40 ? 'amber' : 'red');
            $eventMap[(int) $row['event_id']] = $row;
        }

        return $eventMap;
    }

    private function crmFollowUpRowsByEventCode(array $rows): array
    {
        $mapped = [];

        foreach ($rows as $row) {
            $eventCode = (string) ($row['event_code'] ?? '');
            if ($eventCode !== '') {
                $mapped[$eventCode] = $row;
            }
        }

        return $mapped;
    }

    private function crmFollowUpPerformance(array $crmRows, array $reportState): array
    {
        $selectedCampus = (string) ($reportState['selectedCampus'] ?? '');
        $selectedMonth = (string) ($reportState['selectedMonth'] ?? '');
        $rows = [];

        foreach ($crmRows as $row) {
            if (($row['total'] ?? 0) <= 0) {
                continue;
            }

            if ($selectedCampus !== '' && ($row['campus'] ?? '') !== $selectedCampus) {
                continue;
            }

            if ($selectedMonth !== '' && substr((string) ($row['date'] ?? ''), 0, 7) !== $selectedMonth) {
                continue;
            }

            $rows[] = $row;
        }

        usort($rows, static function (array $a, array $b): int {
            return $b['score'] <=> $a['score'] ?: strcmp($a['title'], $b['title']);
        });

        return $rows;
    }

    private function crmFollowUpPerformanceState(array $crmRows, array $reportState): array
    {
        $rows = $this->crmFollowUpPerformance($crmRows, $reportState);
        $perPage = 5;
        $total = count($rows);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $currentPage = max(1, (int) $this->request->getGet('crm_page'));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;
        $query = [
            'campus' => (string) ($reportState['selectedCampus'] ?? ''),
            'month' => (string) ($reportState['selectedMonth'] ?? ''),
            'sort' => (string) ($reportState['selectedSort'] ?? ''),
            'page' => (string) ($reportState['pagination']['current'] ?? ''),
        ];
        $query = array_filter($query, static fn (string $value): bool => $value !== '');

        return [
            'rows' => array_slice($rows, $offset, $perPage),
            'pagination' => [
                'current' => $currentPage,
                'perPage' => $perPage,
                'total' => $total,
                'totalPages' => $totalPages,
                'from' => $total === 0 ? 0 : $offset + 1,
                'to' => min($offset + $perPage, $total),
                'rankStart' => $offset + 1,
                'query' => $query,
            ],
        ];
    }

    private function crmReportLogRows(string $selectedCampus = '', int $limit = 12): array
    {
        $db = db_connect();
        if (! $db->tableExists('crm_lead_logs')) {
            return [];
        }

        $builder = $db->table('crm_lead_logs')
            ->select('crm_lead_logs.*, crm_leads.student_name, crm_leads.school_origin, crm_users.full_name AS actor_name, events.code AS event_code, events.title AS event_title, campuses.name AS campus_name')
            ->join('crm_leads', 'crm_leads.id = crm_lead_logs.lead_id', 'left')
            ->join('crm_users', 'crm_users.id = crm_lead_logs.user_id', 'left')
            ->join('events', 'events.id = crm_leads.event_id', 'left')
            ->join('campuses', 'campuses.id = events.campus_id', 'left')
            ->orderBy('crm_lead_logs.created_at', 'DESC')
            ->orderBy('crm_lead_logs.id', 'DESC')
            ->limit($limit);

        if ($selectedCampus !== '') {
            $builder->where('campuses.name', $selectedCampus);
        }

        return $builder->get()->getResultArray();
    }

    private function checklistSummary(array $items): array
    {
        $total = count($items);
        $done = count(array_filter($items, static fn (array $item): bool => ($item['status'] ?? '') === 'done'));

        return [
            'total' => $total,
            'done' => $done,
            'pending' => max(0, $total - $done),
            'percent' => $total > 0 ? (int) round(($done / $total) * 100) : 0,
        ];
    }

    private function canManageEventChecklist(array $event): bool
    {
        if (! $this->canViewEvent($event)) {
            return false;
        }

        if (session('user.role') === 'Admin Sistem') {
            return true;
        }

        return (int) ($event['created_by'] ?? 0) === (int) session('user.id');
    }

    private function canDeleteEvent(array $event): bool
    {
        if (! $this->canViewEvent($event)) {
            return false;
        }

        if (session('user.role') === 'Admin Sistem') {
            return true;
        }

        if (strtolower($this->normalizedRoleName((string) session('user.role'))) !== 'kepala kampus') {
            return false;
        }

        $campusId = (int) session('user.campus_id');

        return $campusId > 0 && (int) ($event['campus_id'] ?? 0) === $campusId;
    }

    private function canReportAnyChecklist(array $items): bool
    {
        $userId = (int) session('user.id');

        foreach ($items as $item) {
            if ((int) ($item['pic_user_id'] ?? 0) === $userId) {
                return true;
            }
        }

        return false;
    }

    private function canReportChecklistItem(array $item, array $event): bool
    {
        return $this->canManageEventChecklist($event)
            || (int) ($item['pic_user_id'] ?? 0) === (int) session('user.id');
    }

    private function isSafeExternalLink(string $link): bool
    {
        if ($link === '') {
            return false;
        }

        if (preg_match('/[\x00-\x1F\x7F\s]/', $link) === 1) {
            return false;
        }

        if (filter_var($link, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = strtolower((string) parse_url($link, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($link, PHP_URL_HOST));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        return parse_url($link, PHP_URL_USER) === null && parse_url($link, PHP_URL_PASS) === null;
    }

    private function updateEventProgressFromChecklist(int $eventId): void
    {
        $items = (new EventChecklistItemModel())->where('event_id', $eventId)->findAll();
        $summary = $this->checklistSummary($items);
        $event = (new EventModel())->find($eventId);

        if (! $event || $summary['total'] === 0) {
            return;
        }

        $progress = max((int) $event['progress'], $summary['percent']);
        if (($event['status'] ?? '') === 'draft') {
            $progress = $summary['percent'];
        }

        $completionReportsReady = $this->hasCompletionReportUploads($items, $eventId);
        $updates = ['progress' => $progress];
        if ($completionReportsReady && ! in_array(($event['status'] ?? ''), ['draft', 'ditolak'], true)) {
            $updates['status'] = 'selesai';
            $updates['progress'] = 100;
            $report = $this->ensureCompletedEventReport($eventId);
            $currentReportStatus = trim((string) ($report['realization_status'] ?? ''));
            if (in_array($currentReportStatus, ['', 'Belum tersedia', 'Menunggu pelaksanaan', 'Menunggu laporan', 'Dokumen tersedia'], true)) {
                (new ReportModel())->update($report['id'], [
                    'realization_status' => 'Menunggu hasil CRM',
                    'notes' => 'Dokumen pasca event lengkap. Laporan menunggu hasil follow up CRM.',
                ]);
            }
        } elseif (! $completionReportsReady && ($event['status'] ?? '') === 'selesai') {
            $updates['status'] = 'disetujui';
        }

        (new EventModel())->update($eventId, $updates);
    }

    private function hasCompletionReportUploads(array $items, int $eventId = 0): bool
    {
        $requiredNames = array_values($this->completionReportChecklistNames());
        $reportedNames = [];

        foreach ($items as $item) {
            $name = trim((string) ($item['name'] ?? ''));
            if (! in_array($name, $requiredNames, true)) {
                continue;
            }

            if (trim((string) ($item['drive_link'] ?? '')) === '') {
                continue;
            }

            $reportedNames[$name] = true;
        }

        if ($eventId > 0) {
            if (! isset($reportedNames['Proposal'])) {
                $prop = (new ProposalModel())->where('event_id', $eventId)->first();
                if ($prop && trim((string) ($prop['document_link'] ?? '')) !== '') {
                    $reportedNames['Proposal'] = true;
                }
            }
            if (! isset($reportedNames['Laporan'])) {
                $rep = (new ReportModel())->where('event_id', $eventId)->first();
                if ($rep && trim((string) ($rep['document_link'] ?? '')) !== '') {
                    $reportedNames['Laporan'] = true;
                }
            }
        }

        foreach ($requiredNames as $name) {
            if (! isset($reportedNames[$name])) {
                return false;
            }
        }

        return true;
    }

    private function syncNewEventToGoogleCalendar(int $eventId, int $userId): array
    {
        $event = (new EventModel())->find($eventId);
        if (! $event) {
            return ['status' => 'failed', 'message' => 'Event tidak ditemukan.'];
        }

        $google = new GoogleCalendarService();
        if (! $google->isConfigured() || ! ($google->tokenStatus($userId)['connected'] ?? false)) {
            $this->upsertCalendarIntegration($eventId, null, null, 'pending_connect');

            return ['status' => 'pending_connect', 'message' => 'Google Calendar belum terhubung.'];
        }

        try {
            $existingIntegration = (new CalendarIntegrationModel())
                ->where('event_id', $eventId)
                ->where('provider', 'google_calendar')
                ->first();
            $googleEvent = $google->syncEvent($event, $userId, $existingIntegration['external_event_id'] ?? null);
            $this->upsertCalendarIntegration(
                $eventId,
                $googleEvent['id'] ?? null,
                $googleEvent['htmlLink'] ?? null,
                'synced'
            );

            return ['status' => 'synced', 'message' => 'Berhasil sync ke Google Calendar.'];
        } catch (\Throwable $error) {
            $this->upsertCalendarIntegration($eventId, null, null, 'failed');

            return ['status' => 'failed', 'message' => $error->getMessage()];
        }
    }

    private function upsertCalendarIntegration(int $eventId, ?string $externalId, ?string $externalLink, string $status): void
    {
        $model = new CalendarIntegrationModel();
        $existing = $model->where('event_id', $eventId)->where('provider', 'google_calendar')->first();
        if ($existing && $externalId === null) {
            $externalId = $existing['external_event_id'] ?? null;
        }
        if ($existing && $externalLink === null) {
            $externalLink = $existing['external_link'] ?? null;
        }

        $data = [
            'event_id' => $eventId,
            'provider' => 'google_calendar',
            'external_event_id' => $externalId,
            'external_link' => $externalLink,
            'sync_status' => $status,
            'last_synced_at' => $status === 'synced' ? date('Y-m-d H:i:s') : null,
        ];

        if ($existing) {
            $model->update($existing['id'], $data);
            $this->deleteDuplicateCalendarIntegrations($eventId, (int) $existing['id']);
            return;
        }

        $insertId = (int) $model->insert($data, true);
        $this->deleteDuplicateCalendarIntegrations($eventId, $insertId);
    }

    private function deleteDuplicateCalendarIntegrations(int $eventId, int $keepId): void
    {
        (new CalendarIntegrationModel())
            ->where('event_id', $eventId)
            ->where('provider', 'google_calendar')
            ->where('id !=', $keepId)
            ->delete();
    }

    private function normalizeDocumentType(string $type): ?string
    {
        $type = strtolower(trim($type));

        return in_array($type, ['proposal', 'report'], true) ? $type : null;
    }

    private function normalizeManagedDocumentType(string $type): ?string
    {
        $type = strtolower(trim($type));

        return in_array($type, ['all', 'proposal', 'report'], true) ? $type : null;
    }

    private function eventDocumentState(array $events, array $proposals, array $reports, string $type): array
    {
        $selectedCampus = trim((string) $this->request->getGet('campus'));
        $campusOptions = [];
        $proposalMap = [];
        $reportMap = [];

        foreach ($events as $event) {
            $campus = (string) ($event['campus'] ?? '');
            if ($campus !== '') {
                $campusOptions[$campus] = true;
            }
        }

        foreach ($proposals as $proposal) {
            $proposalMap[(string) ($proposal['event_id'] ?? '')] = $proposal;
        }

        foreach ($reports as $report) {
            $reportMap[(string) ($report['event_id'] ?? '')] = $report;
        }

        $uploadsByEventId = $this->checklistDocumentUploadsForEvents($events);
        $rows = [];

        foreach ($events as $event) {
            if ($selectedCampus !== '' && (string) ($event['campus'] ?? '') !== $selectedCampus) {
                continue;
            }

            $eventCode = (string) ($event['id'] ?? '');
            $eventDbId = (int) ($event['db_id'] ?? 0);
            $uploads = $uploadsByEventId[$eventDbId] ?? [];
            $proposal = $proposalMap[$eventCode] ?? null;
            $report = $reportMap[$eventCode] ?? null;
            $documents = [
                'proposal' => $this->managedDocumentItem('proposal', $proposal, $uploads['proposal'] ?? null),
                'report' => $this->managedDocumentItem('report', $report, $uploads['report'] ?? null),
            ];

            $visibleDocuments = $type === 'all' ? $documents : [$type => $documents[$type]];
            $hasAnyUpload = false;
            foreach ($visibleDocuments as $document) {
                if (($document['link'] ?? '') !== '') {
                    $hasAnyUpload = true;
                    break;
                }
            }

            $rows[] = [
                'event' => $event,
                'documents' => $visibleDocuments,
                'has_upload' => $hasAnyUpload,
                'all_documents' => $documents,
            ];
        }

        usort($rows, static function (array $left, array $right): int {
            $leftEvent = $left['event'] ?? [];
            $rightEvent = $right['event'] ?? [];

            return strcmp((string) ($rightEvent['date'] ?? ''), (string) ($leftEvent['date'] ?? ''))
                ?: strcmp((string) ($rightEvent['id'] ?? ''), (string) ($leftEvent['id'] ?? ''));
        });

        $notifications = $this->recentDocumentUploadNotifications($rows);

        // Ringkasan statistik dokumen (berdasarkan filter kampus aktif)
        $approvedKeywords = ['disetujui', 'approved', 'selesai', 'lengkap', 'terverifikasi', 'diterima', 'valid'];
        $stats = [
            'total_events' => count($rows),
            'waiting_review' => 0,
            'complete' => 0,
            'missing' => 0,
            'trend_pct' => 0,
        ];
        $recentCount = 0;
        $previousCount = 0;
        $recentThreshold = strtotime('-30 days');
        $previousThreshold = strtotime('-60 days');

        foreach ($rows as $index => $row) {
            $allDocuments = $row['all_documents'] ?? ($row['documents'] ?? []);
            $uploaded = 0;
            $missingTypes = [];
            foreach ($allDocuments as $docType => $document) {
                $hasLink = trim((string) ($document['link'] ?? '')) !== '';
                if ($hasLink) {
                    $uploaded++;
                    $statusText = mb_strtolower((string) ($document['status'] ?? ''));
                    $isApproved = false;
                    foreach ($approvedKeywords as $keyword) {
                        if (str_contains($statusText, $keyword)) {
                            $isApproved = true;
                            break;
                        }
                    }
                    if (! $isApproved) {
                        $stats['waiting_review']++;
                    }
                } else {
                    $missingTypes[] = (string) $docType;
                }
            }

            $requiredCount = max(1, count($allDocuments));
            if ($uploaded >= $requiredCount) {
                $docState = 'complete';
                $stats['complete']++;
            } elseif ($uploaded === 0) {
                $docState = 'none';
                $stats['missing']++;
            } else {
                $docState = in_array('proposal', $missingTypes, true) ? 'waiting_proposal' : 'waiting_report';
                $stats['missing']++;
            }

            $rows[$index]['doc_uploaded'] = $uploaded;
            $rows[$index]['doc_required'] = $requiredCount;
            $rows[$index]['doc_state'] = $docState;

            $eventTime = ! empty($row['event']['date']) ? strtotime((string) $row['event']['date']) : false;
            if ($eventTime !== false && $eventTime <= time()) {
                if ($eventTime >= $recentThreshold) {
                    $recentCount++;
                } elseif ($eventTime >= $previousThreshold) {
                    $previousCount++;
                }
            }
        }
        $stats['trend_pct'] = $previousCount > 0
            ? (int) round((($recentCount - $previousCount) / $previousCount) * 100)
            : ($recentCount > 0 ? 100 : 0);

        // Filter lanjutan: pencarian, status dokumen, periode
        $search = mb_strtolower(trim((string) $this->request->getGet('q')));
        $statusFilter = trim((string) $this->request->getGet('doc_status'));
        $periodFilter = trim((string) $this->request->getGet('period'));
        $sortFilter = (string) $this->request->getGet('sort') === 'oldest' ? 'oldest' : 'newest';
        $perPageInput = (int) $this->request->getGet('per_page');
        $perPage = in_array($perPageInput, [10, 25, 50], true) ? $perPageInput : 10;

        if (! in_array($statusFilter, ['complete', 'partial', 'none', 'waiting_review'], true)) {
            $statusFilter = '';
        }
        if (preg_match('/^\d{4}-\d{2}$/', $periodFilter) !== 1) {
            $periodFilter = '';
        }

        if ($search !== '' || $statusFilter !== '' || $periodFilter !== '') {
            $rows = array_values(array_filter($rows, static function (array $row) use ($search, $statusFilter, $periodFilter, $approvedKeywords): bool {
                $event = $row['event'] ?? [];
                $allDocuments = $row['all_documents'] ?? ($row['documents'] ?? []);

                if ($search !== '') {
                    $haystack = [
                        (string) ($event['id'] ?? ''),
                        (string) ($event['title'] ?? ''),
                        (string) ($event['campus'] ?? ''),
                        (string) ($event['category'] ?? ''),
                    ];
                    foreach ($allDocuments as $document) {
                        $haystack[] = (string) ($document['code'] ?? '');
                    }
                    if (! str_contains(mb_strtolower(implode(' ', $haystack)), $search)) {
                        return false;
                    }
                }

                if ($periodFilter !== '' && ! str_starts_with((string) ($event['date'] ?? ''), $periodFilter)) {
                    return false;
                }

                $state = (string) ($row['doc_state'] ?? '');
                if ($statusFilter === 'complete' && $state !== 'complete') {
                    return false;
                }
                if ($statusFilter === 'none' && $state !== 'none') {
                    return false;
                }
                if ($statusFilter === 'partial' && ! in_array($state, ['waiting_proposal', 'waiting_report'], true)) {
                    return false;
                }
                if ($statusFilter === 'waiting_review') {
                    $hasPending = false;
                    foreach ($allDocuments as $document) {
                        if (trim((string) ($document['link'] ?? '')) === '') {
                            continue;
                        }
                        $statusText = mb_strtolower((string) ($document['status'] ?? ''));
                        $approved = false;
                        foreach ($approvedKeywords as $keyword) {
                            if (str_contains($statusText, $keyword)) {
                                $approved = true;
                                break;
                            }
                        }
                        if (! $approved) {
                            $hasPending = true;
                            break;
                        }
                    }
                    if (! $hasPending) {
                        return false;
                    }
                }

                return true;
            }));
        }

        if ($sortFilter === 'oldest') {
            $rows = array_reverse($rows);
        }

        $filters = [
            'q' => trim((string) $this->request->getGet('q')),
            'doc_status' => $statusFilter,
            'period' => $periodFilter,
            'sort' => $sortFilter,
            'per_page' => $perPage,
        ];

        $total = count($rows);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $currentPage = max(1, (int) $this->request->getGet('page'));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;
        $query = array_filter([
            'campus' => $selectedCampus,
            'type' => $type !== 'all' ? $type : '',
            'q' => $filters['q'],
            'doc_status' => $filters['doc_status'],
            'period' => $filters['period'],
            'sort' => $filters['sort'] !== 'newest' ? $filters['sort'] : '',
            'per_page' => $perPage !== 10 ? (string) $perPage : '',
        ], static fn (string $value): bool => $value !== '');

        ksort($campusOptions);

        return [
            'rows' => array_slice($rows, $offset, $perPage),
            'notifications' => $notifications,
            'campusOptions' => array_keys($campusOptions),
            'selectedCampus' => $selectedCampus,
            'stats' => $stats,
            'filters' => $filters,
            'pagination' => [
                'current' => $currentPage,
                'perPage' => $perPage,
                'total' => $total,
                'totalPages' => $totalPages,
                'from' => $total === 0 ? 0 : $offset + 1,
                'to' => min($offset + $perPage, $total),
                'query' => $query,
            ],
        ];
    }

    private function recentDocumentUploadNotifications(array $rows): array
    {
        $notifications = [];
        $threshold = strtotime('-7 days');
        $dismissed = $this->dismissedDocumentNotifications();

        foreach ($rows as $row) {
            $event = $row['event'] ?? [];
            foreach (($row['documents'] ?? []) as $document) {
                $type = (string) ($document['type'] ?? '');
                if (! in_array($type, ['proposal', 'report'], true) || trim((string) ($document['link'] ?? '')) === '') {
                    continue;
                }

                $uploadedAt = (string) (($document['submitted_at'] ?? '') ?: ($document['updated_at'] ?? ''));
                $uploadedTime = $uploadedAt !== '' ? strtotime($uploadedAt) : false;
                if ($uploadedTime === false || $uploadedTime < $threshold) {
                    continue;
                }

                $key = $this->documentNotificationKey(
                    (string) ($event['id'] ?? ''),
                    $type,
                    $uploadedAt,
                    (string) ($document['link'] ?? '')
                );
                if (in_array($key, $dismissed, true)) {
                    continue;
                }

                $notifications[] = [
                    'key' => $key,
                    'type' => $type,
                    'label' => $this->eventDocumentLabel($type),
                    'event_id' => $event['id'] ?? '',
                    'event_title' => $event['title'] ?? '-',
                    'campus' => $event['campus'] ?? '-',
                    'uploaded_at' => $uploadedAt,
                    'uploaded_time' => $uploadedTime,
                    'pic_name' => $document['pic_name'] ?? '',
                    'link' => $document['link'] ?? '',
                ];
            }
        }

        usort($notifications, static fn (array $left, array $right): int => ($right['uploaded_time'] ?? 0) <=> ($left['uploaded_time'] ?? 0));

        return array_slice($notifications, 0, 5);
    }

    private function dismissedDocumentNotifications(): array
    {
        $dismissed = session('dismissed_document_notifications') ?? [];

        return is_array($dismissed) ? array_values(array_filter($dismissed, 'is_string')) : [];
    }

    private function dismissDocumentNotification(string $key): void
    {
        $dismissed = $this->dismissedDocumentNotifications();
        $dismissed[] = $key;
        $dismissed = array_slice(array_values(array_unique($dismissed)), -100);

        session()->put('dismissed_document_notifications', $dismissed);
    }

    private function documentNotificationKey(string $eventCode, string $type, string $uploadedAt, string $link): string
    {
        return sha1(implode('|', [$eventCode, $type, $uploadedAt, $link]));
    }

    private function documentLinkForNotification(int $eventId, string $type): string
    {
        $document = $type === 'report'
            ? (new ReportModel())->where('event_id', $eventId)->first()
            : (new ProposalModel())->where('event_id', $eventId)->first();
        $documentLink = trim((string) ($document['document_link'] ?? ''));
        if ($documentLink !== '') {
            return $documentLink;
        }

        $upload = (new EventChecklistItemModel())
            ->where('event_id', $eventId)
            ->where('name', $this->eventDocumentChecklistName($type))
            ->first();

        return trim((string) ($upload['drive_link'] ?? ''));
    }

    private function managedDocumentItem(string $type, ?array $record, ?array $upload): array
    {
        $link = trim((string) (($record['document_link'] ?? '') ?: ($upload['drive_link'] ?? '')));
        $status = $type === 'report'
            ? (string) ($record['realization_status'] ?? ($upload['status'] ?? 'Belum ada laporan'))
            : (string) ($record['status'] ?? ($upload['status'] ?? 'Belum ada proposal'));

        return [
            'type' => $type,
            'label' => $this->eventDocumentLabel($type),
            'code' => $record['id'] ?? '-',
            'db_id' => $record['db_id'] ?? null,
            'status' => $status,
            'link' => $link,
            'notes' => $record['notes'] ?? '',
            'score' => (int) ($record['score'] ?? 0),
            'updated_at' => $record['updated_at'] ?? '',
            'upload_status' => $upload['status'] ?? 'belum upload',
            'submitted_at' => $upload['submitted_at'] ?? '',
            'pic_name' => $upload['pic_name'] ?? '',
        ];
    }

    private function checklistDocumentUploadsForEvents(array $events): array
    {
        $eventIds = array_values(array_filter(array_map(
            static fn (array $event): int => (int) ($event['db_id'] ?? 0),
            $events
        )));

        if ($eventIds === []) {
            return [];
        }

        $items = (new EventChecklistItemModel())
            ->select('event_checklist_items.*, users.name AS pic_name')
            ->join('users', 'users.id = event_checklist_items.pic_user_id', 'left')
            ->whereIn('event_checklist_items.event_id', $eventIds)
            ->whereIn('event_checklist_items.name', array_values($this->completionReportChecklistNames()))
            ->findAll();

        $uploads = [];
        $names = $this->completionReportChecklistNames();
        $typeMap = [
            'laporan' => 'report',
            'proposal' => 'proposal',
        ];

        foreach ($items as $item) {
            $key = array_search($item['name'], $names, true);
            if ($key === false || ! isset($typeMap[$key])) {
                continue;
            }

            $type = $typeMap[$key];
            $eventId = (int) $item['event_id'];
            if (isset($uploads[$eventId][$type]) && empty($item['drive_link'])) {
                continue;
            }

            $uploads[$eventId][$type] = [
                'name' => $item['name'] ?? '',
                'status' => $item['status'] ?? 'pending',
                'drive_link' => $item['drive_link'] ?? '',
                'submitted_at' => $item['submitted_at'] ?? '',
                'pic_name' => $item['pic_name'] ?? '',
            ];
        }

        return $uploads;
    }

    private function reportDocumentData(array $report, string $documentLink): void
    {
        $status = trim((string) ($this->request->getPost('realization_status') ?: ($report['realization_status'] ?? 'Menunggu laporan')));
        $notes = trim((string) ($this->request->getPost('notes') ?? ($report['notes'] ?? '')));

        (new ReportModel())->update($report['id'], [
            'document_link' => $documentLink !== '' ? $documentLink : null,
            'realization_status' => $status !== '' ? $status : ($documentLink !== '' ? 'Dokumen tersedia' : 'Menunggu laporan'),
            'score' => (int) ($this->request->getPost('score') ?? ($report['score'] ?? 0)),
            'notes' => $notes,
        ]);
    }

    private function uploadedDocumentFromRequest(string $field, array $event, string $type): ?string
    {
        $file = $this->request->getFile($field);
        if (! $file || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if (! $file->isValid()) {
            throw new \RuntimeException('File gagal diupload. Silakan pilih ulang file dokumen.');
        }

        $extension = strtolower($file->getClientExtension() ?: $file->guessExtension() ?: '');
        if (! in_array($extension, ['doc', 'docx', 'pdf'], true)) {
            throw new \RuntimeException('Format file harus doc, docx, atau pdf.');
        }

        if ($file->getSize() > 15 * 1024 * 1024) {
            throw new \RuntimeException('Ukuran file maksimal 15 MB.');
        }

        $targetDir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'event_documents' . DIRECTORY_SEPARATOR . $type;
        if (! is_dir($targetDir)) {
            mkdir($targetDir, 0775, true);
        }

        $safeCode = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($event['code'] ?? $event['id'] ?? 'event')) ?: 'event';
        $fileName = $type . '-' . trim($safeCode, '-') . '-' . date('YmdHis') . '.' . $extension;
        $file->move($targetDir, $fileName, true);

        return 'uploads/event_documents/' . $type . '/' . $fileName;
    }

    private function isExternalDocumentLink(string $link): bool
    {
        return preg_match('/^https?:\/\//i', $link) === 1;
    }

    private function uploadedDocumentAbsolutePath(string $relativePath): ?string
    {
        $relativePath = trim(str_replace('\\', '/', $relativePath), '/');
        if (! str_starts_with($relativePath, 'uploads/event_documents/') && ! str_starts_with($relativePath, 'uploads/generated_documents/')) {
            return null;
        }

        return WRITEPATH . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    }

    private function clearChecklistDocumentUpload(int $eventId, string $type): void
    {
        $item = (new EventChecklistItemModel())
            ->where('event_id', $eventId)
            ->where('name', $this->eventDocumentChecklistName($type))
            ->first();

        if (! $item) {
            return;
        }

        (new EventChecklistItemModel())->update($item['id'], [
            'drive_link' => null,
            'status' => 'pending',
            'submitted_by' => null,
            'submitted_at' => null,
            'completed_at' => null,
        ]);
    }

    private function documentRedirectUrl(string $fallbackType): string
    {
        $selectedType = $this->normalizeManagedDocumentType((string) $this->request->getPost('selected_document_type')) ?? $fallbackType;
        $query = array_filter([
            'campus' => trim((string) $this->request->getPost('campus')),
        ], static fn (string $value): bool => $value !== '');

        return site_url('documents/' . $selectedType . ($query !== [] ? '?' . http_build_query($query) : ''));
    }

    private function documentStructureFields(string $type): array
    {
        return [
            'ringkasan' => 'Ringkasan kegiatan',
        ];
    }

    private function submittedDocumentStructure(string $type): array
    {
        $submitted = $this->request->getPost('structure');
        $submitted = is_array($submitted) ? $submitted : [];
        $allowed = $this->documentStructureFields($type);
        $structure = [];

        foreach ($allowed as $key => $label) {
            $value = trim((string) ($submitted[$key] ?? ''));
            if ($value !== '') {
                $structure[$label] = $value;
            }
        }

        return $structure;
    }

    private function normalizeEventDocumentType(string $type): ?string
    {
        $type = strtolower(trim($type));
        if ($type === 'after_event') {
            return 'video';
        }

        return in_array($type, ['proposal', 'report', 'foto', 'video'], true) ? $type : null;
    }

    private function eventDocumentChecklistName(string $type): string
    {
        return match ($type) {
            'proposal' => 'Proposal',
            'report' => 'Laporan',
            'foto' => 'Link Dokumentasi Foto',
            'video' => 'Link Dokumentasi Video',
        };
    }

    private function eventDocumentLabel(string $type): string
    {
        return match ($type) {
            'proposal' => 'Proposal',
            'report' => 'Laporan',
            'foto' => 'Link Dokumentasi Foto',
            'video' => 'Link Dokumentasi Video',
            default => 'Dokumen',
        };
    }

    private function documentModel(string $type)
    {
        return new ProposalModel();
    }

    private function ensureReportRecord(int $eventId): array
    {
        $model = new ReportModel();
        $report = $model->where('event_id', $eventId)->first();

        if ($report) {
            return $report;
        }

        $id = $model->insert([
            'code' => $this->nextCode('RPT', 'reports'),
            'event_id' => $eventId,
            'realization_status' => 'Menunggu laporan',
            'score' => 0,
            'notes' => 'Event telah terlaksana. Laporan dapat dilengkapi dari dokumen dan checklist pasca event.',
        ], true);

        return $model->find($id);
    }

    private function ensureCompletedEventReport(int $eventId): array
    {
        $model = new ReportModel();
        $report = $this->ensureReportRecord($eventId);
        $status = trim((string) ($report['realization_status'] ?? ''));

        if (in_array($status, ['', 'Belum tersedia', 'Menunggu pelaksanaan'], true)) {
            $model->update($report['id'], [
                'realization_status' => 'Menunggu laporan',
                'notes' => $report['notes'] ?: 'Event telah terlaksana. Laporan dapat dilengkapi dari dokumen dan checklist pasca event.',
            ]);

            return $model->find($report['id']);
        }

        return $report;
    }

    private function syncChecklistDocumentUpload(int $eventId, string $type, string $documentLink): void
    {
        $model = new EventChecklistItemModel();
        $item = $model
            ->where('event_id', $eventId)
            ->where('name', $this->eventDocumentChecklistName($type))
            ->first();

        if (! $item) {
            return;
        }

        $model->update($item['id'], [
            'drive_link' => $documentLink,
            'submitted_by' => (int) session('user.id'),
            'submitted_at' => date('Y-m-d H:i:s'),
            'status' => 'done',
            'completed_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function syncChecklistUploadsToDocumentRecords(int $eventId, array $uploads): void
    {
        foreach ($uploads as $type => $upload) {
            $documentLink = trim((string) ($upload['drive_link'] ?? ''));
            if ($documentLink === '') {
                continue;
            }

            if ($type === 'report') {
                $report = $this->ensureReportRecord($eventId);
                if (($report['document_link'] ?? '') !== $documentLink) {
                    (new ReportModel())->update($report['id'], ['document_link' => $documentLink]);
                }
                continue;
            }

            if ($type !== 'proposal') {
                continue;
            }

            $document = $this->ensureDocumentRecord($type, $eventId);
            if (($document['document_link'] ?? '') !== $documentLink) {
                $this->documentModel($type)->update($document['id'], [
                    'document_link' => $documentLink,
                    'status' => 'link tersedia',
                ]);
            }
        }
    }

    private function ensureDocumentRecord(string $type, int $eventId): array
    {
        $model = $this->documentModel($type);
        $document = $model->where('event_id', $eventId)->first();

        if ($document) {
            return $document;
        }

        $id = $model->insert([
            'code' => $this->nextCode('PRP', 'proposals'),
            'event_id' => $eventId,
            'status' => 'draft',
            'content' => null,
        ], true);

        return $model->find($id);
    }

    private function resolveDocumentTemplateForAi(string $type, array $event, array $document, int $templateId = 0): array
    {
        $selectedTpl = null;
        if ($templateId > 0) {
            $candidate = (new DocumentTemplateModel())->find($templateId);
            if ($candidate && ($candidate['doc_type'] ?? '') === $type) {
                $selectedTpl = $candidate;
            }
        }

        // 1. Jika user memilih template dari Menu Template Dokumen
        if ($selectedTpl) {
            $enrichedTpl = $this->enrichDocumentTemplates([$selectedTpl])[0];
            $extracted = $this->extractUploadedDocumentTemplateRecord($enrichedTpl);
            $mdGuide = (string) ($enrichedTpl['md_content'] ?? '');
            return [
                'content' => $extracted,
                'md_guide' => $mdGuide,
                'has_custom' => $extracted !== '' || $mdGuide !== '',
                'name' => (string) ($enrichedTpl['name'] ?? ''),
                'category' => (string) ($enrichedTpl['event_category'] ?? ''),
                'description' => (string) ($enrichedTpl['description'] ?? ''),
            ];
        }

        // 2. Jika ada template khusus per-event yang pernah diupload
        if (! empty($document['template_path'])) {
            $path = WRITEPATH . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $document['template_path']);
            if (is_file($path)) {
                $content = $this->extractTemplateText($path);
                if ($content !== '') {
                    return [
                        'content' => $content,
                        'md_guide' => '',
                        'has_custom' => true,
                        'name' => (string) ($document['template_name'] ?? basename($path)),
                        'category' => (string) ($event['category'] ?? ''),
                        'description' => '',
                    ];
                }
            }
        }

        // 3. Cari otomatis template Aktif di Menu Template Dokumen (prioritas kategori event sama, lalu Umum/Semua, lalu terbaru)
        $activeTemplates = (new DocumentTemplateModel())
            ->where('doc_type', $type)
            ->whereIn('status', ['active', 'Aktif', 'aktif'])
            ->orderBy('id', 'DESC')
            ->findAll();

        $eventCategory = strtolower(trim((string) ($event['category'] ?? '')));
        usort($activeTemplates, static function (array $a, array $b) use ($eventCategory): int {
            $scoreA = 0;
            $scoreB = 0;
            $catA = strtolower(trim((string) ($a['event_category'] ?? '')));
            $catB = strtolower(trim((string) ($b['event_category'] ?? '')));
            if ($eventCategory !== '' && $catA === $eventCategory) {
                $scoreA = 2;
            } elseif (in_array($catA, ['umum', 'semua'], true)) {
                $scoreA = 1;
            }
            if ($eventCategory !== '' && $catB === $eventCategory) {
                $scoreB = 2;
            } elseif (in_array($catB, ['umum', 'semua'], true)) {
                $scoreB = 1;
            }
            if ($scoreB !== $scoreA) {
                return $scoreB <=> $scoreA;
            }

            return (int) ($b['id'] ?? 0) <=> (int) ($a['id'] ?? 0);
        });

        foreach ($activeTemplates as $tpl) {
            $enrichedTpl = $this->enrichDocumentTemplates([$tpl])[0];
            $extracted = $this->extractUploadedDocumentTemplateRecord($enrichedTpl);
            $mdGuide = (string) ($enrichedTpl['md_content'] ?? '');
            if ($extracted !== '' || $mdGuide !== '') {
                return [
                    'content' => $extracted,
                    'md_guide' => $mdGuide,
                    'has_custom' => true,
                    'name' => (string) ($enrichedTpl['name'] ?? ''),
                    'category' => (string) ($enrichedTpl['event_category'] ?? ''),
                    'description' => (string) ($enrichedTpl['description'] ?? ''),
                ];
            }
        }

        // 4. Fallback standar default jika belum ada template terupload
        return [
            'content' => $this->documentTemplateContent($type, $document),
            'md_guide' => '',
            'has_custom' => false,
            'name' => '',
            'category' => '',
            'description' => '',
        ];
    }

    private function extractUploadedDocumentTemplateRecord(array $tpl): string
    {
        $relPath = trim((string) ($tpl['file_path'] ?? ''));
        if ($relPath === '') {
            return '';
        }

        $normalizedRel = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($relPath, '/\\'));
        $candidates = [
            public_path($normalizedRel),
            WRITEPATH . $normalizedRel,
        ];

        foreach ($candidates as $fullPath) {
            if (is_file($fullPath)) {
                $text = $this->extractTemplateText($fullPath);
                if ($text !== '') {
                    return $text;
                }
            }
        }

        return '';
    }

    private function documentTemplateContent(string $type, array $document): string
    {
        if (! empty($document['template_path'])) {
            $path = WRITEPATH . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $document['template_path']);
            if (is_file($path)) {
                $content = $this->extractTemplateText($path);
                if ($content !== '') {
                    return $content;
                }

                return implode("\n\n", [
                    'Template admin: ' . ($document['template_name'] ?? basename($path)),
                    'Catatan: isi template dokumen tidak dapat diekstrak sebagai teks oleh sistem. Gunakan struktur standar berikut sebagai dasar, lalu sesuaikan dengan data event.',
                    $this->defaultDocumentTemplate($type),
                ]);
            }
        }

        return $this->defaultDocumentTemplate($type);
    }

    private function extractTemplateText(string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (in_array($extension, ['docx', 'dotx'], true)) {
            return $this->extractDocxTemplateText($path);
        }

        $content = @file_get_contents($path);
        if (! is_string($content)) {
            return '';
        }

        return $this->cleanExtractedTemplateText($content);
    }

    private function extractDocxTemplateText(string $path): string
    {
        if (! class_exists(\ZipArchive::class)) {
            return '';
        }

        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return '';
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if (! is_string($xml) || $xml === '') {
            return '';
        }

        // Remove drawing/shape nodes so coordinate offsets (e.g. 149479025400) don't leak into extracted text
        $xmlClean = preg_replace('/<w:drawing\b[\s\S]*?<\/w:drawing>/i', '', $xml) ?? $xml;
        $xmlClean = preg_replace('/<v:shape\b[\s\S]*?<\/v:shape>/i', '', $xmlClean) ?? $xmlClean;

        $dom = new \DOMDocument();
        if (@$dom->loadXML($xmlClean)) {
            $xpath = new \DOMXPath($dom);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $outLines = [];
            foreach ($xpath->query('//w:body/*') as $node) {
                if ($node->nodeName === 'w:p') {
                    $tParts = [];
                    foreach ($xpath->query('.//w:t', $node) as $tNode) {
                        $tParts[] = $tNode->nodeValue;
                    }
                    $line = trim(implode('', $tParts));
                    if ($line !== '') {
                        $outLines[] = $line;
                    }
                } elseif ($node->nodeName === 'w:tbl') {
                    $rows = $xpath->query('./w:tr', $node);
                    foreach ($rows as $rIdx => $tr) {
                        $cells = [];
                        foreach ($xpath->query('./w:tc', $tr) as $tc) {
                            $cParts = [];
                            foreach ($xpath->query('.//w:t', $tc) as $ct) {
                                $cParts[] = $ct->nodeValue;
                            }
                            $cells[] = trim(preg_replace('/\s+/', ' ', implode(' ', $cParts)) ?? '');
                        }
                        if ($cells !== []) {
                            $outLines[] = '| ' . implode(' | ', $cells) . ' |';
                            if ($rIdx === 0) {
                                $outLines[] = '| ' . implode(' | ', array_fill(0, count($cells), '---')) . ' |';
                            }
                        }
                    }
                }
            }
            if ($outLines !== []) {
                return $this->cleanExtractedTemplateText(implode("\n\n", $outLines));
            }
        }

        $xmlClean = preg_replace('/<\/w:p>/', "\n", $xmlClean) ?? $xmlClean;
        $xmlClean = preg_replace('/<\/w:tr>/', "\n", $xmlClean) ?? $xmlClean;
        $text = html_entity_decode(strip_tags($xmlClean), ENT_QUOTES | ENT_XML1, 'UTF-8');

        return $this->cleanExtractedTemplateText($text);
    }

    private function cleanExtractedTemplateText(string $content): string
    {
        if (function_exists('mb_convert_encoding')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
        }

        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', $content) ?? '';
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\R{3,}/u', "\n\n", $text) ?? $text;
        $text = trim($text);

        if (mb_strlen($text, 'UTF-8') < 40) {
            return '';
        }

        return mb_substr($text, 0, 12000, 'UTF-8');
    }

    private function defaultDocumentTemplate(string $type): string
    {
        return implode("\n\n", [
            '# Proposal Kegiatan',
            '## Judul Kegiatan',
            '{{judul_event}}',
            '## Ringkasan',
            '{{ringkasan}}',
            '## Latar Belakang',
            '{{latar_belakang}}',
            '## Tujuan Kegiatan',
            '{{tujuan}}',
            '## Sasaran Peserta',
            '{{jumlah_peserta}} peserta',
            '## Jadwal dan Lokasi',
            '{{tanggal}} {{waktu}} di {{lokasi}}',
            '## Rencana Kegiatan',
            '{{rencana_kegiatan}}',
            '## Estimasi Anggaran',
            '{{budget}}',
            '## Penutup',
            '{{penutup}}',
        ]);
    }

    private function writeGeneratedDocument(string $type, string $code, string $content, array $event = [], ?array $template = null): string
    {
        $targetDir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'generated_documents';
        if (! is_dir($targetDir)) {
            @mkdir($targetDir, 0775, true);
        }
        $publicDir = public_path('uploads/generated_documents');
        if (! is_dir($publicDir)) {
            @mkdir($publicDir, 0775, true);
        }

        if ($event === []) {
            $evRow = (new EventModel())->findByCode($code);
            if ($evRow) {
                $event = $this->normalizeEvent($evRow);
            }
        }
        if ($template === null) {
            $template = (new DocumentTemplateModel())
                ->where('doc_type', $type)
                ->whereIn('status', ['active', 'Aktif', 'aktif'])
                ->orderBy('id', 'DESC')
                ->first();
        }

        $fileName = $type . '-' . $code . '-' . date('YmdHis') . '.docx';
        $docxBytes = $this->buildNativeDocxBinary($type, $code, $content, $event, $template);
        file_put_contents($targetDir . DIRECTORY_SEPARATOR . $fileName, $docxBytes);
        @file_put_contents($publicDir . DIRECTORY_SEPARATOR . $fileName, $docxBytes);

        return 'uploads/generated_documents/' . $fileName;
    }

    private function wordDocumentHtml(string $type, string $code, string $content, array $event = [], ?array $template = null): string
    {
        return $this->buildNativeDocxBinary($type, $code, $content, $event, $template);
    }

    private function docxXmlEsc(string $text): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $text) ?? $text;
        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function buildNativeDocxBinary(string $type, string $code, string $html, array $event = [], ?array $template = null): string
    {
        $isProposal = $type === 'proposal';
        $docTitle = $isProposal ? 'PROPOSAL KEGIATAN' : 'LAPORAN PERTANGGUNGJAWABAN (LPJ) KEGIATAN';
        $eventTitle = (string) ($event['title'] ?? 'Kegiatan Resmi Kampus UBSI');
        $campus = trim((string) ($event['campus_name'] ?? $event['campus'] ?? ''));
        if ($campus === '' || $campus === 'Belum ditentukan') {
            $campus = 'UBSI Kampus Pelaksana';
        }
        $dateLabel = (string) ($event['date_range_label'] ?? $event['date'] ?? date('d F Y'));
        $location = (string) ($event['location'] ?? 'Kampus Pelaksana UBSI');
        $category = (string) ($event['category'] ?? 'Sosialisasi');
        $themeText = 'Kegiatan ' . $category . ' & Pengembangan Kompetensi Kampus';
        $year = date('Y', strtotime((string) ($event['date'] ?? 'now'))) ?: date('Y');

        $logoRaw = $this->extractTemplateLogoBinary($template);
        $logoMime = $logoRaw['mime'] ?? 'image/png';
        $logoExt = str_contains($logoMime, 'png') ? 'png' : (str_contains($logoMime, 'gif') ? 'gif' : 'jpg');
        $logoBytes = $logoRaw['bytes'] ?? '';

        $bodyXml = '';

        // ================= HALAMAN 1: COVER PAGE (FORMAT & LOGO SESUAI PREVIEW) =================
        $bodyXml .= '<w:tbl>'
            . '<w:tblPr>'
            . '<w:tblW w:w="5000" w:type="pct"/>'
            . '<w:tblBorders>'
            . '<w:top w:val="none" w:sz="0" w:space="0" w:color="auto"/>'
            . '<w:left w:val="none" w:sz="0" w:space="0" w:color="auto"/>'
            . '<w:bottom w:val="single" w:sz="18" w:space="6" w:color="2563EB"/>'
            . '<w:right w:val="none" w:sz="0" w:space="0" w:color="auto"/>'
            . '<w:insideH w:val="none" w:sz="0" w:space="0" w:color="auto"/>'
            . '<w:insideV w:val="none" w:sz="0" w:space="0" w:color="auto"/>'
            . '</w:tblBorders>'
            . '<w:tblCellMar><w:top w:w="60" w:type="dxa"/><w:bottom w:w="140" w:type="dxa"/></w:tblCellMar>'
            . '</w:tblPr>'
            . '<w:tr>'
            . '<w:tc><w:tcPr><w:tcW w:w="2500" w:type="pct"/></w:tcPr>'
            . '<w:p><w:pPr><w:jc w:val="left"/><w:spacing w:before="0" w:after="0"/></w:pPr>'
            . '<w:r><w:rPr><w:b/><w:sz w:val="28"/><w:szCs w:val="28"/><w:color w:val="1E3A8A"/></w:rPr><w:t>BSI GROUP</w:t></w:r></w:p></w:tc>'
            . '<w:tc><w:tcPr><w:tcW w:w="2500" w:type="pct"/></w:tcPr>'
            . '<w:p><w:pPr><w:jc w:val="right"/><w:spacing w:before="0" w:after="0"/></w:pPr>'
            . '<w:r><w:rPr><w:b/><w:sz w:val="22"/><w:szCs w:val="22"/><w:color w:val="2563EB"/></w:rPr><w:t>Kampus Digital Kreatif</w:t></w:r></w:p></w:tc>'
            . '</w:tr>'
            . '</w:tbl>';

        $bodyXml .= $this->docxParagraph($docTitle, ['align' => 'center', 'bold' => true, 'size' => 36, 'color' => '0F172A', 'before' => 640, 'after' => 160]);
        $bodyXml .= $this->docxParagraph($eventTitle, ['align' => 'center', 'bold' => true, 'size' => 30, 'color' => '1D4ED8', 'before' => 80, 'after' => 140]);
        $bodyXml .= $this->docxParagraph('“' . $themeText . '”', ['align' => 'center', 'bold' => true, 'italic' => true, 'size' => 23, 'color' => '475569', 'before' => 40, 'after' => 140]);
        $bodyXml .= $this->docxParagraph($dateLabel, ['align' => 'center', 'bold' => true, 'size' => 24, 'color' => '0F172A', 'before' => 40, 'after' => 320]);

        if ($logoBytes !== '') {
            $bodyXml .= $this->docxLogoParagraph('rIdLogo', 1550000, 1550000);
        }

        $bodyXml .= '<w:tbl>'
            . '<w:tblPr>'
            . '<w:tblW w:w="6200" w:type="dxa"/>'
            . '<w:jc w:val="center"/>'
            . '<w:tblBorders>'
            . '<w:top w:val="single" w:sz="8" w:space="0" w:color="CBD5E1"/>'
            . '<w:left w:val="single" w:sz="8" w:space="0" w:color="CBD5E1"/>'
            . '<w:bottom w:val="single" w:sz="8" w:space="0" w:color="CBD5E1"/>'
            . '<w:right w:val="single" w:sz="8" w:space="0" w:color="CBD5E1"/>'
            . '<w:insideH w:val="none" w:sz="0" w:space="0" w:color="auto"/>'
            . '<w:insideV w:val="none" w:sz="0" w:space="0" w:color="auto"/>'
            . '</w:tblBorders>'
            . '<w:tblCellMar><w:top w:w="100" w:type="dxa"/><w:bottom w:w="100" w:type="dxa"/><w:left w:w="200" w:type="dxa"/><w:right w:w="200" w:type="dxa"/></w:tblCellMar>'
            . '</w:tblPr>';
        foreach ([['Tanggal', $dateLabel], ['Lokasi', $location], ['Kampus', $campus]] as $metaRow) {
            $bodyXml .= '<w:tr>'
                . '<w:tc><w:tcPr><w:tcW w:w="1600" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="F8FAFC"/></w:tcPr>'
                . '<w:p><w:pPr><w:spacing w:before="40" w:after="40"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="22"/><w:color w:val="64748B"/></w:rPr><w:t>' . $this->docxXmlEsc($metaRow[0]) . '</w:t></w:r></w:p></w:tc>'
                . '<w:tc><w:tcPr><w:tcW w:w="4600" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="F8FAFC"/></w:tcPr>'
                . '<w:p><w:pPr><w:spacing w:before="40" w:after="40"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="22"/><w:color w:val="0F172A"/></w:rPr><w:t>: ' . $this->docxXmlEsc($metaRow[1]) . '</w:t></w:r></w:p></w:tc>'
                . '</w:tr>';
        }
        $bodyXml .= '</w:tbl>';

        $bodyXml .= '<w:p><w:pPr><w:pBdr><w:top w:val="single" w:sz="12" w:space="12" w:color="2563EB"/></w:pBdr><w:spacing w:before="680" w:after="80"/><w:jc w:val="center"/></w:pPr>'
            . '<w:r><w:rPr><w:b/><w:sz w:val="26"/><w:szCs w:val="26"/><w:color w:val="0F172A"/></w:rPr><w:t>UNIVERSITAS BINA SARANA INFORMATIKA</w:t></w:r></w:p>';
        $bodyXml .= $this->docxParagraph(strtoupper($campus), ['align' => 'center', 'bold' => true, 'size' => 24, 'color' => '1E40AF', 'before' => 40, 'after' => 60]);
        $bodyXml .= $this->docxParagraph((string) $year, ['align' => 'center', 'bold' => true, 'size' => 22, 'color' => '475569', 'before' => 20, 'after' => 120]);

        // Page Break setelah Halaman 1 (Cover)
        $bodyXml .= '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';

        // ================= HALAMAN 2..N: ISI DOKUMEN PER HALAMAN =================
        $bodyXml .= $this->convertBodyHtmlToOpenXml($html);

        // Section Properties (A4 + Footer Nomor Halaman)
        $bodyXml .= '<w:sectPr>'
            . '<w:footerReference w:type="default" r:id="rId3"/>'
            . '<w:pgSz w:w="11906" w:h="16838"/>'
            . '<w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440" w:header="720" w:footer="720" w:gutter="0"/>'
            . '<w:titlePg/>'
            . '</w:sectPr>';

        $documentXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
            . 'xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" '
            . 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
            . 'xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<w:body>' . $bodyXml . '</w:body></w:document>';

        $tmpFile = tempnam(sys_get_temp_dir(), 'evdocx_');
        $zip = new \ZipArchive();
        $zip->open($tmpFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Default Extension="' . $logoExt . '" ContentType="' . $logoMime . '"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            . '<Override PartName="/word/settings.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.settings+xml"/>'
            . '<Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/>'
            . '</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>');

        $relsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/settings" Target="settings.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/>';
        if ($logoBytes !== '') {
            $relsXml .= '<Relationship Id="rIdLogo" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/cover_logo.' . $logoExt . '"/>';
            $zip->addFromString('word/media/cover_logo.' . $logoExt, $logoBytes);
        }
        $relsXml .= '</Relationships>';
        $zip->addFromString('word/_rels/document.xml.rels', $relsXml);

        $zip->addFromString('word/settings.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:settings xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:view w:val="print"/>'
            . '<w:zoom w:percent="100"/>'
            . '</w:settings>');

        $zip->addFromString('word/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:docDefaults>'
            . '<w:rPrDefault><w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman"/><w:sz w:val="24"/><w:szCs w:val="24"/><w:color w:val="0F172A"/></w:rPr></w:rPrDefault>'
            . '<w:pPrDefault><w:pPr><w:spacing w:after="140" w:line="340" w:lineRule="auto"/></w:pPr></w:pPrDefault>'
            . '</w:docDefaults>'
            . '</w:styles>');

        $zip->addFromString('word/footer1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:ftr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:p>'
            . '<w:pPr><w:pBdr><w:top w:val="single" w:sz="6" w:space="4" w:color="CBD5E1"/></w:pBdr><w:jc w:val="right"/></w:pPr>'
            . '<w:r><w:rPr><w:sz w:val="18"/><w:color w:val="64748B"/></w:rPr><w:t xml:space="preserve">Universitas Bina Sarana Informatika  •  Halaman </w:t></w:r>'
            . '<w:fldSimple w:instr="PAGE"><w:r><w:rPr><w:b/><w:sz w:val="18"/><w:color w:val="1E3A8A"/></w:rPr><w:t>1</w:t></w:r></w:fldSimple>'
            . '<w:r><w:rPr><w:sz w:val="18"/><w:color w:val="64748B"/></w:rPr><w:t xml:space="preserve"> dari </w:t></w:r>'
            . '<w:fldSimple w:instr="NUMPAGES"><w:r><w:rPr><w:b/><w:sz w:val="18"/><w:color w:val="1E3A8A"/></w:rPr><w:t>1</w:t></w:r></w:fldSimple>'
            . '</w:p>'
            . '</w:ftr>');

        $zip->addFromString('word/document.xml', $documentXml);
        $zip->close();

        $bin = (string) @file_get_contents($tmpFile);
        @unlink($tmpFile);
        return $bin;
    }

    private function docxParagraph(string $text, array $opts = []): string
    {
        $align = $opts['align'] ?? 'both';
        $bold = ! empty($opts['bold']);
        $italic = ! empty($opts['italic']);
        $size = (int) ($opts['size'] ?? 24);
        $color = (string) ($opts['color'] ?? '0F172A');
        $before = (int) ($opts['before'] ?? 0);
        $after = (int) ($opts['after'] ?? 140);
        $line = (int) ($opts['line'] ?? 340);

        $rPr = '<w:rPr>';
        if ($bold) {
            $rPr .= '<w:b/>';
        }
        if ($italic) {
            $rPr .= '<w:i/>';
        }
        $rPr .= '<w:sz w:val="' . $size . '"/><w:szCs w:val="' . $size . '"/><w:color w:val="' . $color . '"/></w:rPr>';

        return '<w:p>'
            . '<w:pPr><w:spacing w:before="' . $before . '" w:after="' . $after . '" w:line="' . $line . '" w:lineRule="auto"/><w:jc w:val="' . $align . '"/></w:pPr>'
            . '<w:r>' . $rPr . '<w:t xml:space="preserve">' . $this->docxXmlEsc($text) . '</w:t></w:r>'
            . '</w:p>';
    }

    private function docxLogoParagraph(string $rId, int $cx, int $cy): string
    {
        return '<w:p>'
            . '<w:pPr><w:spacing w:before="220" w:after="260"/><w:jc w:val="center"/></w:pPr>'
            . '<w:r>'
            . '<w:drawing>'
            . '<wp:inline distT="0" distB="0" distL="0" distR="0">'
            . '<wp:extent cx="' . $cx . '" cy="' . $cy . '"/>'
            . '<wp:docPr id="1" name="CoverLogo"/>'
            . '<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<pic:pic>'
            . '<pic:nvPicPr><pic:cNvPr id="0" name="cover_logo.png"/><pic:cNvPicPr/></pic:nvPicPr>'
            . '<pic:blipFill><a:blip r:embed="' . $rId . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
            . '</pic:pic>'
            . '</a:graphicData></a:graphic>'
            . '</wp:inline>'
            . '</w:drawing>'
            . '</w:r>'
            . '</w:p>';
    }

    private function convertBodyHtmlToOpenXml(string $html): string
    {
        $bodyOnly = $this->stripDocumentCoverFromHtml($html);
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8"><div id="docx-root">' . $bodyOnly . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        $root = $dom->getElementById('docx-root');
        if (! $root) {
            return $this->docxParagraph(strip_tags($bodyOnly));
        }

        $hasEmittedContent = false;
        return $this->walkDomToOpenXml($root, $hasEmittedContent);
    }

    private function walkDomToOpenXml(\DOMNode $parent, bool &$hasEmittedContent): string
    {
        $xml = '';
        foreach ($parent->childNodes as $node) {
            if ($node->nodeType === XML_TEXT_NODE) {
                $t = trim($node->nodeValue ?? '');
                if ($t !== '') {
                    $xml .= $this->docxParagraph($t);
                    $hasEmittedContent = true;
                }
                continue;
            }
            if ($node->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }

            $tag = strtolower($node->nodeName);
            $classAttr = ($node instanceof \DOMElement) ? strtolower($node->getAttribute('class')) : '';
            if (str_contains($classAttr, 'doc-cover-page') || str_contains($classAttr, 'ai-doc-cover') || str_contains($classAttr, 'ai-page-meta-top') || str_contains($classAttr, 'ai-page-meta-foot')) {
                continue;
            }

            if (str_contains($classAttr, 'page-break')) {
                if ($hasEmittedContent) {
                    $xml .= '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
                }
                continue;
            }

            if (in_array($tag, ['h1', 'h2', 'h3', 'h4'], true)) {
                $headingText = trim(preg_replace('/\s+/', ' ', $node->textContent ?? '') ?? '');
                if ($headingText === '') {
                    continue;
                }
                $isMajorChapter = preg_match('/^(?:KATA\s+PENGANTAR|DAFTAR\s+ISI|BAB\s+[IVX0-9]+|LAMPIRAN|[EFGIJ]\.\s+(?:KONSEP|SUSUNAN|RUNDOWN|RENCANA\s+ANGGARAN|REALISASI\s+ANGGARAN|PENUTUP))\b/iu', $headingText) === 1 || $tag === 'h1';
                if ($isMajorChapter && $hasEmittedContent) {
                    $xml .= '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
                }
                $isCenteredMajor = preg_match('/^(?:KATA\s+PENGANTAR|DAFTAR\s+ISI|BAB\s+[IVX0-9]+|LAMPIRAN)\b/iu', $headingText) === 1 || $tag === 'h1';
                $xml .= $this->docxParagraph($headingText, [
                    'align' => $isCenteredMajor ? 'center' : 'left',
                    'bold' => true,
                    'size' => $isCenteredMajor ? 28 : 25,
                    'color' => $isCenteredMajor ? '0F172A' : '1E3A8A',
                    'before' => $isMajorChapter ? 120 : 240,
                    'after' => 160,
                ]);
                $hasEmittedContent = true;
                continue;
            }

            if ($tag === 'p') {
                $pText = trim($node->textContent ?? '');
                if ($pText === '') {
                    continue;
                }
                $isMajorInP = preg_match('/^(?:KATA\s+PENGANTAR|DAFTAR\s+ISI|BAB\s+[IVX0-9]+(?:\s+[A-Z\s]+)?|LAMPIRAN)$/u', $pText) === 1;
                if ($isMajorInP) {
                    if ($hasEmittedContent) {
                        $xml .= '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
                    }
                    $xml .= $this->docxParagraph($pText, [
                        'align' => 'center',
                        'bold' => true,
                        'size' => 28,
                        'color' => '0F172A',
                        'before' => 120,
                        'after' => 160,
                    ]);
                    $hasEmittedContent = true;
                    continue;
                }
                $xml .= $this->convertParagraphNodeToOpenXml($node);
                $hasEmittedContent = true;
                continue;
            }

            if ($tag === 'ul' || $tag === 'ol') {
                $idx = 1;
                foreach ($node->childNodes as $li) {
                    if (strtolower($li->nodeName) === 'li') {
                        $liText = trim(preg_replace('/\s+/', ' ', $li->textContent ?? '') ?? '');
                        if ($liText !== '') {
                            $prefix = $tag === 'ol' ? ($idx . '. ') : '• ';
                            $xml .= '<w:p>'
                                . '<w:pPr><w:spacing w:before="40" w:after="100" w:line="340" w:lineRule="auto"/><w:ind w:left="540" w:hanging="280"/><w:jc w:val="both"/></w:pPr>'
                                . '<w:r><w:rPr><w:sz w:val="24"/><w:color w:val="0F172A"/></w:rPr><w:t xml:space="preserve">' . $this->docxXmlEsc($prefix . $liText) . '</w:t></w:r>'
                                . '</w:p>';
                            $idx++;
                            $hasEmittedContent = true;
                        }
                    }
                }
                continue;
            }

            if ($tag === 'table') {
                $xml .= $this->convertTableNodeToOpenXml($node);
                $hasEmittedContent = true;
                continue;
            }

            if ($tag === 'div' || $tag === 'section' || $tag === 'article') {
                $styleAttr = ($node instanceof \DOMElement) ? strtolower($node->getAttribute('style')) : '';
                if (str_contains($styleAttr, 'justify-content:space-between') || str_contains($styleAttr, 'justify-content: space-between')) {
                    $xml .= $this->convertFlexSignatureToTableOpenXml($node);
                    $hasEmittedContent = true;
                    continue;
                }
                $xml .= $this->walkDomToOpenXml($node, $hasEmittedContent);
                continue;
            }
        }
        return $xml;
    }

    private function convertParagraphNodeToOpenXml(\DOMNode $pNode): string
    {
        $styleAttr = ($pNode instanceof \DOMElement) ? strtolower($pNode->getAttribute('style')) : '';
        $align = 'both';
        if (str_contains($styleAttr, 'text-align:center') || str_contains($styleAttr, 'text-align: center')) {
            $align = 'center';
        } elseif (str_contains($styleAttr, 'text-align:right') || str_contains($styleAttr, 'text-align: right')) {
            $align = 'right';
        }

        $runsXml = $this->buildRunsFromInlineNodes($pNode, false, false);
        if ($runsXml === '') {
            return '';
        }

        return '<w:p>'
            . '<w:pPr><w:spacing w:before="60" w:after="140" w:line="340" w:lineRule="auto"/><w:jc w:val="' . $align . '"/></w:pPr>'
            . $runsXml
            . '</w:p>';
    }

    private function buildRunsFromInlineNodes(\DOMNode $parent, bool $bold, bool $italic): string
    {
        $runs = '';
        foreach ($parent->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $text = preg_replace('/[ \t\r\n]+/', ' ', $child->nodeValue ?? '') ?? '';
                if ($text !== '') {
                    $rPr = '<w:rPr>';
                    if ($bold) {
                        $rPr .= '<w:b/>';
                    }
                    if ($italic) {
                        $rPr .= '<w:i/>';
                    }
                    $rPr .= '<w:sz w:val="24"/><w:szCs w:val="24"/><w:color w:val="0F172A"/></w:rPr>';
                    $runs .= '<w:r>' . $rPr . '<w:t xml:space="preserve">' . $this->docxXmlEsc($text) . '</w:t></w:r>';
                }
            } elseif ($child->nodeType === XML_ELEMENT_NODE) {
                $cTag = strtolower($child->nodeName);
                if ($cTag === 'br') {
                    $runs .= '<w:r><w:br/></w:r>';
                } elseif (in_array($cTag, ['strong', 'b'], true)) {
                    $runs .= $this->buildRunsFromInlineNodes($child, true, $italic);
                } elseif (in_array($cTag, ['em', 'i'], true)) {
                    $runs .= $this->buildRunsFromInlineNodes($child, $bold, true);
                } else {
                    $runs .= $this->buildRunsFromInlineNodes($child, $bold, $italic);
                }
            }
        }
        return $runs;
    }

    private function convertTableNodeToOpenXml(\DOMNode $tableNode): string
    {
        $xpath = new \DOMXPath($tableNode->ownerDocument);
        $rows = $xpath->query('.//tr', $tableNode);
        if (! $rows || $rows->length === 0) {
            return '';
        }

        $tblXml = '<w:tbl>'
            . '<w:tblPr>'
            . '<w:tblW w:w="5000" w:type="pct"/>'
            . '<w:tblBorders>'
            . '<w:top w:val="single" w:sz="6" w:space="0" w:color="94A3B8"/>'
            . '<w:left w:val="single" w:sz="6" w:space="0" w:color="94A3B8"/>'
            . '<w:bottom w:val="single" w:sz="6" w:space="0" w:color="94A3B8"/>'
            . '<w:right w:val="single" w:sz="6" w:space="0" w:color="94A3B8"/>'
            . '<w:insideH w:val="single" w:sz="6" w:space="0" w:color="CBD5E1"/>'
            . '<w:insideV w:val="single" w:sz="6" w:space="0" w:color="CBD5E1"/>'
            . '</w:tblBorders>'
            . '<w:tblCellMar><w:top w:w="90" w:type="dxa"/><w:bottom w:w="90" w:type="dxa"/><w:left w:w="130" w:type="dxa"/><w:right w:w="130" w:type="dxa"/></w:tblCellMar>'
            . '</w:tblPr>';

        foreach ($rows as $rIdx => $tr) {
            $cells = $xpath->query('./th|./td', $tr);
            if (! $cells || $cells->length === 0) {
                continue;
            }
            $tblXml .= '<w:tr>';
            foreach ($cells as $cell) {
                $isHeader = strtolower($cell->nodeName) === 'th' || $rIdx === 0;
                $colspan = ($cell instanceof \DOMElement && $cell->hasAttribute('colspan')) ? max(1, (int) $cell->getAttribute('colspan')) : 1;
                $tcPr = '<w:tcPr>';
                if ($colspan > 1) {
                    $tcPr .= '<w:gridSpan w:val="' . $colspan . '"/>';
                }
                if ($isHeader) {
                    $tcPr .= '<w:shd w:val="clear" w:color="auto" w:fill="EFF6FF"/>';
                }
                $tcPr .= '</w:tcPr>';

                $cellText = trim(preg_replace('/\s+/', ' ', $cell->textContent ?? '') ?? '');
                $align = $isHeader ? 'center' : 'left';
                $rPr = '<w:rPr>' . ($isHeader ? '<w:b/>' : '') . '<w:sz w:val="22"/><w:szCs w:val="22"/><w:color w:val="0F172A"/></w:rPr>';

                $tblXml .= '<w:tc>' . $tcPr
                    . '<w:p><w:pPr><w:spacing w:before="40" w:after="40" w:line="280" w:lineRule="auto"/><w:jc w:val="' . $align . '"/></w:pPr>'
                    . '<w:r>' . $rPr . '<w:t xml:space="preserve">' . $this->docxXmlEsc($cellText) . '</w:t></w:r>'
                    . '</w:p></w:tc>';
            }
            $tblXml .= '</w:tr>';
        }

        $tblXml .= '</w:tbl>';
        return $tblXml;
    }

    private function convertFlexSignatureToTableOpenXml(\DOMNode $flexNode): string
    {
        $cols = [];
        foreach ($flexNode->childNodes as $child) {
            if ($child->nodeType === XML_ELEMENT_NODE) {
                $lines = [];
                foreach ($child->childNodes as $sub) {
                    if ($sub->nodeType === XML_ELEMENT_NODE || $sub->nodeType === XML_TEXT_NODE) {
                        $t = trim($sub->textContent ?? '');
                        if ($t !== '') {
                            $lines[] = $t;
                        }
                    }
                }
                if ($lines !== []) {
                    $cols[] = $lines;
                }
            }
        }
        if ($cols === []) {
            return '';
        }

        $tblXml = '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/></w:tblPr><w:tr>';
        $pct = (int) floor(5000 / count($cols));
        foreach ($cols as $colLines) {
            $tblXml .= '<w:tc><w:tcPr><w:tcW w:w="' . $pct . '" w:type="pct"/></w:tcPr>';
            foreach ($colLines as $lIdx => $line) {
                $before = ($lIdx === count($colLines) - 2 && count($colLines) >= 3) ? 840 : 40;
                $bold = $lIdx >= 1;
                $tblXml .= $this->docxParagraph($line, [
                    'align' => 'center',
                    'bold' => $bold,
                    'size' => 22,
                    'before' => $before,
                    'after' => 40,
                ]);
            }
            $tblXml .= '</w:tc>';
        }
        $tblXml .= '</w:tr></w:tbl>';
        return $tblXml;
    }

    private function markdownToWordHtml(string $content): string
    {
        $trimmed = trim($content);
        if ($trimmed === '') {
            return '';
        }

        // If content is already formatted HTML (from visual sheet / buildOfficialDocumentHtml), preserve HTML tags
        if (preg_match('/<(?:div|table|h[1-6]|p|ul|ol|thead|tbody|tr)\b/i', $trimmed) === 1) {
            return $trimmed;
        }

        $lines = preg_split('/\R/', $trimmed) ?: [];
        $html = [];
        $listType = null;
        $headingCount = 0;
        $closeList = static function () use (&$html, &$listType): void {
            if ($listType !== null) {
                $html[] = '</' . $listType . '>';
                $listType = null;
            }
        };

        $totalLines = count($lines);
        for ($index = 0; $index < $totalLines; $index++) {
            $line = trim($lines[$index]);
            if ($this->isMarkdownTableLine($line)) {
                $closeList();
                $tableLines = [];
                while ($index < $totalLines && $this->isMarkdownTableLine(trim($lines[$index]))) {
                    $tableLines[] = trim($lines[$index]);
                    $index++;
                }
                $index--;
                $html[] = $this->markdownTableToWordHtml($tableLines);
                continue;
            }

            $line = trim($line);
            if ($line === '') {
                $closeList();
                continue;
            }

            if (preg_match('/^-{3,}$/', $line) === 1) {
                $closeList();
                $html[] = '<div class="page-break"></div>';
                continue;
            }

            if (str_starts_with($line, '# ')) {
                $closeList();
                $heading = trim(substr($line, 2));
                $headingCount++;
                $html[] = '<h1 class="' . ($headingCount === 1 ? 'first-heading' : 'page-heading') . '">' . $this->formatInlineWordHtml($heading) . '</h1>';
                continue;
            }

            if (str_starts_with($line, '## ')) {
                $closeList();
                $html[] = '<h2>' . $this->formatInlineWordHtml(trim(substr($line, 3))) . '</h2>';
                continue;
            }

            if (str_starts_with($line, '### ')) {
                $closeList();
                $html[] = '<h3>' . $this->formatInlineWordHtml(trim(substr($line, 4))) . '</h3>';
                continue;
            }

            if ($this->looksLikeMajorDocumentHeading($line)) {
                $closeList();
                $headingCount++;
                $html[] = '<h1 class="' . ($headingCount === 1 ? 'first-heading' : 'page-heading') . '">' . $this->formatInlineWordHtml($line) . '</h1>';
                continue;
            }

            if ($this->looksLikeSubDocumentHeading($line)) {
                $closeList();
                $html[] = '<h2>' . $this->formatInlineWordHtml($line) . '</h2>';
                continue;
            }

            if (preg_match('/^[-*]\s+(.+)$/', $line, $matches) === 1) {
                if ($listType !== 'ul') {
                    $closeList();
                    $html[] = '<ul>';
                    $listType = 'ul';
                }
                $html[] = '<li>' . $this->formatInlineWordHtml($matches[1]) . '</li>';
                continue;
            }

            if (preg_match('/^\d+\.\s+(.+)$/', $line, $matches) === 1) {
                if ($listType !== 'ol') {
                    $closeList();
                    $html[] = '<ol>';
                    $listType = 'ol';
                }
                $html[] = '<li>' . $this->formatInlineWordHtml($matches[1]) . '</li>';
                continue;
            }

            $closeList();
            $paragraphClass = preg_match('/^(Jakarta,|Mengetahui,|Menyetujui,|Steering Committee|Ketua Pelaksana|Pimpinan Kampus|Rektor)/i', $line) === 1
                ? ' class="center"'
                : '';
            $html[] = '<p' . $paragraphClass . '>' . $this->formatInlineWordHtml($line) . '</p>';
        }

        $closeList();

        return implode("\n", $html);
    }

    private function isMarkdownTableLine(string $line): bool
    {
        return $line !== '' && substr_count($line, '|') >= 2;
    }

    private function markdownTableToWordHtml(array $lines): string
    {
        $rows = [];
        foreach ($lines as $line) {
            $cells = array_map('trim', explode('|', trim($line, '| ')));
            if ($cells === [] || $this->isMarkdownTableSeparator($cells)) {
                continue;
            }
            $rows[] = $cells;
        }

        if ($rows === []) {
            return '';
        }

        $columnCount = max(array_map('count', $rows));
        $html = ['<table>'];
        foreach ($rows as $rowIndex => $row) {
            $html[] = '<tr>';
            for ($cellIndex = 0; $cellIndex < $columnCount; $cellIndex++) {
                $cell = $row[$cellIndex] ?? '';
                $tag = $rowIndex === 0 ? 'th' : 'td';
                $class = preg_match('/^(no|qty|hari)$/i', $cell) === 1 || preg_match('/^\d+$/', $cell) === 1 ? ' class="number"' : '';
                $html[] = '<' . $tag . $class . '>' . $this->formatInlineWordHtml($cell) . '</' . $tag . '>';
            }
            $html[] = '</tr>';
        }
        $html[] = '</table>';

        return implode("\n", $html);
    }

    private function isMarkdownTableSeparator(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell === '' || preg_match('/^:?-{3,}:?$/', $cell) !== 1) {
                return false;
            }
        }

        return true;
    }

    private function looksLikeMajorDocumentHeading(string $line): bool
    {
        return preg_match('/^(HALAMAN COVER|KATA PENGANTAR|DAFTAR ISI|BAB\s+[IVXLCDM]+|HALAMAN PENGESAHAN)\b/i', $line) === 1;
    }

    private function looksLikeSubDocumentHeading(string $line): bool
    {
        return preg_match('/^\d+\.\d+\s+.+$/', $line) === 1;
    }

    private function formatInlineWordHtml(string $text): string
    {
        $escaped = esc($text);
        $escaped = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/__(.+?)__/', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/\*(.+?)\*/', '<em>$1</em>', $escaped) ?? $escaped;

        return $escaped;
    }

    private function eventCode(int $eventId): string
    {
        if (isset($this->eventCodeCache[$eventId])) {
            return $this->eventCodeCache[$eventId];
        }

        $event = (new EventModel())->find($eventId);
        if ($event) {
            $this->eventCodeCache[$eventId] = (string) $event['code'];
        }

        return $event['code'] ?? (string) $eventId;
    }

    private function stats(array $events, array $reports): array
    {
        $pending = count(array_filter($events, static fn ($event) => $event['status'] === 'diajukan'));
        $participants = array_sum(array_map(static fn ($event) => (int) $event['participants_count'], $events));
        $readyReports = count(array_filter($reports, static fn ($report) => $report['realization_status'] === 'Lengkap'));

        return [
            ['label' => 'Total Event', 'value' => count($events), 'trend' => '+real-time', 'tone' => 'blue'],
            ['label' => 'Menunggu Approval', 'value' => $pending, 'trend' => 'perlu review', 'tone' => 'amber'],
            ['label' => 'Total Peserta', 'value' => $participants, 'trend' => 'akumulasi', 'tone' => 'green'],
            ['label' => 'Laporan Lengkap', 'value' => $readyReports, 'trend' => 'post event', 'tone' => 'violet'],
        ];
    }

    private function analyticsStats(array $events, array $reports, array $crmSummary): array
    {
        $readyReports = count(array_filter($reports, static fn ($report) => ($report['realization_status'] ?? '') === 'Lengkap'));

        return [
            ['label' => 'Total Event', 'value' => count($events), 'suffix' => '', 'trend' => 'sesuai kampus', 'tone' => 'blue'],
            ['label' => 'Hasil CRM', 'value' => $crmSummary['score'], 'suffix' => '%', 'trend' => 'keberhasilan follow up', 'tone' => $crmSummary['tone']],
            ['label' => 'Data Terkumpul', 'value' => $crmSummary['total'], 'suffix' => '', 'trend' => 'data CRM', 'tone' => 'green'],
            ['label' => 'Laporan Lengkap', 'value' => $readyReports, 'suffix' => '', 'trend' => 'post event', 'tone' => 'violet'],
        ];
    }

    private function specialAnalyticsState(array $events, array $campuses, string $year, string $month): array
    {
        $monthLabels = $this->shortMonthLabels();
        $eventsInYear = $this->filterEventsByYear($events, $year);
        $eventsInPeriod = $month === '' ? $eventsInYear : $this->filterEventsByMonth($eventsInYear, $month);
        $targetMonths = $month === '' ? 12 : 1;
        $targetRegular = $targetMonths * 2;
        $targetOpenhouse = $targetMonths * 2;
        $targetTotal = $targetRegular + $targetOpenhouse;
        $eventsByCampus = [];
        $eventsYearByCampus = [];

        foreach ($eventsInPeriod as $event) {
            $eventsByCampus[(int) ($event['campus_id'] ?? 0)][] = $event;
        }

        foreach ($eventsInYear as $event) {
            $eventsYearByCampus[(int) ($event['campus_id'] ?? 0)][] = $event;
        }

        $rows = [];
        foreach ($campuses as $campus) {
            $campusId = (int) ($campus['id'] ?? 0);
            if ($campusId <= 0) {
                continue;
            }

            $periodEvents = $eventsByCampus[$campusId] ?? [];
            $yearEvents = $eventsYearByCampus[$campusId] ?? [];
            $openhouseCount = count(array_filter($periodEvents, fn (array $event): bool => $this->isOpenhouseCategory((string) ($event['category'] ?? ''))));
            $regularCount = count(array_filter($periodEvents, fn (array $event): bool => $this->isOneCampusTwoEventCategory((string) ($event['category'] ?? ''))));
            $eligibleTotal = $regularCount + $openhouseCount;
            $regularGap = max(0, $targetRegular - $regularCount);
            $openhouseGap = max(0, $targetOpenhouse - $openhouseCount);
            $totalGap = $regularGap + $openhouseGap;
            $monthly = array_fill_keys(array_keys($monthLabels), 0);

            foreach ($yearEvents as $event) {
                if (! $this->isOneCampusFulfillmentCategory((string) ($event['category'] ?? ''))) {
                    continue;
                }

                $eventMonth = substr((string) ($event['date'] ?? ''), 5, 2);
                if (isset($monthly[$eventMonth])) {
                    $monthly[$eventMonth]++;
                }
            }

            $maxMonthly = max(1, max($monthly));
            $rows[] = [
                'campus_id' => $campusId,
                'campus' => (string) ($campus['name'] ?? 'Tanpa kampus'),
                'total' => $eligibleTotal,
                'regular' => $regularCount,
                'openhouse' => $openhouseCount,
                'target_total' => $targetTotal,
                'target_regular' => $targetRegular,
                'target_openhouse' => $targetOpenhouse,
                'regular_gap' => $regularGap,
                'openhouse_gap' => $openhouseGap,
                'total_gap' => $totalGap,
                'percent' => $targetTotal > 0 ? min(100, (int) round(($eligibleTotal / $targetTotal) * 100)) : 100,
                'target_met' => $totalGap === 0,
                'monthly' => array_map(static fn (int $count): array => [
                    'count' => $count,
                    'percent' => (int) round(($count / $maxMonthly) * 100),
                ], $monthly),
            ];
        }

        usort($rows, static function (array $left, array $right): int {
            return ($right['total_gap'] <=> $left['total_gap'])
                ?: ($left['percent'] <=> $right['percent'])
                ?: strcmp((string) $left['campus'], (string) $right['campus']);
        });

        $notifications = array_values(array_filter($rows, static fn (array $row): bool => ! $row['target_met']));
        $targetMet = count($rows) - count($notifications);

        return [
            'summary' => [
                ['label' => 'Kampus Dipantau', 'value' => count($rows), 'suffix' => '', 'trend' => 'seluruh master kampus', 'tone' => 'blue'],
                ['label' => 'Mencapai Target', 'value' => $targetMet, 'suffix' => '', 'trend' => 'sesuai periode', 'tone' => 'green'],
                ['label' => 'Belum Target', 'value' => count($notifications), 'suffix' => '', 'trend' => 'perlu tindak lanjut', 'tone' => count($notifications) > 0 ? 'red' : 'green'],
                ['label' => 'Total Event', 'value' => count($eventsInPeriod), 'suffix' => '', 'trend' => 'periode terpilih', 'tone' => 'violet'],
            ],
            'eventsInPeriod' => $eventsInPeriod,
            'campusRows' => $rows,
            'notifications' => $notifications,
            'monthLabels' => $monthLabels,
        ];
    }

    private function specialStrategyReportRows(
        array $events,
        array $campuses,
        array $schoolReports,
        array $ojtReports,
        array $bannerReports,
        string $year,
        string $month
    ): array {
        $targets = $this->specialStrategyTargets();
        $eventsInPeriod = $this->filterEventsByMonth($this->filterEventsByYear($events, $year), $month);
        $rows = [];

        foreach ($campuses as $campus) {
            $campusId = (int) ($campus['id'] ?? 0);
            if ($campusId <= 0) {
                continue;
            }

            $rows[$campusId] = [
                'campus_id' => $campusId,
                'campus' => (string) ($campus['name'] ?? 'Tanpa kampus'),
                'octh' => 0,
                'octe' => 0,
                'octs' => 0,
                'ocfo' => 0,
                'ocfs' => 0,
            ];
        }

        foreach ($eventsInPeriod as $event) {
            $campusId = (int) ($event['campus_id'] ?? 0);
            if (! isset($rows[$campusId])) {
                continue;
            }

            if ($this->isOpenhouseCategory((string) ($event['category'] ?? ''))) {
                $rows[$campusId]['octh']++;
            } elseif ($this->isOneCampusTwoEventCategory((string) ($event['category'] ?? ''))) {
                $rows[$campusId]['octe']++;
            }
        }

        foreach ($this->countRowsByCampus($schoolReports) as $campusId => $count) {
            if (isset($rows[$campusId])) {
                $rows[$campusId]['octs'] = $count;
            }
        }

        foreach ($this->countRowsByCampus($ojtReports) as $campusId => $count) {
            if (isset($rows[$campusId])) {
                $rows[$campusId]['ocfo'] = $count;
            }
        }

        foreach ($this->countRowsByCampus($bannerReports) as $campusId => $count) {
            if (isset($rows[$campusId])) {
                $rows[$campusId]['ocfs'] = $count;
            }
        }

        foreach ($rows as &$row) {
            foreach ($targets as $key => $target) {
                $row[$key . '_target'] = $target;
                $row[$key . '_missed'] = (int) $row[$key] < $target;
            }
            $row['target_met'] = ! $row['octh_missed']
                && ! $row['octe_missed']
                && ! $row['octs_missed']
                && ! $row['ocfo_missed']
                && ! $row['ocfs_missed'];
        }
        unset($row);

        usort($rows, static fn (array $left, array $right): int => strcmp((string) $left['campus'], (string) $right['campus']));

        $number = 1;
        foreach ($rows as &$row) {
            $row['no'] = $number++;
        }
        unset($row);

        return array_values($rows);
    }

    private function specialStrategyTargets(): array
    {
        return [
            'octh' => 2,
            'octe' => 2,
            'octs' => 60,
            'ocfo' => 5,
            'ocfs' => 5,
        ];
    }

    private function countRowsByCampus(array $rows): array
    {
        $counts = [];

        foreach ($rows as $row) {
            $campusId = (int) ($row['campus_id'] ?? 0);
            if ($campusId <= 0) {
                continue;
            }

            $counts[$campusId] = ($counts[$campusId] ?? 0) + 1;
        }

        return $counts;
    }

    private function specialStrategyExcelHtml(array $rows, \DateTimeImmutable $period, string $activePmbPeriod = ''): string
    {
        $columns = [
            'octh' => 'OCTH',
            'octe' => 'OCTE',
            'octs' => 'OCTS',
            'ocfo' => 'OCFO',
            'ocfs' => 'OCFS',
        ];
        $border = 'border:1px solid #000000;';
        $center = 'text-align:center;vertical-align:middle;';
        $headerStyle = $border . $center . 'font-weight:bold;background:#ffffff;';
        $numberStyle = $border . $center;
        $campusStyle = $border . 'vertical-align:middle;';
        $missedStyle = $border . $center . 'background:#f8cbd2;color:#9f1239;';

        $html = [
            '<!doctype html>',
            '<html>',
            '<head>',
            '<meta charset="UTF-8">',
            '<style>',
            'table{border-collapse:collapse;font-family:Arial,Helvetica,sans-serif;font-size:11pt;}',
            'td,th{padding:4px 6px;}',
            '.title{font-weight:bold;font-size:14pt;text-align:center;}',
            '.subtitle{font-weight:bold;font-size:12pt;text-align:center;}',
            '.period{font-weight:bold;font-size:12pt;text-align:center;}',
            '</style>',
            '</head>',
            '<body>',
            '<table>',
            '<colgroup>',
            '<col style="width:40px;">',
            '<col style="width:300px;">',
            '<col style="width:70px;">',
            '<col style="width:70px;">',
            '<col style="width:70px;">',
            '<col style="width:70px;">',
            '<col style="width:70px;">',
            '</colgroup>',
            '<tr><td colspan="7" class="title">Laporan 5 Strategi DMER (MARKOM)</td></tr>',
            '<tr><td colspan="7" class="subtitle">OCTH - OCTE - OCTS - OCFO - OCFS</td></tr>',
            '<tr><td colspan="7" class="period">' . esc($period->format('M-y')) . '</td></tr>',
            '<tr><td colspan="7">&nbsp;</td></tr>',
            '<tr>',
            '<th style="' . $headerStyle . '">No</th>',
            '<th style="' . $headerStyle . 'text-align:left;">Nama Kampus</th>',
        ];

        foreach ($columns as $label) {
            $html[] = '<th style="' . $headerStyle . '">' . esc($label) . '</th>';
        }

        $html[] = '</tr>';

        foreach ($rows as $row) {
            $html[] = '<tr>';
            $html[] = '<td style="' . $numberStyle . '">' . esc((string) ($row['no'] ?? '')) . '</td>';
            $html[] = '<td style="' . $campusStyle . '">' . esc((string) ($row['campus'] ?? '')) . '</td>';

            foreach (array_keys($columns) as $key) {
                $style = ! empty($row[$key . '_missed']) ? $missedStyle : $numberStyle;
                $html[] = '<td style="' . $style . '">' . esc((string) ((int) ($row[$key] ?? 0))) . '</td>';
            }

            $html[] = '</tr>';
        }

        if ($rows === []) {
            $html[] = '<tr><td colspan="7" style="' . $border . '">Belum ada data kampus untuk laporan ini.</td></tr>';
        }

        $html[] = '<tr><td colspan="7">&nbsp;</td></tr>';
        $html[] = '<tr>';
        $html[] = '<td style="background:#ff0000;border:1px solid #ff0000;">&nbsp;</td>';
        $html[] = '<td colspan="6">Belum Tercapai</td>';
        $html[] = '</tr>';
        $html[] = '<tr><td colspan="7">&nbsp;</td></tr>';
        $html[] = '<tr><td colspan="7">Target bulanan: OCTH 2, OCTE 2, OCTS 60, OCFO 5, OCFS 5.</td></tr>';
        $html[] = '<tr><td colspan="7">OCTH = One Campus Two Hangout/Open House; OCTE = One Campus Two Event; OCTS = One Campus Sixty School; OCFO = One Campus Five OJT; OCFS = One Campus Five Spanduk.</td></tr>';
        if ($activePmbPeriod !== '') {
            $html[] = '<tr><td colspan="7">Keterangan: OCTS dihitung berdasarkan klaster PMB aktif (' . esc($activePmbPeriod) . '); OCFO dihitung berdasarkan masa aktif periode bulan OJT Magang pada ' . esc($period->format('M Y')) . '; OCFS dihitung berdasarkan bulan pemasangan spanduk (' . esc($period->format('M Y')) . ').</td></tr>';
        }
        $html[] = '</table>';
        $html[] = '</body></html>';

        return implode('', $html);
    }

    private function shortMonthLabels(): array
    {
        return [
            '01' => 'Jan',
            '02' => 'Feb',
            '03' => 'Mar',
            '04' => 'Apr',
            '05' => 'Mei',
            '06' => 'Jun',
            '07' => 'Jul',
            '08' => 'Agu',
            '09' => 'Sep',
            '10' => 'Okt',
            '11' => 'Nov',
            '12' => 'Des',
        ];
    }

    private function filterEventsByCampus(array $events, ?int $campusId): array
    {
        if ($campusId === null) {
            return $events;
        }

        return array_values(array_filter($events, static fn (array $event): bool => (int) ($event['campus_id'] ?? 0) === $campusId));
    }

    private function filterEventsByMonth(array $events, string $month): array
    {
        if ($month === '') {
            return $events;
        }

        return array_values(array_filter($events, static fn (array $event): bool => substr((string) ($event['date'] ?? ''), 5, 2) === $month));
    }

    private function filterEventsByYear(array $events, string $year): array
    {
        if ($year === '') {
            return $events;
        }

        return array_values(array_filter($events, static fn (array $event): bool => substr((string) ($event['date'] ?? ''), 0, 4) === $year));
    }

    private function selectedAnalyticsYear(): string
    {
        $year = trim((string) $this->request->getGet('year'));

        if (preg_match('/^\d{4}$/', $year) === 1) {
            return $year;
        }

        $month = trim((string) $this->request->getGet('month'));
        if (preg_match('/^(\d{4})-\d{2}$/', $month, $matches) === 1) {
            return $matches[1];
        }

        $date = trim((string) $this->request->getGet('date'));
        if (preg_match('/^(\d{4})-\d{2}-\d{2}$/', $date, $matches) === 1) {
            return $matches[1];
        }

        return '';
    }

    private function selectedSpecialAnalyticsPeriodType(): string
    {
        $periodType = strtolower(trim((string) $this->request->getGet('period_type')));

        return in_array($periodType, ['year', 'month'], true) ? $periodType : 'year';
    }

    private function selectedAnalyticsMonth(): string
    {
        $month = trim((string) $this->request->getGet('month'));

        if (preg_match('/^\d{2}$/', $month) === 1 && (int) $month >= 1 && (int) $month <= 12) {
            return $month;
        }

        if (preg_match('/^\d{4}-\d{2}$/', $month) === 1) {
            return substr($month, 5, 2);
        }

        $date = trim((string) $this->request->getGet('date'));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            return substr($date, 5, 2);
        }

        return '';
    }

    private function analyticsYears(array $events, array $schoolReports, array $ojtReports, array $bannerReports): array
    {
        $years = [];

        foreach ($events as $event) {
            $year = substr((string) ($event['date'] ?? ''), 0, 4);
            if (preg_match('/^\d{4}$/', $year) === 1) {
                $years[$year] = $year;
            }
        }

        foreach ([
            [$schoolReports, 'created_at'],
            [$ojtReports, 'created_at'],
            [$bannerReports, 'installed_at'],
        ] as [$rows, $field]) {
            foreach ($rows as $row) {
                $year = substr((string) ($row[$field] ?? $row['created_at'] ?? ''), 0, 4);
                if (preg_match('/^\d{4}$/', $year) === 1) {
                    $years[$year] = $year;
                }
            }
        }

        rsort($years, SORT_STRING);

        return array_values($years);
    }

    private function analyticsPeriodLabel(string $year, string $month): string
    {
        if ($year === '' && $month === '') {
            return 'Semua periode';
        }

        if ($year !== '' && $month !== '') {
            return $this->analyticsMonthLabel($month, $year);
        }

        if ($year !== '') {
            return 'Tahun ' . $year;
        }

        return $this->analyticsMonthLabel($month);
    }

    private function analyticsMonthLabel(string $month, ?string $year = null): string
    {
        $date = new \DateTimeImmutable(($year ?: '2026') . '-' . $month . '-01');

        $label = $this->monthLabel($date);

        return $year === null ? trim((string) preg_replace('/\s+\d{4}$/', '', $label)) : $label;
    }

    private function formatOjtPeriod(\DateTimeImmutable $startDate, \DateTimeImmutable $endDate): string
    {
        $startLabel = $this->monthLabel($startDate);
        $endLabel = $this->monthLabel($endDate);

        return $startLabel === $endLabel ? $startLabel : $startLabel . ' - ' . $endLabel;
    }

    private function analyticsEventDistribution(array $events, array $categoryOptions): array
    {
        $groups = [
            'two_event' => [
                'label' => 'One Campus Two Event',
                'description' => 'Kategori event pemenuhan OCTE, tidak termasuk Openhouse dan Aplikasi PMB.',
                'count' => 0,
                'percent' => 0,
                'target' => 2,
                'target_label' => 'Target 2 event/bulan',
                'categories' => [],
                'tone' => 'blue',
            ],
            'hangout' => [
                'label' => 'One Campus Two Hangout',
                'description' => 'Khusus data Hangout/Open House.',
                'count' => 0,
                'percent' => 0,
                'target' => 2,
                'target_label' => 'Target 2 hangout/bulan',
                'categories' => [],
                'tone' => 'green',
            ],
        ];

        foreach ($categoryOptions as $categoryOption) {
            $category = (string) ($categoryOption['name'] ?? '');
            if ($category === '') {
                continue;
            }

            if ($this->isOpenhouseCategory($category)) {
                $groups['hangout']['categories'][$category] = 0;
            } elseif ($this->isOneCampusTwoEventCategory($category)) {
                $groups['two_event']['categories'][$category] = 0;
            }
        }

        foreach ($events as $event) {
            $category = (string) ($event['category'] ?? 'Tanpa kategori');
            if ($this->isOpenhouseCategory($category)) {
                $groupKey = 'hangout';
            } elseif ($this->isOneCampusTwoEventCategory($category)) {
                $groupKey = 'two_event';
            } else {
                continue;
            }

            $groups[$groupKey]['count']++;
            $groups[$groupKey]['categories'][$category] = ($groups[$groupKey]['categories'][$category] ?? 0) + 1;
        }

        $total = max(1, array_sum(array_map(static fn (array $group): int => (int) $group['count'], $groups)));
        foreach ($groups as $key => $group) {
            $max = max(1, max($group['categories'] ?: [0]));
            ksort($group['categories']);
            $categories = [];

            foreach ($group['categories'] as $name => $count) {
                $categories[] = [
                    'name' => $name,
                    'count' => $count,
                    'percent' => (int) round(($count / $max) * 100),
                ];
            }

            $groups[$key]['percent'] = (int) round(($group['count'] / $total) * 100);
            $groups[$key]['target_met'] = (int) $group['count'] >= (int) $group['target'];
            $groups[$key]['categories'] = $categories;
        }

        return array_values($groups);
    }

    private function isOpenhouseCategory(string $category): bool
    {
        $normalized = strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $category));

        return str_contains($normalized, 'openhouse') || str_contains($normalized, 'hangout');
    }

    private function isOneCampusTwoEventCategory(string $category): bool
    {
        return ! $this->isOpenhouseCategory($category) && ! $this->isAplikasiPmbCategory($category);
    }

    private function isOneCampusFulfillmentCategory(string $category): bool
    {
        return $this->isOpenhouseCategory($category) || $this->isOneCampusTwoEventCategory($category);
    }

    private function isAplikasiPmbCategory(string $category): bool
    {
        $normalized = strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $category));

        return str_contains($normalized, 'aplikasipmb');
    }

    private function filterOneCampusAnalyticsRows(array $rows, ?int $campusId, string $year, string $month, string $dateField): array
    {
        return array_values(array_filter($rows, static function (array $row) use ($campusId, $year, $month, $dateField): bool {
            if ($campusId !== null && (int) ($row['campus_id'] ?? 0) !== $campusId) {
                return false;
            }

            $date = (string) ($row[$dateField] ?? $row['created_at'] ?? '');
            if ($year !== '' && substr($date, 0, 4) !== $year) {
                return false;
            }

            if ($month === '') {
                return true;
            }

            return substr($date, 5, 2) === $month;
        }));
    }

    private function filterOjtReportsActiveInPeriod(array $rows, ?int $campusId, string $year, string $month): array
    {
        return array_values(array_filter($rows, function (array $row) use ($campusId, $year, $month): bool {
            if ($campusId !== null && (int) ($row['campus_id'] ?? 0) !== $campusId) {
                return false;
            }

            if ($year === '' && $month === '') {
                return true;
            }

            [$startMonth, $endMonth] = $this->resolveOjtMonthRange($row, $year !== '' ? $year . '-' . ($month !== '' ? $month : '01') : date('Y-m'));
            if ($startMonth === '' || $endMonth === '') {
                return false;
            }

            if ($year !== '' && $month !== '') {
                $targetMonth = $year . '-' . $month;
                return $startMonth <= $targetMonth && $endMonth >= $targetMonth;
            }

            if ($year !== '') {
                return substr($startMonth, 0, 4) <= $year && substr($endMonth, 0, 4) >= $year;
            }

            // Hanya bulan tanpa tahun
            $mNum = (int) $month;
            $sM = (int) substr($startMonth, 5, 2);
            $eM = (int) substr($endMonth, 5, 2);
            if ($sM <= $eM) {
                return $mNum >= $sM && $mNum <= $eM;
            }

            return $mNum >= $sM || $mNum <= $eM;
        }));
    }

    private function filterOjtReportsActiveInMonth(array $rows, string $year, string $month): array
    {
        return $this->filterOjtReportsActiveInPeriod($rows, null, $year, $month);
    }

    private function isOjtReportActiveInMonth(array $row, string $targetMonth): bool
    {
        [$startMonth, $endMonth] = $this->resolveOjtMonthRange($row, $targetMonth);
        if ($startMonth === '' || $endMonth === '') {
            return false;
        }

        return $startMonth <= $targetMonth && $endMonth >= $targetMonth;
    }

    private function resolveOjtMonthRange(array $row, string $fallbackTargetMonth): array
    {
        $startMonth = $this->monthKeyFromDate((string) ($row['ojt_start_month'] ?? ''));
        $endMonth = $this->monthKeyFromDate((string) ($row['ojt_end_month'] ?? ''));

        if ($startMonth === '' || $endMonth === '') {
            [$legacyStart, $legacyEnd] = $this->legacyOjtPeriodMonthRange(
                (string) ($row['ojt_period'] ?? ''),
                (string) ($row['created_at'] ?? ''),
                $fallbackTargetMonth
            );
            if ($startMonth === '') {
                $startMonth = $legacyStart;
            }
            if ($endMonth === '') {
                $endMonth = $legacyEnd;
            }
        }

        if ($startMonth !== '' && $endMonth === '') {
            $endMonth = $startMonth;
        } elseif ($endMonth !== '' && $startMonth === '') {
            $startMonth = $endMonth;
        }

        return [$startMonth, $endMonth];
    }

    private function monthKeyFromDate(string $date): string
    {
        if (preg_match('/^(\d{4})-(\d{2})/', trim($date), $matches) === 1 && (int) $matches[1] >= 2000) {
            return $matches[1] . '-' . $matches[2];
        }

        return '';
    }

    private function legacyOjtPeriodMonthRange(string $period, string $createdAt, string $targetMonth): array
    {
        $period = trim($period);
        if ($period === '') {
            return ['', ''];
        }

        // 1. Cek format YYYY-MM-DD atau YYYY-MM
        if (preg_match_all('/\b(20\d{2})-(\d{2})(?:-\d{2})?\b/', $period, $isoMatches, PREG_SET_ORDER) > 0) {
            $first = $isoMatches[0];
            $last = $isoMatches[count($isoMatches) - 1];
            return [
                sprintf('%04d-%02d', (int) $first[1], (int) $first[2]),
                sprintf('%04d-%02d', (int) $last[1], (int) $last[2]),
            ];
        }

        // 2. Cek format DD/MM/YYYY atau DD-MM-YYYY
        if (preg_match_all('/\b\d{1,2}[\/\-](\d{1,2})[\/\-](20\d{2})\b/', $period, $dmyMatches, PREG_SET_ORDER) > 0) {
            $first = $dmyMatches[0];
            $last = $dmyMatches[count($dmyMatches) - 1];
            return [
                sprintf('%04d-%02d', (int) $first[2], (int) $first[1]),
                sprintf('%04d-%02d', (int) $last[2], (int) $last[1]),
            ];
        }

        $monthNames = [
            'januari' => 1,
            'jan' => 1,
            'februari' => 2,
            'feb' => 2,
            'maret' => 3,
            'mar' => 3,
            'april' => 4,
            'apr' => 4,
            'mei' => 5,
            'may' => 5,
            'juni' => 6,
            'jun' => 6,
            'juli' => 7,
            'jul' => 7,
            'agustus' => 8,
            'agu' => 8,
            'ags' => 8,
            'aug' => 8,
            'september' => 9,
            'sep' => 9,
            'oktober' => 10,
            'okt' => 10,
            'oct' => 10,
            'november' => 11,
            'nov' => 11,
            'desember' => 12,
            'des' => 12,
            'dec' => 12,
        ];
        $pattern = '/\b(' . implode('|', array_map('preg_quote', array_keys($monthNames))) . ')\b(?:\s+(\d{4}))?/i';

        if (preg_match_all($pattern, $period, $matches, PREG_SET_ORDER) === 0) {
            return ['', ''];
        }

        $fallbackYear = '';
        if (preg_match_all('/\b(\d{4})\b/', $period, $yearMatches) > 0) {
            $fallbackYear = (string) end($yearMatches[1]);
        }
        if ($fallbackYear === '') {
            $fallbackYear = substr($createdAt, 0, 4) ?: substr($targetMonth, 0, 4);
        }

        $first = $matches[0];
        $last = $matches[count($matches) - 1];
        $startMonthNum = $monthNames[strtolower($first[1])] ?? 0;
        $endMonthNum = $monthNames[strtolower($last[1])] ?? 0;
        $startYear = (string) ($first[2] ?? '');
        $endYear = (string) ($last[2] ?? '') ?: $fallbackYear;

        if ($startYear === '') {
            $startYear = ($startMonthNum > $endMonthNum && (int) $endYear > 2000)
                ? (string) ((int) $endYear - 1)
                : $endYear;
        }

        $startMonth = sprintf('%04d-%02d', (int) $startYear, $startMonthNum);
        $endMonth = sprintf('%04d-%02d', (int) $endYear, $endMonthNum);

        return [$startMonth, $endMonth];
    }

    private function analyticsOneCampusSections(array $schoolReports, array $ojtReports, array $bannerReports): array
    {
        return [
            [
                'label' => 'One Campus Sixty School',
                'count' => count($schoolReports),
                'meta' => array_sum(array_map(static fn (array $row): int => (int) ($row['pmb_count'] ?? 0), $schoolReports)) . ' PMB',
                'rows' => array_map(static fn (array $row): array => [
                    'title' => (string) ($row['school_name'] ?? '-'),
                    'detail' => trim((string) (($row['teacher_name'] ?? '-') . ' - ' . ($row['position'] ?? '-')), ' -'),
                    'campus' => (string) ($row['campus_name'] ?? 'Tanpa kampus'),
                    'date' => (string) ($row['created_at'] ?? ''),
                ], array_slice($schoolReports, 0, 5)),
                'empty' => 'Belum ada data school pada filter ini.',
            ],
            [
                'label' => 'One Campus Five OJT',
                'count' => count($ojtReports),
                'meta' => count($ojtReports) . ' peserta OJT',
                'rows' => array_map(static fn (array $row): array => [
                    'title' => (string) ($row['student_name'] ?? '-'),
                    'detail' => trim((string) (($row['origin_school'] ?? '-') . ' - ' . ($row['ojt_period'] ?? '-')), ' -'),
                    'campus' => (string) ($row['campus_name'] ?? 'Tanpa kampus'),
                    'date' => (string) ($row['created_at'] ?? ''),
                ], array_slice($ojtReports, 0, 5)),
                'empty' => 'Belum ada data OJT pada filter ini.',
            ],
            [
                'label' => 'One Campus Five Spanduk',
                'count' => count($bannerReports),
                'meta' => count($bannerReports) . ' titik spanduk',
                'rows' => array_map(static fn (array $row): array => [
                    'title' => (string) ($row['location'] ?? '-'),
                    'detail' => (string) ($row['theme'] ?? '-'),
                    'campus' => (string) ($row['campus_name'] ?? 'Tanpa kampus'),
                    'date' => (string) ($row['installed_at'] ?? $row['created_at'] ?? ''),
                ], array_slice($bannerReports, 0, 5)),
                'empty' => 'Belum ada data spanduk pada filter ini.',
            ],
        ];
    }

    private function analyticsCrmSummary(array $crmRows): array
    {
        $summary = [
            'total' => 0,
            'fresh' => 0,
            'stage2_responded' => 0,
            'stage2_no_response' => 0,
            'rejected' => 0,
            'closing' => 0,
            'score' => 0,
            'tone' => 'red',
        ];

        foreach ($crmRows as $row) {
            foreach (['total', 'fresh', 'stage2_responded', 'stage2_no_response', 'rejected', 'closing'] as $key) {
                $summary[$key] += (int) ($row[$key] ?? 0);
            }
        }

        if ($summary['total'] > 0) {
            $weighted = ($summary['closing'] * 100)
                + ($summary['stage2_responded'] * 55)
                + ($summary['stage2_no_response'] * 20)
                + ($summary['rejected'] * 5);
            $summary['score'] = (int) round($weighted / $summary['total']);
        }

        $summary['tone'] = $summary['score'] >= 70 ? 'green' : ($summary['score'] >= 40 ? 'amber' : 'red');

        return $summary;
    }

    private function analyticsCrmRows(array $crmRows): array
    {
        $rows = array_values(array_filter($crmRows, static fn (array $row): bool => (int) ($row['total'] ?? 0) > 0));

        usort($rows, static function (array $left, array $right): int {
            return ((int) ($right['total'] ?? 0) <=> (int) ($left['total'] ?? 0))
                ?: ((int) ($right['score'] ?? 0) <=> (int) ($left['score'] ?? 0))
                ?: strcmp((string) ($left['title'] ?? ''), (string) ($right['title'] ?? ''));
        });

        return $rows;
    }

    private function categories(array $events): array
    {
        $counts = [];
        foreach ($events as $event) {
            $counts[$event['category']] = ($counts[$event['category']] ?? 0) + 1;
        }

        foreach ((new EventCategoryModel())->orderBy('name', 'ASC')->findAll() as $category) {
            $counts[$category['name']] = $counts[$category['name']] ?? 0;
        }

        $max = max(1, max($counts ?: [0]));
        $categories = [];
        ksort($counts);

        foreach ($counts as $name => $count) {
            $categories[] = [
                'name' => $name,
                'count' => $count,
                'percent' => (int) round(($count / $max) * 100),
            ];
        }

        return $categories;
    }

    private function activities(array $events, array $reports): array
    {
        $activities = [];
        foreach (array_slice($events, 0, 2) as $event) {
            $activities[] = ['title' => 'Event ' . $event['status'], 'meta' => $event['id'] . ' oleh ' . $event['created_by'], 'time' => $event['time']];
        }
        foreach (array_slice($reports, 0, 1) as $report) {
            $activities[] = ['title' => 'Laporan ' . $report['realization_status'], 'meta' => $report['id'], 'time' => date('H:i')];
        }

        return $activities;
    }

    private function nextCode(string $prefix, string $table): string
    {
        $reserved = [];

        return $this->nextAvailableCode($prefix, $table, $reserved);
    }

    private function nextAvailableCode(string $prefix, string $table, array &$reservedCodes): string
    {
        $rows = db_connect()
            ->table($table)
            ->select('code')
            ->like('code', $prefix . '-', 'after')
            ->get()
            ->getResultArray();
        $max = 900;

        foreach ($rows as $row) {
            $code = strtoupper((string) ($row['code'] ?? ''));
            $reservedCodes[$code] = true;
            if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+)$/i', $code, $matches) === 1) {
                $max = max($max, (int) $matches[1]);
            }
        }

        foreach (array_keys($reservedCodes) as $code) {
            if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+)$/i', (string) $code, $matches) === 1) {
                $max = max($max, (int) $matches[1]);
            }
        }

        do {
            $max++;
            $code = $prefix . '-' . str_pad((string) $max, 3, '0', STR_PAD_LEFT);
        } while (isset($reservedCodes[strtoupper($code)]));

        $reservedCodes[strtoupper($code)] = true;

        return $code;
    }

    private function notifyAdmins(string $message): void
    {
        $admins = (new UserModel())->where('role', 'Admin Sistem')->findAll();
        $notificationModel = new NotificationModel();

        foreach ($admins as $admin) {
            $notificationModel->insert([
                'user_id' => $admin['id'],
                'type' => 'approval',
                'message' => $message,
            ]);
        }
    }

    private function sendUserActivationEmail(string $recipient, string $name): bool
    {
        if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $config = [
            'protocol' => env('email.protocol', 'mail'),
            'SMTPHost' => env('email.SMTPHost', ''),
            'SMTPUser' => env('email.SMTPUser', ''),
            'SMTPPass' => env('email.SMTPPass', ''),
            'SMTPPort' => (int) env('email.SMTPPort', 25),
            'SMTPCrypto' => env('email.SMTPCrypto', 'tls'),
            'mailType' => env('email.mailType', 'text'),
            'charset' => 'UTF-8',
            'newline' => "\r\n",
            'CRLF' => "\r\n",
        ];

        $email = service('email', $config, false);
        $email->setFrom(env('email.fromEmail', 'noreply@eventhub.local'), env('email.fromName', 'EventHub'));
        $email->setTo($recipient);
        $email->setSubject('Akun EventHub Anda telah aktif');
        $email->setMessage(implode("\n\n", [
            'Halo ' . $name . ',',
            'Akun EventHub Anda telah disetujui oleh Admin Sistem dan sekarang sudah aktif.',
            'Silakan login melalui: ' . site_url('login'),
            'Jika Anda tidak merasa mendaftar akun ini, abaikan email ini atau hubungi Admin Sistem.',
        ]));

        try {
            return $email->send(false);
        } catch (\Throwable $error) {
            log_message('error', 'Gagal mengirim email aktivasi user: ' . $error->getMessage());

            return false;
        }
    }

    private function notifyOneCampusSchoolRegistered(array $schoolData, string $submitterName, int $currentUserId): void
    {
        $schoolName = (string) ($schoolData['school_name'] ?? 'Sekolah');
        $city = (string) ($schoolData['city'] ?? '');
        $pmbPeriod = (string) ($schoolData['pmb_period'] ?? '');

        $locationPart = $city !== '' ? ' (' . $city . ')' : '';
        $message = 'Upload Dokumen MoU Sixty School: ' . $schoolName . $locationPart . ' [' . $pmbPeriod . '] oleh ' . $submitterName . '.';
        if (mb_strlen($message) > 250) {
            $message = mb_substr($message, 0, 247) . '...';
        }

        $recipientIds = [1];
        if ($currentUserId > 0) {
            $recipientIds[] = $currentUserId;
        }

        $adminUsers = (new UserModel())
            ->whereIn('role', ['Admin Sistem', 'Super Admin', 'DMER', 'Admin'])
            ->findAll();

        foreach ($adminUsers as $admin) {
            $recipientIds[] = (int) $admin['id'];
        }

        $recipientIds = array_values(array_unique(array_filter($recipientIds, fn (int $id): bool => $id > 0)));

        $notificationModel = new NotificationModel();
        foreach ($recipientIds as $uid) {
            $notificationModel->insert([
                'user_id' => $uid,
                'type' => 'sixty-school',
                'message' => $message,
                'read_at' => null,
            ]);
        }
    }

    private function sendOneCampusSchoolNotificationEmail(array $schoolData, string $campusName, string $submitterName, string $submitterEmail, bool $isRevision = false): bool
    {
        $recipients = ['syaifur.syl@bsi.ac.id', 'markom851@bsi.ac.id'];
        $recipientsLabel = implode(', ', $recipients);
        $schoolName = (string) ($schoolData['school_name'] ?? '-');
        $city = (string) ($schoolData['city'] ?? '-');
        $npsn = (string) ($schoolData['npsn'] ?? '-');
        $schoolType = (string) ($schoolData['school_type'] ?? '-');
        $schoolStatus = (string) ($schoolData['school_status'] ?? '-');
        $pmbPeriod = (string) ($schoolData['pmb_period'] ?? '-');
        $headmaster = (string) ($schoolData['headmaster_name'] ?? '-');
        $schoolPhone = (string) ($schoolData['school_phone'] ?? '-');
        $schoolEmail = (string) ($schoolData['school_email'] ?? '-');
        $contactName = (string) ($schoolData['contact_name'] ?? '-');
        $contactPhone = (string) ($schoolData['contact_phone'] ?? '-');
        $contactEmail = (string) ($schoolData['contact_email'] ?? '-');
        $pmbCount = (int) ($schoolData['pmb_count'] ?? 0);
        $bjsStatus = (string) ($schoolData['bjs_status'] ?? '-');
        $bjsNotes = trim((string) ($schoolData['bjs_notes'] ?? ''));
        $mouFile = trim((string) ($schoolData['mou_file'] ?? ''));
        $mouDriveLink = trim((string) ($schoolData['mou_drive_link'] ?? ''));
        $mouStatusText = $mouFile !== '' ? 'File PDF MoU Terunggah' : ($mouDriveLink !== '' ? 'Link Google Drive MoU Tersedia' : 'Dokumen MoU');
        $notes = (string) ($schoolData['notes'] ?? '-');
        $detailUrl = site_url('one-campus/schools?pmb_period=' . urlencode($pmbPeriod) . '&mou_filter=' . ($isRevision ? 'revised' : 'uploaded'));
        $now = date('d F Y, H:i') . ' WIB';

        $subject = $isRevision
            ? '[One Campus Sixty School] Revisi MoU Selesai (Siap Verifikasi Ulang): ' . $schoolName . ' (' . $city . ')'
            : '[One Campus Sixty School] Upload Dokumen MoU Baru: ' . $schoolName . ' (' . $city . ')';
        $hdrGradient = $isRevision
            ? 'linear-gradient(135deg, #1d4ed8 0%, #0284c7 100%)'
            : 'linear-gradient(135deg, #0d9488 0%, #0284c7 100%)';
        $hdrTitle = $isRevision
            ? 'Notifikasi Revisi MoU Selesai — Sixty School'
            : 'Notifikasi Upload Dokumen MoU — Sixty School';
        $hdrSubtitle = $isRevision
            ? 'Pengunggah telah menyelesaikan revisi data / dokumen MoU dan siap diverifikasi ulang.'
            : 'Dokumen MoU sekolah mitra baru saja diunggah ke sistem EventHub.';
        $introActionText = $isRevision
            ? 'Terdapat <strong>revisi dokumen / data sekolah yang telah selesai diperbaiki</strong> pada program <strong>One Campus Sixty School</strong> (status: <strong>Sudah Direvisi</strong>) oleh'
            : 'Terdapat <strong>upload dokumen MoU</strong> pada program <strong>One Campus Sixty School</strong> oleh';
        $ctaLabel = $isRevision
            ? 'Lihat Daftar Siap Verifikasi Ulang di EventHub &rarr;'
            : 'Lihat Daftar Dokumen MoU di EventHub &rarr;';

        $htmlMessage = '
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>' . htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') . '</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; background-color: #f1f5f9; color: #1e293b; margin: 0; padding: 24px; }
        .email-card { max-width: 620px; margin: 0 auto; background: #ffffff; border-radius: 14px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.06); border: 1px solid #e2e8f0; }
        .email-hdr { background: ' . $hdrGradient . '; color: #ffffff; padding: 26px 28px; }
        .email-hdr h1 { margin: 0; font-size: 20px; font-weight: 700; }
        .email-hdr p { margin: 6px 0 0; font-size: 13px; opacity: 0.9; }
        .email-body { padding: 24px 28px; }
        .badge { display: inline-block; padding: 3px 8px; border-radius: 6px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .badge-cyan { background: #e0f2fe; color: #0284c7; }
        .badge-green { background: #dcfce7; color: #15803d; }
        .table-data { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 13px; }
        .table-data th, .table-data td { padding: 9px 12px; border-bottom: 1px solid #f1f5f9; text-align: left; vertical-align: top; }
        .table-data th { width: 34%; color: #64748b; font-weight: 600; background: #f8fafc; }
        .table-data td { color: #0f172a; font-weight: 500; }
        .sec-title { font-size: 13px; font-weight: 700; color: #0d9488; text-transform: uppercase; letter-spacing: 0.5px; margin: 20px 0 6px; border-left: 3px solid #0d9488; padding-left: 8px; }
        .btn-link { display: inline-block; background: #0d9488; color: #ffffff !important; text-decoration: none; padding: 11px 22px; border-radius: 8px; font-weight: 600; font-size: 13px; margin-top: 22px; }
        .email-ftr { background: #f8fafc; padding: 16px 28px; font-size: 12px; color: #64748b; text-align: center; border-top: 1px solid #e2e8f0; }
    </style>
</head>
<body>
    <div class="email-card">
        <div class="email-hdr">
            <h1>' . $hdrTitle . '</h1>
            <p>' . $hdrSubtitle . '</p>
        </div>
        <div class="email-body">
            <p style="margin-top:0; font-size: 13.5px; line-height: 1.55;">
                Halo Tim Marketing Komunikasi (Markom) &amp; Admin,<br>
                ' . $introActionText . ' <strong>' . htmlspecialchars($submitterName, ENT_QUOTES, 'UTF-8') . '</strong> (' . htmlspecialchars($submitterEmail, ENT_QUOTES, 'UTF-8') . ').
            </p>

            <div class="sec-title">Informasi Sekolah &amp; Dokumen MoU</div>
            <table class="table-data">
                <tr><th>Nama Sekolah</th><td><strong>' . htmlspecialchars($schoolName, ENT_QUOTES, 'UTF-8') . '</strong></td></tr>
                <tr><th>NPSN</th><td>' . htmlspecialchars($npsn, ENT_QUOTES, 'UTF-8') . '</td></tr>
                <tr><th>Kota / Kabupaten</th><td>' . htmlspecialchars($city, ENT_QUOTES, 'UTF-8') . '</td></tr>
                <tr><th>Bentuk / Status</th><td>' . htmlspecialchars($schoolType . ' (' . $schoolStatus . ')', ENT_QUOTES, 'UTF-8') . '</td></tr>
                <tr><th>Status Dokumen MoU</th><td><span class="badge badge-green">' . htmlspecialchars($mouStatusText, ENT_QUOTES, 'UTF-8') . '</span></td></tr>' .
                ($mouDriveLink !== '' ? '<tr><th>Link Google Drive MoU</th><td><a href="' . htmlspecialchars($mouDriveLink, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($mouDriveLink, ENT_QUOTES, 'UTF-8') . '</a></td></tr>' : '') . '
                <tr><th>Kepala Sekolah</th><td>' . htmlspecialchars($headmaster, ENT_QUOTES, 'UTF-8') . '</td></tr>
                <tr><th>Kontak Sekolah</th><td>' . htmlspecialchars($schoolPhone . ' / ' . $schoolEmail, ENT_QUOTES, 'UTF-8') . '</td></tr>
            </table>

            <div class="sec-title">Detail Kampus &amp; Program PMB</div>
            <table class="table-data">
                <tr><th>Kampus Pengusul</th><td>' . htmlspecialchars($campusName, ENT_QUOTES, 'UTF-8') . '</td></tr>
                <tr><th>Periode PMB</th><td><span class="badge badge-cyan">' . htmlspecialchars($pmbPeriod, ENT_QUOTES, 'UTF-8') . '</span></td></tr>
                <tr><th>Status BJS</th><td><span class="badge badge-green">' . htmlspecialchars($bjsStatus, ENT_QUOTES, 'UTF-8') . '</span></td></tr>' .
                ($bjsNotes !== '' ? '<tr><th>Catatan Revisi Sebelumnya</th><td>' . nl2br(htmlspecialchars($bjsNotes, ENT_QUOTES, 'UTF-8')) . '</td></tr>' : '') . '
                <tr><th>Target / Perolehan Mhs</th><td>' . $pmbCount . ' Mahasiswa</td></tr>
                <tr><th>PIC / Kontak Guru</th><td>' . htmlspecialchars($contactName, ENT_QUOTES, 'UTF-8') . ' (' . htmlspecialchars($contactPhone . ' / ' . $contactEmail, ENT_QUOTES, 'UTF-8') . ')</td></tr>
                <tr><th>Catatan</th><td>' . nl2br(htmlspecialchars($notes, ENT_QUOTES, 'UTF-8')) . '</td></tr>
                <tr><th>' . ($isRevision ? 'Waktu Kirim Revisi' : 'Waktu Upload MoU') . '</th><td>' . $now . '</td></tr>
            </table>

            <div style="text-align: center;">
                <a href="' . $detailUrl . '" class="btn-link">' . $ctaLabel . '</a>
            </div>
        </div>
        <div class="email-ftr">
            &copy; ' . date('Y') . ' EventHub &bull; Markom Universitas Bina Sarana Informatika.<br>
            Pemberitahuan otomatis ini dikirim ke ' . htmlspecialchars($recipientsLabel, ENT_QUOTES, 'UTF-8') . '.
        </div>
    </div>
</body>
</html>';

        $plainTextMessage = implode("\n", array_filter([
            $isRevision ? 'NOTIFIKASI REVISI MOU SELESAI (SIAP VERIFIKASI ULANG) - ONE CAMPUS SIXTY SCHOOL' : 'NOTIFIKASI UPLOAD DOKUMEN MOU - ONE CAMPUS SIXTY SCHOOL',
            '=======================================================',
            'Nama Sekolah   : ' . $schoolName,
            'NPSN           : ' . $npsn,
            'Kota           : ' . $city,
            'Status MoU     : ' . $mouStatusText,
            'Link Drive MoU : ' . ($mouDriveLink !== '' ? $mouDriveLink : '-'),
            'Kampus         : ' . $campusName,
            'Periode PMB    : ' . $pmbPeriod,
            'Status BJS     : ' . $bjsStatus,
            $bjsNotes !== '' ? ('Catatan Revisi : ' . $bjsNotes) : null,
            'Perolehan Mhs  : ' . $pmbCount . ' Mahasiswa',
            'PIC Guru       : ' . $contactName . ' (' . $contactPhone . ' / ' . $contactEmail . ')',
            'Pengupload     : ' . $submitterName . ' (' . $submitterEmail . ')',
            'Waktu          : ' . $now,
            'Tautan         : ' . $detailUrl,
        ], static fn (?string $line): bool => $line !== null));

        $config = [
            'protocol' => env('email.protocol', 'mail'),
            'SMTPHost' => env('email.SMTPHost', ''),
            'SMTPUser' => env('email.SMTPUser', ''),
            'SMTPPass' => env('email.SMTPPass', ''),
            'SMTPPort' => (int) env('email.SMTPPort', 25),
            'SMTPCrypto' => env('email.SMTPCrypto', 'tls'),
            'mailType' => 'html',
            'charset' => 'UTF-8',
            'newline' => "\r\n",
            'CRLF' => "\r\n",
        ];

        $anySent = false;
        foreach ($recipients as $recipient) {
            try {
                $email = service('email', $config, false);
                $email->setFrom(env('email.fromEmail', 'noreply@eventhub.local'), env('email.fromName', 'EventHub Markom'));
                $email->setTo($recipient);
                $email->setSubject($subject);
                $email->setMessage($htmlMessage);
                if (is_object($email) && method_exists($email, 'setAltMessage')) {
                    $email->setAltMessage($plainTextMessage);
                }

                $sent = $email->send(false);
                if (! $sent) {
                    $headers = "MIME-Version: 1.0\r\n" .
                               "Content-type: text/html; charset=UTF-8\r\n" .
                               "From: " . env('email.fromEmail', 'noreply@eventhub.local') . "\r\n";
                    @mail($recipient, $subject, $htmlMessage, $headers);
                } else {
                    $anySent = true;
                }
            } catch (\Throwable $error) {
                log_message('error', 'Gagal mengirim email MoU Sixty School ke ' . $recipient . ': ' . $error->getMessage());
                try {
                    $headers = "MIME-Version: 1.0\r\n" .
                               "Content-type: text/html; charset=UTF-8\r\n" .
                               "From: " . env('email.fromEmail', 'noreply@eventhub.local') . "\r\n";
                    @mail($recipient, $subject, $htmlMessage, $headers);
                } catch (\Throwable) {}
            }
        }

        return $anySent;
    }

    private function calendarIntegrationsByEvent(array $items): array
    {
        $mapped = [];
        foreach ($items as $item) {
            $mapped[$this->eventCode((int) $item['event_id'])] = $item;
        }

        return $mapped;
    }

    private function selectedCalendarMonth(): string
    {
        $month = (string) $this->request->getGet('month');

        if (preg_match('/^\d{4}-\d{2}$/', $month) === 1) {
            return $month;
        }

        return date('Y-m');
    }

    private function calendarState(string $month, array $events): array
    {
        $timezone = new \DateTimeZone('Asia/Jakarta');
        $firstDay = new \DateTimeImmutable($month . '-01', $timezone);
        $previousMonth = $firstDay->modify('first day of previous month')->format('Y-m');
        $nextMonth = $firstDay->modify('first day of next month')->format('Y-m');
        $daysInMonth = (int) $firstDay->format('t');
        $leadingDays = (int) $firstDay->format('N') - 1;
        $totalCells = (int) ceil(($leadingDays + $daysInMonth) / 7) * 7;
        $eventsByCode = [];
        foreach ($events as $event) {
            $eventsByCode[strtoupper((string) ($event['id'] ?? ''))] = $event;
        }

        $googleEvents = [];
        foreach ((new GoogleCalendarEventModel())->eventsForMonth((int) session('user.id'), $month) as $event) {
            $text = implode(' ', [
                (string) ($event['summary'] ?? ''),
                (string) ($event['location'] ?? ''),
                (string) ($event['description'] ?? ''),
            ]);

            if (preg_match('/EventHub code:\s*([A-Z]+-\d+)/i', (string) ($event['description'] ?? ''), $matches) === 1) {
                $linkedEvent = $eventsByCode[strtoupper($matches[1])] ?? null;
                if ($linkedEvent !== null) {
                    continue;
                }
            }

            $event['calendar_campus'] = $this->calendarCampusKey($text);

            $googleEvents[] = $event;
        }
        $visibleEvents = array_values(array_filter($events, static function (array $event) use ($month): bool {
            $start = (string) ($event['date'] ?? '');
            $end = (string) (($event['end_date'] ?? '') ?: $start);

            return $start <= $month . '-31' && $end >= $month . '-01';
        }));

        $cells = [];
        for ($index = 0; $index < $totalCells; $index++) {
            $dayNumber = $index - $leadingDays + 1;
            if ($dayNumber < 1 || $dayNumber > $daysInMonth) {
                $cells[] = ['date' => null, 'day' => null, 'localEvents' => [], 'googleEvents' => []];
                continue;
            }

            $date = $firstDay->setDate((int) $firstDay->format('Y'), (int) $firstDay->format('m'), $dayNumber)->format('Y-m-d');
            $cells[] = [
                'date' => $date,
                'day' => $dayNumber,
                'localEvents' => array_values(array_filter($events, static function (array $event) use ($date): bool {
                    $start = (string) ($event['date'] ?? '');
                    $end = (string) (($event['end_date'] ?? '') ?: $start);

                    return $start <= $date && $end >= $date;
                })),
                'googleEvents' => array_values(array_filter($googleEvents, static fn (array $event): bool => substr((string) $event['start_at'], 0, 10) === $date)),
            ];
        }

        return [
            'key' => $month,
            'label' => $this->monthLabel($firstDay),
            'previous' => $previousMonth,
            'next' => $nextMonth,
            'cells' => $cells,
            'visibleEvents' => $visibleEvents,
            'googleEvents' => $googleEvents,
        ];
    }

    private function calendarCampusKey(string $text): string
    {
        $text = strtoupper($text);

        if (preg_match('/\bUNM\b|NUSA\s+MANDIRI/', $text) === 1) {
            return 'unm';
        }

        if (preg_match('/\bCU\b|CYBER\s+(?:UNIVERSITY|UNIV)/', $text) === 1) {
            return 'cu';
        }

        if (preg_match('/\bUBSI\b|\bBSI\b|BINA\s+SARANA\s+INFORMATIKA/', $text) === 1) {
            return 'ubsi';
        }

        return 'other';
    }

    private function monthLabel(\DateTimeImmutable $date): string
    {
        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        return $months[(int) $date->format('n')] . ' ' . $date->format('Y');
    }

    private function accessOptions(): array
    {
        return [
            'dashboard' => 'Dashboard',
            'crm' => 'CRM',
            'events' => 'Event',
            'calendar' => 'Kalender',
            'approvals' => 'Approval',
            'documents' => 'Dokumen',
            'reports' => 'Laporan',
            'one-campus' => 'One Campus',
            'analytics' => 'Analytics',
            'notifications' => 'Notifikasi',
            'users' => 'Users',
        ];
    }

    private function selectedPermissions(string $field = 'access_permissions', ?array $fallback = null): array
    {
        $selected = $this->request->getPost($field);
        $selected = is_array($selected) ? $selected : ($fallback ?? []);
        $allowed = array_keys($this->accessOptions());
        $permissions = array_values(array_intersect($allowed, $selected));

        if (! in_array('dashboard', $permissions, true)) {
            array_unshift($permissions, 'dashboard');
        }

        return array_values(array_unique($permissions));
    }

    private function permissionsFromRole(array $role): array
    {
        if (($role['name'] ?? '') === 'Admin Sistem') {
            return array_keys($this->accessOptions());
        }

        $decoded = json_decode((string) ($role['default_permissions'] ?? '[]'), true);

        return $this->normalizePermissions(is_array($decoded) ? $decoded : []);
    }

    private function normalizePermissions(array $permissions): array
    {
        $allowed = array_keys($this->accessOptions());
        $permissions = array_values(array_intersect($allowed, $permissions));

        if (! in_array('dashboard', $permissions, true)) {
            array_unshift($permissions, 'dashboard');
        }

        return array_values(array_unique($permissions));
    }

    private function activeRoleByName(string $name): ?array
    {
        $name = $this->normalizedRoleName($name);
        if ($name === '') {
            return null;
        }

        return (new RoleModel())->where('name', $name)->first();
    }

    private function normalizedRoleName(string $name): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $name));
    }

    private function normalizedCrmRole(string $role): string
    {
        return in_array($role, ['Admin', 'Agent'], true) ? $role : 'Agent';
    }

    private function normalizedCrmStatus(string $status): string
    {
        return in_array($status, ['Active', 'Inactive', 'Review'], true) ? $status : 'Active';
    }

    private function normalizedCampusName(string $name): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $name));
    }

    private function normalizedCategoryName(string $name): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $name));
    }

    private function activeAdminCount(?int $excludeId = null): int
    {
        $builder = (new UserModel())
            ->where('role', 'Admin Sistem')
            ->where('status', 'Aktif')
            ->where('deleted_at', null);

        if ($excludeId !== null) {
            $builder->where('id !=', $excludeId);
        }

        return $builder->countAllResults();
    }
}