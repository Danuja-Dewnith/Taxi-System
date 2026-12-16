<?php
/**
 * Mobile driver payment view (served on /pay for phones). Same JSON endpoints and
 * payment.js as desktop, so element IDs must stay identical to payment/index.php.
 *
 * @var string $csrf
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 */
$csrf = $csrf ?? ($csrfToken ?? '');
$ico = static fn(string $d, string $w = '2.2'): string =>
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . $w . '" stroke-linecap="round" stroke-linejoin="round">' . $d . '</svg>';
$arrowL = $ico('<path d="M19 12H5M11 6l-6 6 6 6"/>', '2.4');
$arrowR = $ico('<path d="M5 12h14M13 6l6 6-6 6"/>', '2.4');
$car = '<path d="M5 17H3v-5l2-5h14l2 5v5h-2"/><circle cx="7.5" cy="17" r="1.8"/><circle cx="16.5" cy="17" r="1.8"/><path d="M3 12h18M10 4h4"/>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#ffffff">
    <meta name="csrf-token" content="<?= $e($csrf) ?>">
    <title>Driver Payment | MeterGo</title>
    <link rel="stylesheet" href="<?= $e($asset('assets/css/payment.css')) ?>">
    <link rel="stylesheet" href="<?= $e($asset('assets/css/mobile-payment.css')) ?>">
</head>
<body class="pay-page pay-mobile" id="pay-app" data-base="<?= $e($url('/pay')) ?>" data-home="<?= $e($url('/')) ?>">

<header class="m-top">
    <div class="m-top-row">
        <a class="m-brand" href="<?= $e($url('/')) ?>">
            <span class="m-logo"><?= $ico($car) ?></span>
            <span class="m-name">MeterGo</span>
        </a>
        <span class="m-stepno" id="mStepNo">Step 1 of 4</span>
    </div>
    <div class="m-progress"><i id="mBar" style="width:25%"></i></div>
    <div class="m-top-row m-sub">
        <b id="mLabel">Verify</b>
        <span id="mNext">Next: Period</span>
    </div>

    <!-- Kept for payment.js (it toggles classes here); hidden on mobile -->
    <ol class="stepper" id="stepper" hidden>
        <?php foreach (['Verify', 'Period', 'Summary', 'Pay'] as $i => $label): ?>
            <li class="st<?= $i === 0 ? ' is-active' : '' ?>"><span class="dot"><span class="num"><?= $i + 1 ?></span></span><span class="lbl"><?= $label ?></span></li>
        <?php endforeach; ?>
    </ol>
</header>

