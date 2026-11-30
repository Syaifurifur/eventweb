<?php

namespace App\Models;

use CodeIgniter\Model;

class CrmLeadModel extends Model
{
    protected $table = 'crm_leads';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useSoftDeletes = true;
    protected $allowedFields = [
        'batch_id',
        'event_id',
        'student_name',
        'school_origin',
        'whatsapp',
        'email',
        'participant_status',
        'student_class',
        'stage',
        'pmb_period',
        'prospect_status',
        'label',
        'agent_id',
        'notes',
        'rejection_reason',
        'responded_at',
    ];
    protected $useTimestamps = true;
    protected $validationRules = [
        'id' => 'permit_empty|is_natural_no_zero',
        'event_id' => 'permit_empty|is_natural_no_zero',
        'student_name' => 'required|min_length[2]|max_length[160]',
        'school_origin' => 'permit_empty|max_length[180]',
        'whatsapp' => 'permit_empty|max_length[40]',
        'stage' => 'required|in_list[Tahap 1,Tahap 2,Tahap 3]',
        'label' => 'permit_empty|in_list[Closing,Minat/Tertarik,Ragu-ragu,Menolak,Tidak Merespon]',
        'agent_id' => 'permit_empty|is_natural_no_zero',
    ];

    private static bool $stage1AutoMinatCleanupChecked = false;

    /**
     * Clear auto-assigned 'Minat/Tertarik' labels on Stage 1 leads that have no follow-up activity yet.
     */
    public static function clearUnfollowedStage1AutoMinatLabelsOnce(): int
    {
        if (self::$stage1AutoMinatCleanupChecked) {
            return 0;
        }

        self::$stage1AutoMinatCleanupChecked = true;

        try {
            if (SystemSettingModel::getSetting('crm_cleanup_stage1_auto_minat_v1', '') === '1') {
                return 0;
            }

            if (! \Illuminate\Support\Facades\Schema::hasTable('crm_leads')) {
                return 0;
            }

            $query = \Illuminate\Support\Facades\DB::table('crm_leads')
                ->whereNull('deleted_at')
                ->where('stage', 'Tahap 1')
                ->where('label', 'Minat/Tertarik')
                ->whereNull('responded_at');

            if (\Illuminate\Support\Facades\Schema::hasTable('crm_lead_logs')) {
                $query->whereNotExists(function ($sub): void {
                    $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                        ->from('crm_lead_logs')
                        ->whereColumn('crm_lead_logs.lead_id', 'crm_leads.id')
                        ->whereNotIn('crm_lead_logs.action', ['assign', 'auto_assign']);
                });
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('crm_chat_messages')) {
                $query->whereNotExists(function ($sub): void {
                    $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                        ->from('crm_chat_messages')
                        ->whereColumn('crm_chat_messages.lead_id', 'crm_leads.id');
                });
            }

            $affected = $query->update(['label' => null]);

            SystemSettingModel::setSetting(
                'crm_cleanup_stage1_auto_minat_v1',
                '1',
                'One-time cleanup label Minat/Tertarik otomatis pada Tahap 1 tanpa aktivitas follow-up'
            );

            return (int) $affected;
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
