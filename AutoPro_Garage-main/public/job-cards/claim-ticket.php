<?php
declare(strict_types=1);

require __DIR__ . '/../../app/bootstrap.php';
$user = require_login();
require_permission('jobs.view_all', 'jobs.release_vehicle', 'jobs.create');

$id = get_int('id');
$j = JobService::find($id);
if (!$j) {
    abort(404, 'Job card record not found.');
}
if (!JobService::canAccess($j, $user)) {
    deny('jobs.view_all (object access)', 'job_cards', $id);
}

$garageName = Setting::get('garage_name', 'ALPHA GARAGE');
$garagePhone = Setting::get('garage_phone', '+251 911 000 000');
$garageAddress = Setting::get('garage_address', 'Bole Sub-City, Addis Ababa, Ethiopia');
$ticket = $j['claim_ticket_number'] ?: ('TKT-' . date('Ymd') . '-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT));
?>
<!DOCTYPE html>
<html lang="<?= e(current_lang()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Claim Ticket <?= e($ticket) ?> — <?= e($garageName) ?></title>
    <link rel="icon" href="<?= e(asset('images/logo.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/claim-ticket.css')) ?>">
</head>
<body>

<div class="ticket-card">
    <div class="ticket-header">
        <h1><?= e($garageName) ?></h1>
        <p>Official Vehicle Claim Ticket &bull; የደንበኛ የተሽከርካሪ ማረጋገጫ ቲኬት</p>
    </div>

    <div class="ticket-badge-box">
        <div>
            <div class="ticket-num-label">Official Claim Ticket #</div>
            <div class="ticket-num"><?= e($ticket) ?></div>
        </div>
        <div>
            <div class="plate-box"><?= e($j['plate_number']) ?></div>
        </div>
    </div>

    <div class="ticket-body">
        <div class="grid-2">
            <div>
                <dl class="kv">
                    <dt>Customer Name / ደንበኛ</dt>
                    <dd><?= e($j['customer_name']) ?></dd>
                </dl>
                <dl class="kv">
                    <dt>Phone / ስልክ ቁጥር</dt>
                    <dd><?= e($j['customer_phone']) ?></dd>
                </dl>
                <dl class="kv">
                    <dt>Date Received / የገባበት ቀን</dt>
                    <dd><?= e(fmt_date($j['date_received'])) ?></dd>
                </dl>
            </div>
            <div>
                <dl class="kv">
                    <dt>Vehicle / ተሽከርካሪ</dt>
                    <dd><?= e($j['make'] . ' ' . $j['model'] . ($j['vehicle_year'] ? ' (' . $j['vehicle_year'] . ')' : '')) ?></dd>
                </dl>
                <dl class="kv">
                    <dt>VIN Number / ሻሲ ቁጥር</dt>
                    <dd class="kv-vin"><?= e($j['vin'] ?: '—') ?></dd>
                </dl>
                <dl class="kv">
                    <dt>Assigned Technician / መካኒክ</dt>
                    <dd><?= e($j['mechanic_name'] ?: 'Workshop Technical Team') ?></dd>
                </dl>
            </div>
        </div>

        <dl class="kv kv-problem">
            <dt>Reported Problem / የተመዘገበው ችግር</dt>
            <dd class="kv-problem-text">
                <?= e($j['reported_problem']) ?>
            </dd>
        </dl>

        <div class="notice-box">
            <strong>IMPORTANT NOTICE:</strong> Please present this physical or digital ticket upon collecting your vehicle. If there is any unpaid invoice balance, please settle it with the Finance Manager before vehicle release.
            <div class="notice-am">
                <strong>አስፈላጊ ማሳሰቢያ፦</strong> ተሽከርካሪዎን ለመረከብ ሲመጡ ይህንን ኦፊሴላዊ የይገባኛል ቲኬት በሪሴፕሽን ማሳየት አለብዎት። ያልተከፈለ የጥገና ሂሳብ ካለ ተሽከርካሪው ከመለቀቁ በፊት በፋይናንስ በኩል ማጠናቀቅ ያስፈልጋል።
            </div>
        </div>

        <div class="signatures">
            <div class="sig-block">
                <div class="sig-line"></div>
                <div class="sig-label">Customer Signature / የደንበኛ ፊርማ</div>
            </div>
            <div class="sig-block">
                <div class="sig-line"></div>
                <div class="sig-label">Receptionist / የሪሴፕሽን ፊርማ</div>
            </div>
        </div>

        <div class="ticket-footer">
            <?= e($garageAddress) ?> &bull; Tel: <?= e($garagePhone) ?> &bull; AutoPro Garage Management System
        </div>
    </div>

    <div class="actions-bar">
        <a class="btn btn-ghost" href="<?= e(url('job-cards/view.php?id=' . $id)) ?>">&larr; <?= e(t('Back to Job Card', 'Back to Job Card')) ?></a>
        <button class="btn btn-primary" type="button" data-print><?= e(t('Print Official Ticket', '🖨 Print Official Ticket')) ?></button>
    </div>
</div>

<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