<main class="pay-main">

    <!-- Step 1: Verify -->
    <section class="step is-on" data-step="1">
        <div class="card">
            <h1>Verify your identity</h1>
            <p class="sub">Enter your Sri Lankan NIC number to look up your driver profile and active vehicle.</p>

            <label class="lbl-sm" for="nic">NIC number</label>
            <div class="nic-row">
                <div class="input-wrap">
                    <input id="nic" type="text" inputmode="text" autocomplete="off" autocapitalize="characters"
                           maxlength="14" placeholder="e.g. 199421801452 or 881234567V">
                </div>
                <button type="button" class="btn btn-navy" id="nicBtn">
                    <?= $ico('<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>', '2.4') ?><span>Check details</span>
                </button>
            </div>
            <p class="hint" id="nicHint">Supports old 9-digit + V/X and new 12-digit NIC formats</p>
            <p class="err" id="nicErr" role="alert"></p>

            <div id="nicResult" hidden></div>
        </div>
    </section>

    <!-- Step 2: Period -->
    <section class="step" data-step="2">
        <div class="card">
            <h1>Choose payment period</h1>
            <p class="sub" id="monthSub"></p>
            <div class="seg" id="yearToggle"></div>

            <div class="months" id="monthGrid"></div>

            <ul class="legend">
                <li><i class="lg lg-sel"></i>Selected</li>
                <li><i class="lg lg-paid"></i>Already paid</li>
                <li><i class="lg lg-exp"></i>Expired</li>
                <li><i class="lg lg-off"></i>Unavailable</li>
            </ul>

            <div class="bar">
                <div class="bar-top" id="periodCount">No months selected</div>
                <div class="bar-amt" id="periodTotal">LKR 0.00</div>
                <div class="bar-btns">
                    <button type="button" class="btn btn-o" id="periodBack"><?= $arrowL ?>Back</button>
                    <button type="button" class="btn btn-y" id="periodNext" disabled>Continue<?= $arrowR ?></button>
                </div>
            </div>
        </div>
    </section>

    <!-- Step 3: Summary -->
    <section class="step" data-step="3">
        <div class="card">
            <h1 class="h-sm">Review your payment</h1>
            <p class="sub">Confirm your driver details, selected months, and total fee before proceeding.</p>

            <div class="panel" id="sumDriver"></div>

            <div class="lbl-sm sec">Payment breakdown</div>
            <div id="sumLines"></div>
            <div class="total"><span>Total payable</span><strong id="sumTotal"></strong></div>

            <p class="err" id="sumErr" role="alert"></p>
            <p class="note">
                <?= $ico('<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/>') ?>
                256-bit SSL encrypted · Secure Sri Lankan bank gateway
            </p>
        </div>
        <div class="row-btns">
            <button type="button" class="btn btn-o" id="sumBack"><?= $arrowL ?>Back</button>
            <button type="button" class="btn btn-y" id="payNow">
                <?= $ico('<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/>') ?>Pay Now
            </button>
        </div>
    </section>

    <!-- Step 4: Pay -->
    <section class="step" data-step="4">
        <div class="card center">
            <div id="payConnecting">
                <div class="spin spin-lg"></div>
                <h2>Connecting to secure gateway…</h2>
                <p class="sub">Please don't close or refresh this page.</p>
            </div>

            <div id="paySuccess" hidden>
                <div class="big-ico ok"><?= $ico('<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>') ?></div>
                <h2>Payment successful</h2>
                <p class="sub" id="okSub"></p>
                <div class="panel receipt">
                    <div class="r-row"><span>Reference number</span><b class="mono" id="okRef"></b></div>
                    <div class="r-row"><span>Date &amp; time</span><span id="okDate"></span></div>
                    <div class="r-row paid"><b>Amount paid</b><strong id="okAmt"></strong></div>
                </div>
                <div class="end-btns">
                    <button type="button" class="btn btn-y" id="dlReceipt">
                        <?= $ico('<path d="M12 4v11M7 11l5 5 5-5M5 20h14"/>') ?>Download receipt
                    </button>
                    <button type="button" class="btn btn-o" id="toHome">Back to dashboard</button>
                </div>
            </div>

            <div id="payFailed" hidden>
                <div class="big-ico bad"><?= $ico('<circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/>') ?></div>
                <h2>Payment failed</h2>
                <p class="sub" id="failMsg"></p>
                <div class="end-btns">
                    <button type="button" class="btn btn-y" id="retryPay">Try again</button>
                    <button type="button" class="btn btn-o" id="failBack">Back to summary</button>
                </div>
            </div>
        </div>
    </section>

</main>

<script src="<?= $e($asset('assets/js/payment.js')) ?>"></script>
<<<<<<< Updated upstream
<script>
// Mirror the (hidden) stepper state into the mobile header, without touching payment.js.
=======
<script nonce="<?= $e($cspNonce ?? '') ?>">
// Mirror the (hidden) 3-step stepper state into the mobile header.
>>>>>>> Stashed changes
(function () {
    var info = [['Verify', 'Next: Period'], ['Period', 'Next: Summary'], ['Summary', 'Next: Pay'], ['Pay', 'Final step']];
    var items = document.querySelectorAll('#stepper .st');
    function sync() {
        var n = 0;
        items.forEach(function (li, i) { if (li.classList.contains('is-active')) n = i; });
        document.getElementById('mStepNo').textContent = 'Step ' + (n + 1) + ' of 4';
        document.getElementById('mBar').style.width = ((n + 1) * 25) + '%';
        document.getElementById('mLabel').textContent = info[n][0];
        document.getElementById('mNext').textContent = info[n][1];
        document.body.setAttribute('data-step', n + 1);
    }
    var mo = new MutationObserver(sync);
    items.forEach(function (li) { mo.observe(li, { attributes: true, attributeFilter: ['class'] }); });
    sync();
})();
</script>
</body>
</html>
