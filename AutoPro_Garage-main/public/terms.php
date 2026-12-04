<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$garageName = 'Alpha Garage';
try {
    $garageName = Database::value("SELECT setting_value FROM garage_settings WHERE setting_key = 'garage_name'") ?: $garageName;
} catch (Throwable) {}
$isAm = is_amharic();
?>
<!doctype html>
<html lang="<?= e(current_lang()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(t('Terms of Service', 'የአገልግሎት ውሎች')) ?> &middot; <?= e($garageName) ?></title>
<link rel="icon" href="<?= e(asset('images/logo.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/variables.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/landing.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/scroll-animations.css')) ?>">
</head>
<body class="landing-page">

<!-- -----------------------------------------------------------------------
     Sticky Luxury Navigation Bar
     ----------------------------------------------------------------------- -->
<nav class="luxury-navbar" aria-label="<?= e(t('Main Navigation', 'ዋና ማውጫ')) ?>">
  <div class="top-announcement">
    <span class="announcement-mark" aria-hidden="true">&#10022;</span>
    <div class="announcement-message" aria-label="<?= e(t('Welcome to Alpha Garage. Professional automotive care, clear service guidance, and convenient booking.', 'ወደ አልፋ ጋራዥ እንኳን በደህና መጡ። ሙያዊ የተሽከርካሪ እንክብካቤ፣ ግልጽ የአገልግሎት መመሪያ እና ምቹ ቀጠሮ።')) ?>">
      <div class="announcement-track">
        <span class="announcement-copy"><?= e(t('Welcome to Alpha Garage', 'ወደ አልፋ ጋራዥ እንኳን በደህና መጡ')) ?> <span aria-hidden="true">&#8226;</span> <?= e(t('Professional automotive diagnostics and repairs', 'ሙያዊ የተሽከርካሪ ምርመራ እና ጥገና')) ?> <span aria-hidden="true">&#8226;</span> <?= e(t('Clear service guidance from our team', 'ከቡድናችን ግልጽ የአገልግሎት መመሪያ')) ?> <span aria-hidden="true">&#8226;</span> <?= e(t('Convenient online appointment booking', 'ምቹ የመስመር ላይ የቀጠሮ ማስያዣ')) ?> <span aria-hidden="true">&#8226;</span> <?= e(t('Care for every journey', 'ለእያንዳንዱ ጉዞ ጥንቃቄ')) ?> <span aria-hidden="true">&#8226;</span> <?= e(t('Transparent updates throughout your visit', 'በቆይታዎ ጊዜ ሁሉ ግልጽ መረጃ')) ?> <span aria-hidden="true">&#8226;</span> <?= e(t('Experienced automotive professionals', 'ልምድ ያላቸው የአውቶሞቲቭ ባለሙያዎች')) ?> <span aria-hidden="true">&#8226;</span> <?= e(t('Vehicle care tailored to your needs', 'ለፍላጎትዎ የተዘጋጀ የተሽከርካሪ እንክብካቤ')) ?></span>
        <span class="announcement-copy" aria-hidden="true"><?= e(t('Welcome to Alpha Garage', 'ወደ አልፋ ጋራዥ እንኳን በደህና መጡ')) ?> <span aria-hidden="true">&#8226;</span> <?= e(t('Professional automotive diagnostics and repairs', 'ሙያዊ የተሽከርካሪ ምርመራ እና ጥገና')) ?> <span aria-hidden="true">&#8226;</span> <?= e(t('Clear service guidance from our team', 'ከቡድናችን ግልጽ የአገልግሎት መመሪያ')) ?> <span aria-hidden="true">&#8226;</span> <?= e(t('Convenient online appointment booking', 'ምቹ የመስመር ላይ የቀጠሮ ማስያዣ')) ?> <span aria-hidden="true">&#8226;</span> <?= e(t('Care for every journey', 'ለእያንዳንዱ ጉዞ ጥንቃቄ')) ?> <span aria-hidden="true">&#8226;</span> <?= e(t('Transparent updates throughout your visit', 'በቆይታዎ ጊዜ ሁሉ ግልጽ መረጃ')) ?> <span aria-hidden="true">&#8226;</span> <?= e(t('Experienced automotive professionals', 'ልምድ ያላቸው የአውቶሞቲቭ ባለሙያዎች')) ?> <span aria-hidden="true">&#8226;</span> <?= e(t('Vehicle care tailored to your needs', 'ለፍላጎትዎ የተዘጋጀ የተሽከርካሪ እንክብካቤ')) ?></span>
      </div>
    </div>
    <a href="<?= e(url('contact.php')) ?>"><?= e(t('Contact us', 'ያግኙን')) ?> <span aria-hidden="true">&rarr;</span></a>
  </div>
  <div class="nav-container">
    <a href="<?= e(url('index.php')) ?>" class="nav-brand">
      <div class="nav-logo-icon"><img src="<?= e(asset('images/logo.svg')) ?>" alt="" width="36" height="36"></div>
      <div>
        <span class="nav-brand-title"><?= e($garageName) ?></span>
        <span class="nav-brand-sub"><?= e(t('Luxury Automotive Care', 'ዘመናዊ የተሽከርካሪ እንክብካቤ')) ?></span>
      </div>
    </a>

    <ul class="nav-menu-links" id="primary-navigation">
      <li><a href="<?= e(url('index.php')) ?>" class="nav-link"><?= e(t('Home', 'መነሻ')) ?></a></li>
      <li><a href="<?= e(url('about.php')) ?>" class="nav-link"><?= e(t('About Us', 'ስለ እኛ')) ?></a></li>
      <li><a href="<?= e(url('services.php')) ?>" class="nav-link"><?= e(t('Our Services', 'አገልግሎቶቻችን')) ?></a></li>
      <li><a href="<?= e(url('index.php#why-us')) ?>" class="nav-link"><?= e(t('Why Choose Us', 'ለምን እኛን ይመርጣሉ')) ?></a></li>
      <li><a href="<?= e(url('contact.php')) ?>" class="nav-link"><?= e(t('Contact', 'ያግኙን')) ?></a></li>
      <?php if (!current_user()): ?><li class="mobile-nav-login"><a href="<?= e(url('login.php')) ?>" class="nav-link"><?= e(t('Client sign in', 'የደንበኛ መግቢያ')) ?></a></li><?php endif; ?>
    </ul>

    <div class="nav-actions">
      <?= lang_switcher_html() ?>
      <?= public_nav_auth_html() ?>
      <button class="nav-toggle-btn" type="button" aria-label="<?= e(t('Open navigation menu', 'ማውጫውን ክፈት')) ?>" aria-controls="primary-navigation" aria-expanded="false"><span aria-hidden="true">&#9776;</span></button>
    </div>
  </div>
