/**
 * SwiftDrive Rentals - Merged Staff Inspection & Live Penalty Calculator (v8)
 * Merges:
 * - staff_calculator_patch.js (live /includes/api_rates.php polling, rules banner, EV fuel exemption)
 * - staff_rates_sync.js (6:00 PM cutoff normalization, completed bookings in dropdown)
 * - staff-inspection.js (telemetry sync, condition fee, penalty breakdown)
 *
 * Root-cause fix for the 6:00 PM late-penalty bug:
 * - Always resolves scheduled return cutoff from the selected booking's return_date
 *   at 18:00:00 (normalizing 00:00, 04:30, 05:00 defaults) instead of using a stale
 *   or earlier-day data-scheduled-return timestamp.
 */
(() => {
    const DEFAULT_RATES = {
        free_km_per_day: 100,
        extra_km_rate_lkr: 60,
        fuel_penalty_per_pct_lkr: 350,
        grace_period_mins: 60,
        late_penalty_per_hour_lkr: 1500,
        super_cdw_per_day_lkr: 2500,
        deposit_rate_pct: 20,
    };

    const bootCfg = window.SWIFTDRIVE_STAFF_CFG || {};
    const state = {
        rates: Object.assign({}, DEFAULT_RATES, {
            free_km_per_day: Number(bootCfg.freeKmPerDay ?? DEFAULT_RATES.free_km_per_day),
            extra_km_rate_lkr: Number(bootCfg.extraKmRate ?? DEFAULT_RATES.extra_km_rate_lkr),
            fuel_penalty_per_pct_lkr: Number(bootCfg.fuelRate ?? DEFAULT_RATES.fuel_penalty_per_pct_lkr),
            grace_period_mins: Number(bootCfg.graceMins ?? DEFAULT_RATES.grace_period_mins),
            late_penalty_per_hour_lkr: Number(bootCfg.latePerHr ?? DEFAULT_RATES.late_penalty_per_hour_lkr),
        }),
        isEv: false,
    };

    function fmtLkr(val) {
        return 'LKR ' + Math.round(Number(val) || 0).toLocaleString('en-US');
    }

    function normalizeCutoffTime(timeStr) {
        const t = String(timeStr || '').trim();
        if (
            !t ||
            t === '00:00' || t === '00:00:00' ||
            t === '04:30' || t === '04:30:00' ||
            t === '05:00' || t === '05:00:00'
        ) {
            return '18:00:00';
        }
        return t.length === 5 ? `${t}:00` : t;
    }

    function scheduledReturnStr(returnDate, returnTime) {
        const d = String(returnDate || '').slice(0, 10);
        if (!d) return '';
        return `${d} ${normalizeCutoffTime(returnTime)}`;
    }

    function parseLocalDateTimeMs(str) {
        if (!str) return NaN;
        const s = String(str).trim();
        const dateOnly = s.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (dateOnly) {
            return new Date(
                Number(dateOnly[1]),
                Number(dateOnly[2]) - 1,
                Number(dateOnly[3]),
                18, 0, 0
            ).getTime();
        }
        const m = s.match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?/);
        if (m) {
            return new Date(
                Number(m[1]),
                Number(m[2]) - 1,
                Number(m[3]),
                Number(m[4]),
                Number(m[5]),
                Number(m[6] || 0)
            ).getTime();
        }
        const parsed = Date.parse(s);
        return Number.isNaN(parsed) ? NaN : parsed;
    }

    function getBookingSelect() {
        return document.getElementById('insp_booking_id')
            || document.querySelector('select[name="booking_id"], #booking_id');
    }

    function isEvFromOption(opt) {
        if (!opt) return false;
        const meta = `${opt.dataset.category || ''} ${opt.dataset.fuelType || ''} ${opt.textContent || ''}`.toLowerCase();
        return /\b(ev|electric|tesla|leaf|ioniq|taycan)\b/.test(meta);
    }

    function getElements() {
        const bookingSel = getBookingSelect();
        return {
            bookingSel,
            stageSel: document.getElementById('insp_stage') || document.querySelector('[name="inspection_stage"]'),
            pickupOdo: document.getElementById('insp_pickup_odo') || document.querySelector('[name="pickup_odometer"]'),
            returnOdo: document.getElementById('insp_return_odo') || document.querySelector('[name="return_odometer"]'),
            fuelPickup: document.getElementById('insp_fuel_pickup') || document.querySelector('[name="fuel_level_pickup"], #pickup_fuel'),
            fuelReturn: document.getElementById('insp_fuel_return') || document.querySelector('[name="fuel_level_return"], #return_fuel'),
            actualReturn: document.getElementById('insp_actual_return') || document.querySelector('[name="actual_return_at"]'),
            condType: document.getElementById('insp_condition_type') || document.querySelector('[name="condition_type"]'),
            condFee: document.getElementById('insp_condition_fee') || document.querySelector('[name="condition_penalty_lkr"]'),
            recipientPreview: document.getElementById('invoice_recipient_preview'),
        };
    }

    function updateRulesBanner() {
        const r = state.rates;
        const banner = document.querySelector('[data-rates-banner], .settlement-rules-line, .rules-line');
        if (!banner) return;
        banner.textContent =
            `Rules: ${r.free_km_per_day} km/day free • LKR ${Number(r.extra_km_rate_lkr).toLocaleString('en-US')}/extra km • ` +
            (state.isEv ? 'EV: No fuel penalty • ' : `LKR ${Number(r.fuel_penalty_per_pct_lkr).toLocaleString('en-US')}/fuel % • `) +
            `${r.grace_period_mins}m grace • LKR ${Number(r.late_penalty_per_hour_lkr).toLocaleString('en-US')}/hr late`;
    }

    function applyEvFuelState(els) {
        const { fuelPickup, fuelReturn } = els;
        const fuelRow = document.querySelector('[data-penalty-row="fuel"], .fuel-penalty-row');
        const pWrap = fuelPickup?.closest('.col-md-3, .col-md-6, .mb-3');
        const rWrap = fuelReturn?.closest('.col-md-3, .col-md-6, .mb-3');

        if (fuelPickup) fuelPickup.disabled = state.isEv;
        if (fuelReturn) fuelReturn.disabled = state.isEv;
        if (pWrap) pWrap.style.display = state.isEv ? 'none' : '';
        if (rWrap) rWrap.style.display = state.isEv ? 'none' : '';
        if (fuelRow) fuelRow.style.display = state.isEv ? 'none' : '';
    }

    function computeDays(opt) {
        const pStr = opt?.dataset.pickupDate;
        const rStr = opt?.dataset.returnDate;
        if (pStr && rStr) {
            const pMs = Date.parse(pStr.slice(0, 10) + 'T00:00:00Z');
            const rMs = Date.parse(rStr.slice(0, 10) + 'T00:00:00Z');
            if (!Number.isNaN(pMs) && !Number.isNaN(rMs) && rMs > pMs) {
                return Math.max(1, Math.round((rMs - pMs) / 86400000));
            }
        }
        return Math.max(1, Number(opt?.dataset.days || opt?.dataset.totalDays || 1));
    }

    function getInvoiceModeLabel() {
        const checked = document.querySelector('input[name="invoice_delivery_mode"]:checked');
        if (!checked) return 'Email + PDF';
        if (checked.value === 'whatsapp_sms') return 'WhatsApp / SMS';
        if (checked.value === 'portal_download') return 'Customer Portal';
        return 'Email + PDF';
    }

    function syncRecipient(els) {
        const opt = els.bookingSel?.options[els.bookingSel.selectedIndex];
        if (!opt || !els.recipientPreview) return;
        const checked = document.querySelector('input[name="invoice_delivery_mode"]:checked');
        const mode = checked ? checked.value : 'email_pdf';
        els.recipientPreview.textContent =
            mode === 'whatsapp_sms' ? (opt.dataset.phone || 'Customer Phone') : (opt.dataset.email || 'Customer Email');
    }

    function syncBookingFields(forceOverwrite = false) {
        const els = getElements();
        const opt = els.bookingSel?.options[els.bookingSel.selectedIndex];
        if (!opt) return;
        const curBid = String(els.bookingSel?.value || '');
        if (!forceOverwrite && window.SWIFTDRIVE_DRAFT_LOCKED_BOOKING === curBid) {
            state.isEv = isEvFromOption(opt);
            applyEvFuelState(els);
            recalcPenalty();
            return;
        }

        state.isEv = isEvFromOption(opt);
        applyEvFuelState(els);

        if (els.pickupOdo && opt.dataset.pickupOdo !== undefined && opt.dataset.pickupOdo !== '') {
            els.pickupOdo.value = Number(opt.dataset.pickupOdo || 0);
        }
        if (els.returnOdo && opt.dataset.returnOdo !== undefined && opt.dataset.returnOdo !== '') {
            els.returnOdo.value = Number(opt.dataset.returnOdo || 0);
        }
        if (els.fuelPickup && opt.dataset.fuelPickup !== undefined && opt.dataset.fuelPickup !== '') {
            els.fuelPickup.value = Number(opt.dataset.fuelPickup || 100);
        }
        if (els.fuelReturn && opt.dataset.fuelReturn !== undefined && opt.dataset.fuelReturn !== '') {
            els.fuelReturn.value = Number(opt.dataset.fuelReturn || 100);
        }
        if (els.actualReturn && opt.dataset.actualReturn) {
            els.actualReturn.value = opt.dataset.actualReturn;
        }
        if (els.condFee && opt.dataset.damageFee !== undefined && opt.dataset.damageFee !== '') {
            els.condFee.value = Number(opt.dataset.damageFee || 0);
        }
        recalcPenalty();
    }

    function calcLatePenalty(returnDate, actualReturnVal, customRates) {
        const r = Object.assign({}, state.rates, customRates || {});
        const cutoffStr = scheduledReturnStr(returnDate, '18:00:00');
        const cutoffMs = parseLocalDateTimeMs(cutoffStr);
        const actualMs = parseLocalDateTimeMs(actualReturnVal);

        if (Number.isNaN(cutoffMs) || Number.isNaN(actualMs)) {
            return { lateMinutes: 0, billableMinutes: 0, billableHours: 0, penaltyLkr: 0, cutoffStr };
        }

        const diffMins = (actualMs - cutoffMs) / 60000;
        const graceMins = Math.max(0, Number(r.grace_period_mins ?? 60));
        const ratePerHr = Math.max(0, Number(r.late_penalty_per_hour_lkr ?? 1500));

        if (diffMins <= graceMins) {
            return { lateMinutes: Math.max(0, diffMins), billableMinutes: 0, billableHours: 0, penaltyLkr: 0, cutoffStr };
        }

        const billableMinutes = diffMins - graceMins;
        const billableHours = Math.ceil(billableMinutes / 60);
        return {
            lateMinutes: Math.round(diffMins),
            billableMinutes: Math.round(billableMinutes),
            billableHours,
            penaltyLkr: billableHours * ratePerHr,
            cutoffStr,
        };
    }

    function recalcPenalty() {
        const els = getElements();
        const opt = els.bookingSel?.options[els.bookingSel.selectedIndex];
        state.isEv = isEvFromOption(opt);
        applyEvFuelState(els);
        updateRulesBanner();

        const days = computeDays(opt);
        const baseTotal = Math.max(0, Number(opt?.dataset.base || opt?.dataset.baseAmount || 0));
        const stageVal = String(els.stageSel?.value || 'return').toLowerCase();
        const isReturn = stageVal === 'return' || stageVal.includes('return') || stageVal.includes('settlement');

        const pOdo = Math.max(0, Number(els.pickupOdo?.value || 0));
        const rOdo = Math.max(0, Number(els.returnOdo?.value || 0));
        const kmDriven = rOdo > pOdo ? (rOdo - pOdo) : 0;
        const freeKm = Math.round(days * Number(state.rates.free_km_per_day ?? 100));
        const extraKm = (isReturn && rOdo > 0 && kmDriven > freeKm) ? Math.ceil(kmDriven - freeKm) : 0;
        const mileageChg = extraKm * Number(state.rates.extra_km_rate_lkr ?? 60);

        const fPick = Math.max(0, Math.min(100, Number(els.fuelPickup?.value ?? 100)));
        const fRet = Math.max(0, Math.min(100, Number(els.fuelReturn?.value ?? 100)));
        const fuelDeficit = (isReturn && !state.isEv) ? Math.max(0, fPick - fRet) : 0;
        const fuelChg = fuelDeficit * Number(state.rates.fuel_penalty_per_pct_lkr ?? 350);

        let lateChg = 0;
        const dueDate = opt?.dataset.returnDate || opt?.dataset.scheduledReturn || '';
        if (isReturn && dueDate && els.actualReturn?.value) {
            lateChg = calcLatePenalty(dueDate, els.actualReturn.value, state.rates).penaltyLkr;
        }

        const condChg = Math.max(0, Number(els.condFee?.value || 0));
        const extraTotal = mileageChg + fuelChg + lateChg + condChg;

        const setText = (id, text) => {
            const el = document.getElementById(id);
            if (el) el.textContent = text;
        };
        setText('calc_days_badge', days + 'd');
        setText('calc_mileage_lkr', fmtLkr(mileageChg));
        setText('calc_fuel_lkr', fmtLkr(fuelChg));
        setText('calc_late_lkr', fmtLkr(lateChg));
        setText('calc_condition_lkr', fmtLkr(condChg));
        setText('calc_extra_total', fmtLkr(extraTotal));
        setText('calc_revised_total', fmtLkr(baseTotal + extraTotal));
        setText('calc_invoice_type', getInvoiceModeLabel());
        syncRecipient(els);
    }

    function populateBookingSelect(selectEl, bookings, opts = {}) {
        if (!selectEl || !Array.isArray(bookings)) return;
        const includeCompleted = opts.includeCompleted !== false;
        const prevVal = String(selectEl.value || '');
        const rows = bookings.filter((b) => {
            const st = String(b.booking_status || b.status || '').toLowerCase();
            return st === 'completed' ? includeCompleted : true;
        });

        selectEl.innerHTML = '';
        rows.forEach((b) => {
            const id = b.id ?? b.booking_id ?? '';
            const ref = b.booking_ref ?? b.ref ?? '';
            const st = String(b.booking_status || b.status || '').toLowerCase();
            const retDate = String(b.return_date || '').slice(0, 10);
            const opt = document.createElement('option');
            opt.value = String(id);
            opt.dataset.pickupDate = String(b.pickup_date || '').slice(0, 10);
            opt.dataset.returnDate = retDate;
            opt.dataset.returnTime = '18:00:00';
            opt.dataset.pickupOdo = String(b.pickup_odometer ?? 0);
            opt.dataset.returnOdo = String(b.return_odometer ?? 0);
            opt.dataset.fuelPickup = String(b.fuel_level_pickup ?? 100);
            opt.dataset.fuelReturn = String(b.fuel_level_return ?? 100);
            opt.dataset.totalDays = String(b.total_days ?? 1);
            opt.dataset.baseAmount = String(b.base_amount ?? b.total_amount ?? 0);
            opt.dataset.category = String(b.category || '');
            opt.dataset.fuelType = String(b.fuel_type || '');
            opt.dataset.email = String(b.email || '');
            opt.dataset.phone = String(b.phone || '');
            opt.textContent = `#${id} — ${ref}` + (st === 'completed' ? ' (Completed)' : '') + (retDate ? ` • Due ${retDate}` : '');
            selectEl.appendChild(opt);
        });

        if (prevVal && Array.from(selectEl.options).some((o) => o.value === prevVal)) {
            selectEl.value = prevVal;
        }
        syncBookingFields();
    }

    async function pollRates() {
        try {
            const res = await fetch('../includes/api_rates.php?_=' + Date.now(), { cache: 'no-store' });
            if (!res.ok) return;
            const data = await res.json();
            if (data && data.ok && data.rates) {
                state.rates = Object.assign({}, state.rates, data.rates);
                updateRulesBanner();
                recalcPenalty();
                document.dispatchEvent(new CustomEvent('swiftdrive:rates-updated', { detail: state }));
            }
        } catch (_) {}
    }

    document.addEventListener('DOMContentLoaded', () => {
        const els = getElements();
        syncBookingFields();
        updateRulesBanner();
        pollRates();
        setInterval(pollRates, 5000);

        els.bookingSel?.addEventListener('change', () => syncBookingFields(true));
        els.condType?.addEventListener('change', () => {
            const opt = els.condType.options[els.condType.selectedIndex];
            if (els.condFee && opt && opt.dataset.fee !== undefined && opt.dataset.fee !== '') {
                els.condFee.value = Number(opt.dataset.fee || 0);
            }
            recalcPenalty();
        });
        [els.stageSel, els.pickupOdo, els.returnOdo, els.fuelPickup, els.fuelReturn, els.actualReturn, els.condFee]
            .forEach((el) => {
                el?.addEventListener('change', recalcPenalty);
                el?.addEventListener('input', recalcPenalty);
                el?.addEventListener('keyup', recalcPenalty);
            });
        document.querySelectorAll('input[name="invoice_delivery_mode"]')
            .forEach((r) => r.addEventListener('change', recalcPenalty));
    });

    window.SwiftDriveCalcState = state;
    window.swiftdriveFormatLkr = fmtLkr;
    window.swiftdriveGetActiveRates = () => Object.assign({}, DEFAULT_RATES, state.rates);
    window.swiftdriveScheduledReturn = scheduledReturnStr;
    window.swiftdriveCalcLatePenalty = calcLatePenalty;
    window.swiftdrivePopulateBookingSelect = populateBookingSelect;
    window.recalcPenalty = recalcPenalty;
})();
