/**
 * SwiftDrive Rentals - Vanilla JavaScript (ES6)
 * Negombo, Sri Lanka
 */

document.addEventListener('DOMContentLoaded', () => {
    initNavbarScrollEffect();
    initWelcomeBanner();
    initHeroSlider();
    initSearchFormValidation();
    initBranchPicker();
    initDateValidationAndCalculation();
    initCategoryFilters();
    initLiveRateEstimator();
    initRatesBroadcastSync();
});

function initNavbarScrollEffect() {
    const navbar = document.querySelector('nav.navbar.sticky-top, header .navbar');
    if (!navbar) return;
    const toggleScrolled = () => navbar.classList.toggle('is-scrolled', window.scrollY > 12);
    toggleScrolled();
    window.addEventListener('scroll', toggleScrolled, { passive: true });
}

function initWelcomeBanner() {
    const alertEl = document.querySelector('.flash-banner-wrap .alert, .alert-success.alert-dismissible, .alert-success');
    if (!alertEl) return;
    const wrap = alertEl.closest('.flash-banner-wrap');
    const closeBtn = alertEl.querySelector('.btn-close, [data-bs-dismiss="alert"]');
    const dismiss = () => {
        if (alertEl.dataset.dismissing === '1') return;
        alertEl.dataset.dismissing = '1';
        alertEl.style.transition = 'opacity 0.25s ease, transform 0.25s ease';
        alertEl.style.opacity = '0';
        alertEl.style.transform = 'translateY(-6px)';
        setTimeout(() => {
            alertEl.remove();
            if (wrap && wrap.children.length === 0) wrap.remove();
        }, 260);
    };
    if (closeBtn) closeBtn.addEventListener('click', (e) => { e.preventDefault(); dismiss(); });
    setTimeout(dismiss, 4500);
}