</nav>

<!-- -----------------------------------------------------------------------
     Inner Page Hero Header
     ----------------------------------------------------------------------- -->
<header class="inner-hero reveal-up reveal-hero">
  <div class="container">
    <nav class="breadcrumb-nav" aria-label="Breadcrumb">
      <a href="<?= e(url('index.php')) ?>"><?= e(t('Home', 'መነሻ')) ?></a>
      <span>&rsaquo;</span>
      <span><?= e($isAm ? 'ሕጋዊ እና የአገልግሎት ደረጃዎች' : 'Legal & Service Standards') ?></span>
    </nav>
    <h1 class="inner-hero-title"><?= e($isAm ? 'የአገልግሎት ውሎች እና የጥገና ደረጃዎች' : 'Terms of Service & Repair Standards') ?></h1>
    <p class="inner-hero-lead">
      <?= e($isAm
          ? 'እነዚህ ውሎች የተሽከርካሪ አገልግሎት አቀባበልን፣ የምርመራ ፈቃድን፣ የመለዋወጫ ዋስትናን፣ የዲጂታል መለያ ደህንነትን እና የክፍያ ስምምነቶችን ይገዛሉ።'
          : 'These terms govern your automotive service intake, diagnostic approvals, parts warranty, digital account security, and payment agreements.') ?>
    </p>
  </div>
</header>

<!-- -----------------------------------------------------------------------
     Terms Content Card
     ----------------------------------------------------------------------- -->
