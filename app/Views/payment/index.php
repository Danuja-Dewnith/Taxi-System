<?php
/**
 * Driver Payment view (4-step NIC verification & fee payment, no login required).
 *
 * @var string $csrf
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrf = $csrf ?? ($csrfToken ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= $e($csrf) ?>">
    <title>Driver Payment | MeterGo</title>
    <link rel="stylesheet" href="<?= $e($asset('assets/css/payment.css')) ?>">
</head>
<body class="pay-page" id="pay-app" data-base="<?= $e($url('/pay')) ?>" data-home="<?= $e($url('/')) ?>">

<header class="pay-head">
    <div class="pay-head-in">
        <div class="pay-top">
            <a class="brand" href="<?= $e($url('/')) ?>">
                <span class="brand-logo">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 17H3v-5l2-5h14l2 5v5h-2"/><circle cx="7.5" cy="17" r="1.8"/><circle cx="16.5" cy="17" r="1.8"/><path d="M3 12h18M10 4h4"/></svg>
                </span>
                <span class="brand-name">MeterGo</span>
            </a>
            <div class="pay-top-right">
                <span class="pill-tag">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/></svg>
                    Driver Payment
                </span>
                <a class="pay-home-link" href="<?= $e($url('/')) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/></svg>
                    Home
                </a>
            </div>
        </div>

        <ol class="stepper" id="stepper">
            <?php foreach (['Verify', 'Period', 'Summary', 'Pay'] as $i => $label): ?>
                <li class="st<?= $i === 0 ? ' is-active' : '' ?>">
                    <span class="dot"><span class="num"><?= $i + 1 ?></span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg>
                    </span>
                    <span class="lbl"><?= $label ?></span>
                </li>
            <?php endforeach; ?>
        </ol>
    </div>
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
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.5-1.5 1.7-2 3-2s2.5.5 3 2M15 10h3M15 14h3"/></svg>
                    <input id="nic" type="text" inputmode="text" autocomplete="off" maxlength="14"
                           placeholder="e.g. 199421801452 or 881234567V">
                </div>
                <button type="button" class="btn btn-navy" id="nicBtn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                    <span>Check details</span>
                </button>
            </div>
            <p class="hint" id="nicHint">Supports old 9-digit + V/X and new 12-digit NIC formats · Demo NICs: <code class="mono">199421801452</code>, <code class="mono">881234567V</code></p>
            <p class="err" id="nicErr" role="alert"></p>

            <div id="nicResult" hidden></div>
        </div>
    </section>

    <!-- Step 2: Period -->
    <section class="step" data-step="2">
        <div class="card">
            <div class="card-head">
                <div>
                    <h1>Choose payment period</h1>
                    <p class="sub" id="monthSub"></p>
                </div>
                <div class="seg" id="yearToggle"></div>
            </div>

            <div class="months" id="monthGrid"></div>

            <ul class="legend">
                <li><i class="lg lg-sel"></i>Selected</li>
                <li><i class="lg lg-paid"></i>Already paid</li>
                <li><i class="lg lg-exp"></i>Expired</li>
                <li><i class="lg lg-off"></i>Unavailable</li>
            </ul>

            <div class="bar">
                <div>
                    <div class="bar-top" id="periodCount">No months selected</div>
                    <div class="bar-amt" id="periodTotal">LKR 0.00</div>
                </div>
                <div class="bar-btns">
                    <button type="button" class="btn btn-o" id="periodBack">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M11 6l-6 6 6 6"/></svg>Back
                    </button>
                    <button type="button" class="btn btn-y" id="periodNext" disabled>
                        Continue<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </button>
                </div>
            </div>
        </div>
    </section>

    <!-- Step 3: Summary -->
    <section class="step" data-step="3">
        <div class="card">
            <h1 class="h-sm">Review your payment</h1>
            <p class="sub">Confirm your vehicle owner details, selected months, and total fee before proceeding.</p>

            <div class="panel" id="sumDriver"></div>

            <div class="lbl-sm sec">Payment breakdown</div>
            <div id="sumLines"></div>
            <div class="total"><span>Total payable</span><strong id="sumTotal"></strong></div>

            <p class="err" id="sumErr" role="alert"></p>
            <div class="row-btns">
                <button type="button" class="btn btn-o btn-sm" id="sumBack">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M11 6l-6 6 6 6"/></svg>Back
                </button>
                <button type="button" class="btn btn-y" id="payNow">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/></svg>Pay Now
                </button>
            </div>
            <p class="note">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/></svg>
                256-bit SSL encrypted · Secure Sri Lankan bank gateway
            </p>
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
                <div class="big-ico ok"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/></svg></div>
                <h2>Payment successful</h2>
                <p class="sub" id="okSub"></p>
                <div class="panel receipt">
                    <div class="r-row"><span>Reference number</span><b class="mono" id="okRef"></b></div>
                    <div class="r-row"><span>Date &amp; time</span><span id="okDate"></span></div>
                    <div class="r-row paid"><b>Amount paid</b><strong id="okAmt"></strong></div>
                </div>
                <div class="row-btns">
                    <button type="button" class="btn btn-y" id="dlReceipt">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v11M7 11l5 5 5-5M5 20h14"/></svg>Download receipt
                    </button>
                    <button type="button" class="btn btn-o" id="toHome">Back to dashboard</button>
                </div>
            </div>

            <div id="payFailed" hidden>
                <div class="big-ico bad"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/></svg></div>
                <h2>Payment failed</h2>
                <p class="sub" id="failMsg"></p>
                <div class="row-btns">
                    <button type="button" class="btn btn-y" id="retryPay">Try again</button>
                    <button type="button" class="btn btn-o" id="failBack">Back to summary</button>
                </div>
            </div>
        </div>
    </section>

</main>

<script src="<?= $e($asset('assets/js/payment.js')) ?>"></script>
</body>
</html>