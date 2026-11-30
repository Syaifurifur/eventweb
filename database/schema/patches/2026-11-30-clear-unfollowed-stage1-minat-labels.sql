-- One-time cleanup: remove auto-assigned 'Minat/Tertarik' labels on Stage 1 ('Tahap 1') leads
-- that do not yet have any follow-up activity (responded_at IS NULL, no non-assign logs, no chat messages).
UPDATE `crm_leads` AS `l`
SET `l`.`label` = NULL
WHERE `l`.`deleted_at` IS NULL
  AND `l`.`stage` = 'Tahap 1'
  AND `l`.`label` = 'Minat/Tertarik'
  AND `l`.`responded_at` IS NULL
  AND NOT EXISTS (
      SELECT 1
      FROM `crm_lead_logs` AS `lg`
      WHERE `lg`.`lead_id` = `l`.`id`
        AND `lg`.`action` NOT IN ('assign', 'auto_assign')
  )
  AND NOT EXISTS (
      SELECT 1
      FROM `crm_chat_messages` AS `cm`
      WHERE `cm`.`lead_id` = `l`.`id`
  );