<section class="section section-dark">
  <div class="container">
    <div class="legal-card reveal-up card-interactive">

      <div class="legal-section">
        <h2 class="legal-heading"><?= e($isAm ? '1. መግቢያ እና ስምምነት' : '1. Introduction and Agreement') ?></h2>
        <p class="legal-text">
          <?php if ($isAm): ?>
            በጋራዥ አስተዳደር ሲስተማችን ላይ መለያ በመመዝገብ፣ የአገልግሎት ቀጠሮ በማስያዝ ወይም ተሽከርካሪዎን ለ<strong><?= e($garageName) ?></strong> በማስረከብ በእነዚህ የአገልግሎት ውሎች ለመገዛት ይስማማሉ። በማንኛውም የእነዚህ ውሎች ክፍል ካልተስማሙ፣ አገልግሎት ከመጀመርዎ በፊት የአስተዳደር ቡድናችንን ያነጋግሩ።
          <?php else: ?>
            By registering an account on our Garage Management System, booking a service appointment, or surrendering a vehicle to <strong><?= e($garageName) ?></strong>, you agree to be bound by these Terms of Service. If you do not agree to any portion of these terms, please contact our management team prior to commissioning service.
          <?php endif; ?>
        </p>
      </div>

      <div class="legal-section">
        <h2 class="legal-heading"><?= e($isAm ? '2. የተሽከርካሪ አቀባበል፣ ምርመራ እና የመንገድ ሙከራ ፈቃድ' : '2. Vehicle Intake, Inspection & Road Testing Authorization') ?></h2>
        <p class="legal-text">
          <?= e($isAm ? 'ተሽከርካሪዎ ወደ ዎርክሾፓችን ሲገባ፦' : 'Upon arrival at our workshop facility:') ?>
        </p>
        <ul class="legal-list">
          <?php if ($isAm): ?>
            <li><strong>ዲጂታል የአቀባበል ምርመራ፦</strong> የአሁኑን የነዳጅ መጠን፣ የኦዶሜትር ንባብ፣ ቀደም ሲል የነበሩ የውጭ ጭረቶችን/ጉዳቶችን እና የዳሽቦርድ ማስጠንቀቂያ ምልክቶችን የሚመዘግብ ዲጂታል ሪፖርት ይዘጋጃል።</li>
            <li><strong>የመንገድ ሙከራ ፈቃድ፦</strong> የተመሰከረላቸው ቴክኒሻኖቻችን ለአስፈላጊ የምርመራ ማረጋገጫ፣ የአፈጻጸም መለኪያ እና ከጥገና በኋላ ለሚደረግ የጥራት ማረጋገጫ ተሽከርካሪዎን በሕዝብ መንገዶች ላይ እንዲያሽከረክሩ ፈቃድ ይሰጣሉ።</li>
            <li><strong>ውድ ዕቃዎች ማሳሰቢያ፦</strong> ተሽከርካሪዎን ከማስረከብዎ በፊት የግል ንብረቶችን እና ውድ ዕቃዎችን በሙሉ ያውጡ። <?= e($garageName) ?> በተሽከርካሪ ውስጥ ለተተዉ ያልተጠበቁ የግል ንብረቶች ኃላፊነት አይወስድም።</li>
          <?php else: ?>
            <li><strong>Digital Intake Inspection:</strong> A digital intake report is created documenting current fuel levels, odometer reading, pre-existing exterior scratches/dents, and dashboard warning indicators.</li>
            <li><strong>Road Testing Permission:</strong> You authorize our certified technicians to operate your vehicle on public roads for mandatory diagnostic verification, performance telemetry, and post-repair quality assurance.</li>
            <li><strong>Valuables Disclaimer:</strong> Please remove all loose personal belongings and valuables prior to vehicle drop-off. <?= e($garageName) ?> is not liable for unsecured personal property left inside vehicles.</li>
          <?php endif; ?>
        </ul>
      </div>

      <div class="legal-section">
        <h2 class="legal-heading"><?= e($isAm ? '3. የዋጋ ግምቶች፣ የምርመራ ፈቃድ እና የሥራ ካርዶች' : '3. Estimates, Diagnostic Authorization & Job Cards') ?></h2>
        <p class="legal-text">
          <?= e($isAm ? 'በሙሉ የዋጋ ግልጽነት እንሰራለን፦' : 'We operate on complete pricing transparency:') ?>
        </p>
        <ul class="legal-list">
          <?php if ($isAm): ?>
            <li><strong>ከአገልግሎት በፊት የሚሰጥ ግምት፦</strong> ከምርመራ በኋላ የሚያስፈልጉ መለዋወጫ ዕቃዎችን፣ የጉልበት ሰዓቶችን እና ተገቢውን ተ.እ.ታ (VAT) የሚያሳይ ዝርዝር ዲጂታል የዋጋ ግምት ይቀርባል።</li>
            <li><strong>የደንበኛ ፈቃድ፦</strong> ከተስማሙበት የምርመራ ክፍያ በላይ የሆነ ማንኛውም ጥገና ወይም የዕቃ መቀየር የእርስዎ ግልጽ የኤሌክትሮኒክ ወይም የጽሑፍ ፈቃድ ሳይኖር አይጀመርም።</li>
            <li><strong>ተጨማሪ ግኝቶች፦</strong> በጥገና ሂደት ውስጥ የተደበቀ የሜካኒካል ጉዳት ከተገኘ፣ የተዘመነ ተጨማሪ የዋጋ ግምት በእርስዎ እስኪጸድቅ ድረስ በዚያ ክፍል ላይ የሚደረገው ሥራ ይቆማል።</li>
          <?php else: ?>
            <li><strong>Pre-Service Estimates:</strong> Diagnostic teardown is followed by an itemized digital estimate outlining required spare parts, labor hours, and applicable VAT.</li>
            <li><strong>Customer Consent:</strong> No repair or part replacement exceeding the agreed diagnostic fee will be initiated without your express electronic or written authorization.</li>
            <li><strong>Supplemental Findings:</strong> If hidden mechanical damage is discovered during teardown, work on that sub-assembly will pause until an updated supplementary estimate is approved by you.</li>
          <?php endif; ?>
        </ul>
      </div>

      <div class="legal-section">
        <h2 class="legal-heading"><?= e($isAm ? '4. ኦሪጅናል መለዋወጫ ዕቃዎች እና አጠቃላይ ዋስትና' : '4. Genuine Spare Parts & Comprehensive Warranty') ?></h2>
        <p class="legal-text">
          <?= e($isAm ? 'የሥራችንን ትክክለኛነት እና ዘላቂነት እናረጋግጣለን፦' : 'We guarantee the authenticity and longevity of our workmanship:') ?>
        </p>
        <ul class="legal-list">
          <?php if ($isAm): ?>
            <li><strong>የOEM ማረጋገጫ፦</strong> በጋራዣችን የሚገጠሙ መለዋወጫዎች በሙሉ ኦሪጅናል (OEM) ወይም የተመሰከረላቸው ከፍተኛ ጥራት ያላቸው ምትክ ዕቃዎች ናቸው።</li>
            <li><strong>የ12 ወር / 20,000 ኪ.ሜ ዋስትና፦</strong> ብቁ የሆኑ የሜካኒካል እና የኤሌክትሪክ ጥገናዎች በሙሉ ለ12 ወራት ወይም ለ20,000 ኪ.ሜ (ቀድሞ በደረሰው) ከማምረቻ ጉድለት እና ከሥራ ጥራት ችግር ዋስትና አላቸው።</li>
            <li><strong>ደንበኛ የሚያመጣቸው ዕቃዎች፦</strong> በጥያቄዎ መሠረት እርስዎ ያመጡትን ዕቃ መግጠም እንችላለን፤ ሆኖም ዋስትናችን ለመግጠም ሥራው ብቻ እንጂ ለሦስተኛ ወገን ዕቃው አይሆንም።</li>
          <?php else: ?>
            <li><strong>OEM Verification:</strong> All replacement components installed by our facility are genuine Original Equipment Manufacturer (OEM) parts or certified premium performance replacements.</li>
            <li><strong>12-Month / 20,000 km Warranty:</strong> All qualified mechanical and electrical repairs are covered against manufacturing defect and workmanship failure for 12 months or 20,000 km (whichever occurs first).</li>
            <li><strong>Client-Supplied Parts:</strong> While we can install client-supplied parts upon request, our warranty is strictly limited to the labor operation and does not cover the third-party part itself.</li>
          <?php endif; ?>
        </ul>
      </div>

      <div class="legal-section">
        <h2 class="legal-heading"><?= e($isAm ? '5. የክፍያ ውሎች፣ ማቆያ እና ርክክብ' : '5. Payment Terms, Storage & Collection') ?></h2>
        <p class="legal-text">
          <?= e($isAm ? 'የአገልግሎት መጠናቀቅ ማሳወቂያ በSMS፣ በቴሌግራም ወይም በኢሜይል ከደረስዎ በኋላ፦' : 'Upon receipt of the digital completion notice via SMS, Telegram, or email:') ?>
        </p>
        <ul class="legal-list">
          <?php if ($isAm): ?>
            <li><strong>የሂሳብ መዝጋት፦</strong> የቅድሚያ የድርጅት ብድር ስምምነት ከሌለ በስተቀር፣ ተሽከርካሪው ከመውጣቱ በፊት የዲጂታል ደረሰኙ ሙሉ ክፍያ መፈጸም አለበት።</li>
            <li><strong>ነጻ የማቆያ ጊዜ፦</strong> የተጠናቀቁ ተሽከርካሪዎች አገልግሎቱ መጠናቀቁ ከተገለጸበት ጊዜ ጀምሮ እስከ <strong>72 ሰዓታት</strong> ድረስ ያለምንም ክፍያ በጥበቃ ሥር ባለው ግቢያችን ሊቆዩ ይችላሉ።</li>
            <li><strong>የማቆያ ክፍያ፦</strong> ያለ ቅድመ የጽሑፍ ስምምነት ከ72 ሰዓታት በኋላ ሳይወሰዱ የቆዩ ተሽከርካሪዎች ዕለታዊ የጥበቃ እና የማቆያ ክፍያ ሊጠየቁ ይችላሉ።</li>
          <?php else: ?>
            <li><strong>Settlement of Account:</strong> Full payment of the digital invoice must be completed prior to vehicle release, unless a prior corporate fleet credit agreement has been formalized.</li>
            <li><strong>Complimentary Holding:</strong> Completed vehicles may remain in our secure facility free of charge for up to <strong>72 hours</strong> following service completion notice.</li>
            <li><strong>Storage Fees:</strong> Vehicles remaining unclaimed after 72 hours without prior written agreement may incur a daily security and storage charge.</li>
          <?php endif; ?>
        </ul>
      </div>

      <div class="legal-section">
        <h2 class="legal-heading"><?= e($isAm ? '6. የደንበኛ ዲጂታል መለያ ደህንነት' : '6. Client Digital Account Security') ?></h2>
        <p class="legal-text">
          <?= e($isAm
              ? 'የተመዘገቡ የፖርታል ተጠቃሚዎች የመግቢያ መረጃቸውን የመጠበቅ ኃላፊነት አለባቸው። የይለፍ ቃሎች የጥንካሬ መስፈርቶችን (ቢያንስ 10 ቁምፊዎች ከቁጥሮች እና ምልክቶች ጋር) ማሟላት አለባቸው። ያልተፈቀደ መዳረሻ ከጠረጠሩ ወዲያውኑ ለድጋፍ ክፍላችን ለማሳወቅ ይስማማሉ።'
              : 'Registered portal users are responsible for safeguarding their login credentials. Passwords must comply with complexity rules (minimum 10 characters with numbers and symbols). You agree to immediately notify our support desk if you suspect unauthorized access to your account.') ?>
        </p>
      </div>

      <div class="legal-section">
        <h2 class="legal-heading"><?= e($isAm ? '7. የደንበኞች ድጋፍ እና የአለመግባባት አፈታት' : '7. Customer Support & Dispute Resolution') ?></h2>
        <p class="legal-text">
          <?= e($isAm
              ? 'እነዚህ ውሎች በኢትዮጵያ ፌዴራላዊ ዲሞክራሲያዊ ሪፐብሊክ የንግድ ሕጎች ይገዛሉ። የአገልግሎት አለመግባባት ቢከሰት፣ ሁለቱም ወገኖች ከአገልግሎት ዳይሬክተራችን ጋር በመመካከር በሰላማዊ መንገድ ለመፍታት ይስማማሉ።'
              : 'These terms are governed by the commercial laws of the Federal Democratic Republic of Ethiopia. In the unlikely event of a service dispute, both parties agree to resolve matters amicably through consultation with our Service Director.') ?>
        </p>
        <ul class="legal-list">
          <li><strong><?= e($isAm ? 'የቴሌግራም ድጋፍ፦' : 'Telegram Support:') ?></strong> <a href="https://t.me/GarageManagementSupport" target="_blank" class="legal-link-luxury">@GarageLuxurySupport</a></li>
          <li><strong><?= e($isAm ? 'የደንበኞች የስልክ መስመር፦' : 'Customer Hotline:') ?></strong> +251 911 234 567</li>
          <li><strong><?= e($isAm ? 'የአገልግሎት ጥያቄዎች፦' : 'Service Inquiries:') ?></strong> <a href="<?= e(url('contact.php')) ?>" class="legal-link-champagne"><?= e($isAm ? 'የመገኛ ገጽ ቅጽ' : 'Contact Page Form') ?></a></li>
        </ul>
      </div>

      <div class="legal-cta-wrap">
        <a href="<?= e(url('register.php')) ?>" class="btn-hero-primary legal-cta-link">
          <?= e($isAm ? 'ተስማምቼ ወደ ምዝገባ ልቀጥል' : 'Agree and Continue to Registration') ?> &rarr;
        </a>
      </div>

    </div>
  </div>