function initSearchFormValidation() {
    const searchForm = document.getElementById('fleet_search_form');
    if (!searchForm) return;
    const pickupInput = document.getElementById('search_pickup_date');
    const returnInput = document.getElementById('search_return_date');
    const alertContainer = document.getElementById('search_alert_container');

    function showError(message) {
        if (!alertContainer) { alert(message); return; }
        alertContainer.innerHTML = `<div class="alert alert-danger alert-dismissible fade show d-flex align-items-center shadow-sm rounded-3 mt-3 mb-0 border-danger-subtle" role="alert"><i class="bi bi-exclamation-triangle-fill fs-5 me-2 text-danger flex-shrink-0"></i><div class="small fw-semibold flex-grow-1">${message}</div><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>`;
        alertContainer.classList.remove('d-none');
        alertContainer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    function clearError() {
        if (alertContainer) { alertContainer.innerHTML = ''; alertContainer.classList.add('d-none'); }
    }
    if (pickupInput && returnInput) {
        pickupInput.addEventListener('change', () => {
            if (returnInput.value && returnInput.value < pickupInput.value) returnInput.min = pickupInput.value;
            clearError();
        });
        returnInput.addEventListener('change', clearError);
    }
    searchForm.addEventListener('submit', (e) => {
        if (!pickupInput || !returnInput) return;
        const pVal = pickupInput.value, rVal = returnInput.value;
        if (!pVal || !rVal) { e.preventDefault(); showError('Please select both a pick-up date and return date for your trip.'); return false; }
        if (rVal < pVal) { e.preventDefault(); showError('Invalid rental duration: Return date cannot be earlier than pick-up date.'); return false; }
        clearError();
        return true;
    });
}

function initBranchPicker() {
    const branchBoxes = document.querySelectorAll('.branch-radio-box');
    const branchHiddenInput = document.getElementById('selected_branch_input');
    if (!branchBoxes.length) return;
    branchBoxes.forEach(box => {
        box.addEventListener('click', () => {
            branchBoxes.forEach(b => b.classList.remove('selected'));
            box.classList.add('selected');
            if (branchHiddenInput) branchHiddenInput.value = box.getAttribute('data-branch');
        });
    });
}

function initDateValidationAndCalculation() {
    const pickupInput = document.getElementById('pickup_date');
    const returnInput = document.getElementById('return_date');
    const conflictAlert = document.getElementById('conflict_alert');
    const conflictVehicleName = document.getElementById('conflict_vehicle_name');
    const totalDaysDisplay = document.getElementById('total_days_display');
    const totalCostDisplay = document.getElementById('total_cost_display');
    const submitBtn = document.getElementById('btn_submit_booking');
    if (!pickupInput || !returnInput) return;

    function checkDates() {
        const pickupVal = pickupInput.value;
        const returnVal = returnInput.value;
        if (!pickupVal || !returnVal) { if (conflictAlert) conflictAlert.classList.add('d-none'); return; }
        const pUtc = Date.parse(pickupVal + 'T00:00:00Z');
        const rUtc = Date.parse(returnVal + 'T00:00:00Z');
        if (Number.isNaN(pUtc) || Number.isNaN(rUtc)) return;
        if (rUtc < pUtc) {
            if (conflictAlert) {
                conflictAlert.classList.remove('d-none');
                if (conflictVehicleName) conflictVehicleName.innerText = 'Return date cannot be earlier than pickup date.';
            }
            if (submitBtn) submitBtn.disabled = true;
            return;
        }
        const diffDays = Math.max(1, Math.round((rUtc - pUtc) / 86400000));
        if (totalDaysDisplay) totalDaysDisplay.innerText = `${diffDays} Day${diffDays > 1 ? 's' : ''}`;
        const dailyRateEl = document.getElementById('vehicle_daily_rate');
        if (dailyRateEl && totalCostDisplay) {
            const dailyRate = parseFloat(dailyRateEl.value) || 0;
            const weeklyRate = parseFloat(document.getElementById('vehicle_weekly_rate')?.value || (dailyRate * 6));
            const total = diffDays >= 7 ? (Math.floor(diffDays / 7) * weeklyRate) + ((diffDays % 7) * dailyRate) : diffDays * dailyRate;
            totalCostDisplay.innerText = 'LKR ' + total.toLocaleString('en-US');
        }
        if (conflictAlert) conflictAlert.classList.add('d-none');
        if (submitBtn) submitBtn.disabled = false;
    }
    pickupInput.addEventListener('change', checkDates);
    returnInput.addEventListener('change', checkDates);
    checkDates();
}

function initCategoryFilters() {
    const filterPills = document.querySelectorAll('.js-filter-pill');
    const vehicleCards = document.querySelectorAll('.js-vehicle-item');
    const countDisplay = document.getElementById('fleet_count_display');
    if (!filterPills.length || !vehicleCards.length) return;
    filterPills.forEach(pill => {
        pill.addEventListener('click', (e) => {
            e.preventDefault();
            filterPills.forEach(p => p.classList.remove('active'));
            pill.classList.add('active');
            const selectedCategory = pill.getAttribute('data-category');
            let visibleCount = 0;
            vehicleCards.forEach(card => {
                const cardCat = card.getAttribute('data-category');
                card.classList.remove('is-revealed');
                if (selectedCategory === 'all' || cardCat === selectedCategory) {
                    card.style.display = '';
                    void card.offsetWidth;
                    card.classList.add('is-revealed');
                    visibleCount++;
                } else {
                    card.style.display = 'none';
                }
            });
            if (countDisplay) countDisplay.innerText = `Showing ${visibleCount} vehicle${visibleCount !== 1 ? 's' : ''}`;
        });
    });
}

function initLiveRateEstimator() {
    const dailyEl = document.getElementById('est_daily_rate');
    const daysEl = document.getElementById('est_days');
    const kmEl = document.getElementById('est_km_driven');
    const lateEl = document.getElementById('est_late_hours');
    const cdwEl = document.getElementById('est_super_cdw');
    const baseOut = document.getElementById('est_base_out');
    const feesOut = document.getElementById('est_fees_out');
    const depOut = document.getElementById('est_deposit_out');
    if (!dailyEl || !daysEl || !kmEl || !lateEl || !baseOut || !feesOut || !depOut) return;

    const rates = window.SWIFTDRIVE_ACTIVE_RATES || {};
    const freeKmPerDay = Number(rates.free_km_per_day ?? 150);
    const extraKmRate = Number(rates.extra_km_rate_lkr ?? 65);
    const lateRate = Number(rates.late_penalty_per_hour ?? 1200);
    const cdwDaily = Number(rates.super_cdw_daily_lkr ?? 2500);
    const depositPct = Number(rates.deposit_rate_pct ?? 20);

    const fmt = (n) => 'LKR ' + Math.round(Math.max(0, n)).toLocaleString('en-US');

    function recalc() {
        const daily = Math.max(0, Number(dailyEl.value) || 0);
        const days = Math.max(1, Number(daysEl.value) || 1);
        const km = Math.max(0, Number(kmEl.value) || 0);
        const lateHrs = Math.max(0, Number(lateEl.value) || 0);
        const cdw = (cdwEl && cdwEl.checked) ? (days * cdwDaily) : 0;

        const base = days * daily;
        const extraKm = Math.max(0, km - (days * freeKmPerDay));
        const kmFee = extraKm * extraKmRate;
        const lateFee = lateHrs * lateRate;
        const deposit = (base * depositPct) / 100;

        baseOut.textContent = fmt(base + cdw);
        feesOut.textContent = fmt(kmFee + lateFee);
        depOut.textContent = fmt(deposit);
    }

    [dailyEl, daysEl, kmEl, lateEl, cdwEl].forEach(el => {
        if (el) el.addEventListener('input', recalc);
        if (el && el.type === 'checkbox') el.addEventListener('change', recalc);
    });
    recalc();
}

function initRatesBroadcastSync() {
    const badge = document.getElementById('ratesSyncBadge');
    const markUpdated = () => {
        if (!badge) return;
        badge.className = 'badge bg-warning-subtle text-dark border px-3 py-2 rounded-pill';
        badge.innerHTML = '<i class="bi bi-arrow-clockwise me-1"></i> Rates Updated in Admin — Reloading...';
        setTimeout(() => window.location.reload(), 900);
    };
    if ('BroadcastChannel' in window) {
        const ch = new BroadcastChannel('swiftdrive_rates_v1');
        ch.onmessage = (ev) => {
            if (ev && ev.data && ev.data.type === 'rates_updated') markUpdated();
        };
    }
    window.addEventListener('storage', (ev) => {
        if (ev.key === 'swiftdrive_rates_updated_at') markUpdated();
    });
}

function initHeroSlider() {
    const heroCarousel = document.getElementById('heroSliderCarousel');
    if (!heroCarousel) return;
    const INTERVAL_MS = 5000, TRANSITION_GUARD_MS = 1200;
    const items = Array.from(heroCarousel.querySelectorAll('.carousel-item'));
    const indicators = Array.from(heroCarousel.querySelectorAll('.hero-slider-indicators button'));
    if (items.length <= 1) return;
    heroCarousel.setAttribute('data-bs-pause', 'false');
    heroCarousel.setAttribute('data-bs-ride', 'false');
    const CarouselCtor = (window.bootstrap && window.bootstrap.Carousel) ? window.bootstrap.Carousel : null;
    let bsCarousel = null;
    if (CarouselCtor) {
        const existing = CarouselCtor.getInstance(heroCarousel);
        if (existing) existing.dispose();
        bsCarousel = new CarouselCtor(heroCarousel, { interval: INTERVAL_MS, ride: false, pause: false, wrap: true });
        bsCarousel.pause();
    }
    let lastAdvanceAt = Date.now(), isTransitioning = false, transitionStartedAt = 0, transitionGuardTimer = null;
    const getActiveIndex = () => Math.max(0, items.findIndex(el => el.classList.contains('active')));
    const syncIndicators = (activeIdx) => indicators.forEach((btn, idx) => {
        const isActive = idx === activeIdx;
        btn.classList.toggle('active', isActive);
        if (isActive) btn.setAttribute('aria-current', 'true'); else btn.removeAttribute('aria-current');
    });
    const releaseTransitionLock = (shouldSync = true) => {
        if (transitionGuardTimer) { clearTimeout(transitionGuardTimer); transitionGuardTimer = null; }
        isTransitioning = false; transitionStartedAt = 0; lastAdvanceAt = Date.now();
        if (shouldSync) syncIndicators(getActiveIndex());
    };
    const armTransitionLock = () => {
        isTransitioning = true; transitionStartedAt = Date.now();
        if (transitionGuardTimer) clearTimeout(transitionGuardTimer);
        transitionGuardTimer = setTimeout(() => releaseTransitionLock(true), TRANSITION_GUARD_MS);
    };
    const canAdvance = () => {
        if (document.hidden) return false;
        if (isTransitioning) {
            if (transitionStartedAt && (Date.now() - transitionStartedAt) >= TRANSITION_GUARD_MS) { releaseTransitionLock(true); return true; }
            return false;
        }
        return true;
    };
    const advanceSlide = () => {
        if (!canAdvance()) return;
        armTransitionLock();
        if (bsCarousel) bsCarousel.next();
        else {
            const currentIdx = getActiveIndex(), nextIdx = (currentIdx + 1) % items.length;
            items[currentIdx].classList.remove('active'); items[nextIdx].classList.add('active');
            releaseTransitionLock(false); syncIndicators(nextIdx);
        }
    };
    indicators.forEach((btn, idx) => btn.addEventListener('click', (e) => {
        e.preventDefault();
        if (idx === getActiveIndex()) { lastAdvanceAt = Date.now(); return; }
        if (!canAdvance()) return;
        armTransitionLock();
        if (bsCarousel) bsCarousel.to(idx);
        else { items.forEach((el, i) => el.classList.toggle('active', i === idx)); releaseTransitionLock(false); syncIndicators(idx); }
    }));
    heroCarousel.addEventListener('slid.bs.carousel', () => releaseTransitionLock(true));
    setInterval(() => { if (!document.hidden && (Date.now() - lastAdvanceAt) >= INTERVAL_MS) advanceSlide(); }, 500);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) releaseTransitionLock(true); });
    window.addEventListener('scroll', () => { if (!document.hidden && (Date.now() - lastAdvanceAt) >= INTERVAL_MS) advanceSlide(); }, { passive: true });
}

(function initSmoothPageTransitions() {
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    document.addEventListener('click', (e) => {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        const link = e.target.closest('a[href]');
        if (!link || (link.target && link.target !== '_self') || link.hasAttribute('download') || link.getAttribute('data-bs-toggle')) return;
        const rawHref = link.getAttribute('href') || '';
        if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('javascript:') || rawHref.startsWith('mailto:')) return;
        let targetUrl;
        try { targetUrl = new URL(link.href, window.location.href); } catch (_) { return; }
        if (targetUrl.origin !== window.location.origin) return;
        if (targetUrl.pathname === window.location.pathname && targetUrl.search === window.location.search) return;
        if ('CSSViewTransitionRule' in window) return;
        const mainEl = document.querySelector('main.main-content');
        if (!mainEl) return;
        e.preventDefault();
        mainEl.classList.add('is-leaving');
        setTimeout(() => { window.location.href = targetUrl.href; }, 140);
    });
    window.addEventListener('pageshow', () => {
        const mainEl = document.querySelector('main.main-content');
        if (mainEl) mainEl.classList.remove('is-leaving');
    });
})();
