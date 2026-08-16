// ============================================================
// Academia360 — Client-side JavaScript
// ============================================================

document.addEventListener('DOMContentLoaded', () => {

    // ── Auto-hide flash alerts after 5 seconds ────────────────
    document.querySelectorAll('.alert').forEach(el => {
        setTimeout(() => {
            el.style.transition = 'opacity 0.5s, transform 0.5s';
            el.style.opacity    = '0';
            el.style.transform  = 'translateY(-8px)';
            setTimeout(() => el.remove(), 500);
        }, 5000);
    });

    // ── Tab switching ─────────────────────────────────────────
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const target = btn.dataset.tab;

            // Deactivate all tab buttons and panels in the document
            document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
            document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));

            // Activate the clicked button and its matching panel
            btn.classList.add('active');
            const panel = document.getElementById('tab-' + target);
            if (panel) panel.classList.add('active');
        });
    });

    // ── Mark input — colour feedback + max enforcement ────────
    document.querySelectorAll('.mark-input').forEach(input => {
        const max = parseFloat(input.max || '100');

        function update() {
            const v = parseFloat(input.value) || 0;
            input.classList.remove('over-limit', 'full-marks');
            if (v > max) {
                input.value = max;
                input.classList.add('over-limit');
            } else if (v === max && max > 0) {
                input.classList.add('full-marks');
            }
        }
        input.addEventListener('input',  update);
        input.addEventListener('change', update);
        update();
    });

    // ── Policy total live counter ─────────────────────────────
    const totalCounter = document.getElementById('policy-total-counter');
    if (totalCounter) {
        const policyForm = document.getElementById('policy-form');
        const markField  = document.getElementById('new-max-marks');

        function updateCounter() {
            const existing = parseFloat(totalCounter.dataset.current || '0');
            const adding   = parseFloat(markField?.value || '0');
            const total    = existing + adding;
            totalCounter.textContent = `${total.toFixed(0)} / 100`;
            totalCounter.style.color = total > 100 ? '#ff5252' : total === 100 ? '#00e676' : '#e8f4fd';
        }
        if (markField) {
            markField.addEventListener('input', updateCounter);
            updateCounter();
        }
    }

    // ── Sidebar mobile toggle ─────────────────────────────────
    const menuBtn = document.getElementById('menu-toggle');
    const sidebar = document.querySelector('.sidebar');
    if (menuBtn && sidebar) {
        menuBtn.addEventListener('click', () => {
            sidebar.classList.toggle('open');
        });
        // Close on outside click
        document.addEventListener('click', e => {
            if (!sidebar.contains(e.target) && e.target !== menuBtn) {
                sidebar.classList.remove('open');
            }
        });
    }

    // ── CGPA donut progress ───────────────────────────────────
    document.querySelectorAll('.cgpa-circle').forEach(el => {
        const cgpa = parseFloat(el.dataset.cgpa || '0');
        const pct  = (cgpa / 4.0 * 100).toFixed(1);
        el.style.setProperty('--pct', pct + '%');
    });

    // ── Confirm dangerous actions ─────────────────────────────
    document.querySelectorAll('[data-confirm]').forEach(el => {
        el.addEventListener('click', e => {
            if (!confirm(el.dataset.confirm)) e.preventDefault();
        });
    });

    // ── Seat adjustment buttons (+/-) ─────────────────────────
    document.querySelectorAll('.seat-adjust').forEach(btn => {
        btn.addEventListener('click', () => {
            const input = document.querySelector(`#seats-${btn.dataset.section}`);
            if (!input) return;
            let val = parseInt(input.value) || 0;
            val += parseInt(btn.dataset.delta);
            if (val < 1) val = 1;
            input.value = val;
        });
    });

    // ── Role-based domain hint on signup ─────────────────────
    const roleInputs = document.querySelectorAll('.role-option');
    const emailHint  = document.getElementById('email-hint');
    const emailInput = document.getElementById('signup-email');

    const roleDomains = { student: '@std.edu', faculty: '@fac.edu', admin: '@adm.edu' };

    function updateEmailHint() {
        const checked = document.querySelector('.role-option:checked');
        if (!checked || !emailHint) return;
        const domain = roleDomains[checked.value] || '';
        emailHint.textContent = domain ? `Email must contain ${domain}` : '';
        if (emailInput) emailInput.placeholder = `you${domain}`;
    }

    roleInputs.forEach(r => r.addEventListener('change', updateEmailHint));
    updateEmailHint();

    // ── Password strength indicator ───────────────────────────
    const pwInput    = document.getElementById('signup-password');
    const pwStrength = document.getElementById('pw-strength');
    if (pwInput && pwStrength) {
        pwInput.addEventListener('input', () => {
            const v = pwInput.value;
            let score = 0;
            if (v.length >= 8)              score++;
            if (/[A-Z]/.test(v))            score++;
            if (/[^a-zA-Z0-9]/.test(v))     score++;
            if (v.length >= 12)             score++;
            const labels = ['', 'Weak', 'Fair', 'Good', 'Strong'];
            const colors = ['', '#ff5252', '#ffd740', '#64b5f6', '#00e676'];
            pwStrength.textContent = labels[score] || '';
            pwStrength.style.color = colors[score] || '';
        });
    }

    // ── Best-N form: show prefix input ───────────────────────
    const bestNForm  = document.getElementById('best-n-form');
    const bestNCount = document.getElementById('best-n-count');
    const assessmentPatternTotal = document.getElementById('assessment-count-total');

    if (bestNCount && assessmentPatternTotal) {
        bestNCount.max = parseInt(assessmentPatternTotal.dataset.count || '10');
    }

    // ── Marks table: row sum live update ─────────────────────
    document.querySelectorAll('tr[data-student]').forEach(row => {
        const inputs = row.querySelectorAll('.mark-input');
        const sumEl  = row.querySelector('.row-total');
        if (!sumEl) return;
        function calcSum() {
            const s = Array.from(inputs).reduce((a,i) => a + (parseFloat(i.value)||0), 0);
            sumEl.textContent = s.toFixed(1);
        }
        inputs.forEach(i => i.addEventListener('input', calcSum));
        calcSum();
    });

});