</section>

<!-- -----------------------------------------------------------------------
     Luxury Footer
     ----------------------------------------------------------------------- -->
<footer class="landing-footer reveal-fade">
  <div class="footer-top">
    <div>
      <div class="footer-brand"><?= e($garageName) ?></div>
      <p class="footer-desc">
        <?= e($isAm
            ? 'ትክክለኛ የአውቶሞቲቭ ምህንድስና፣ ግልጽ ዲጂታል ጥገና እና ደህንነቱ የተጠበቀ የመረጃ አያያዝ።'
            : 'Pioneering precision automotive engineering, transparent digital maintenance, and cryptographic data security.') ?>
      </p>
      <div class="legal-footer-contact">
        <?= e($isAm ? 'ቴሌግራም፦' : 'Telegram:') ?> <a href="https://t.me/GarageManagementSupport" target="_blank">@GarageLuxurySupport</a>
      </div>
    </div>

    <details class="footer-group" open>
      <summary class="footer-col-title"><?= e(t('Quick Links', 'ፈጣን አገናኞች')) ?></summary>
      <ul class="footer-links">
        <li><a href="<?= e(url('index.php')) ?>"><?= e(t('Home', 'መነሻ')) ?></a></li>
        <li><a href="<?= e(url('about.php')) ?>"><?= e(t('About Us & FAQ', 'ስለ እኛ እና ጥያቄዎች')) ?></a></li>
        <li><a href="<?= e(url('contact.php')) ?>"><?= e(t('Contact Support', 'ድጋፍ ያግኙ')) ?></a></li>
        <li><a href="<?= e(url('privacy.php')) ?>"><?= e(t('Privacy Policy', 'የግላዊነት ፖሊሲ')) ?></a></li>
        <li><a href="<?= e(url('terms.php')) ?>"><?= e(t('Terms of Service', 'የአገልግሎት ውሎች')) ?></a></li>
      </ul>
    </details>

    <details class="footer-group" open>
      <summary class="footer-col-title"><?= e(t('Client Access', 'የደንበኛ መዳረሻ')) ?></summary>
      <ul class="footer-links">
        <li><a href="<?= e(url('login.php')) ?>"><?= e(t('Client Sign In', 'የደንበኛ መግቢያ')) ?></a></li>
        <li><a href="<?= e(url('register.php')) ?>"><?= e(t('Create Account', 'መለያ ይፍጠሩ')) ?></a></li>
        <li><a href="<?= e(url('forgot-password.php')) ?>"><?= e(t('Forgot Password', 'የይለፍ ቃል ረሱ')) ?></a></li>
        <?php if (current_user() && can('dashboard.view')): ?><li><a href="<?= e(url('dashboard.php')) ?>"><?= e(t('Workshop Dashboard', 'የዎርክሾፕ ዳሽቦርድ')) ?></a></li><?php endif; ?>
      </ul>
    </details>

  </div>

  <div class="footer-bottom">
    <div>&copy; <?= e(date('Y')) ?> <?= e($garageName) ?>. <?= e(t('All rights reserved.', 'መብቱ በሕግ የተጠበቀ ነው።')) ?></div>
    <div class="footer-bottom-note"><?= e(t('Professional Automotive Service & Repair', 'ሙያዊ የተሽከርካሪ አገልግሎት እና ጥገና')) ?></div>
  </div>
</footer>

<script src="<?= e(asset('js/luxury.js')) ?>"></script>
<script src="<?= e(asset('js/i18n.js')) ?>"></script>
<script src="<?= e(asset('js/scroll-animations.js')) ?>"></script>
</body>
</html>
