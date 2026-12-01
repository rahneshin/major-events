/**
 * رفتارهای لندینگ — بدون هیچ وابستگی جدید (Alpine از قبل همراه Livewire هست).
 * از app.js با `import './landing.js';` وارد می‌شود و روی `alpine:init` ثبت می‌شود.
 *
 *  lnTilt()          کج‌شدن ملایم کارت هیرو با حرکت اشاره‌گر (فقط دسکتاپ و بدون reduced-motion)
 *  lnOrder()         از هرج‌ومرج به نظم: متغیر CSS ‎--o‎ (۰ تا ۱) را با اسکرول به‌روز می‌کند
 *  lnJourney(count)  بخش pin‌شده‌ی «مسیر کار»: مرحله‌ی فعال و نوار پیشرفت را با اسکرول می‌سازد
 *  lnStickyCta()     نوار CTA چسبنده‌ی موبایل: بعد از هیرو ظاهر می‌شود و روی CTA پایانی پنهان می‌شود
 *
 * اصل: اگر JS یا حرکت در دسترس نبود، همه‌چیز در حالت نهایی و خوانا نمایش داده می‌شود (CSS پایه این را تضمین می‌کند).
 */

const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const clamp = (v, lo, hi) => Math.min(hi, Math.max(lo, v));

/** اجرای تابع حداکثر یک‌بار در هر فریم هنگام اسکرول/تغییر اندازه، و فقط وقتی عنصر نزدیک صفحه است. */
function onFrame(el, fn) {
    let raf = null;
    let near = true;

    const run = () => {
        raf = null;
        if (near) fn();
    };
    const schedule = () => {
        if (raf === null) raf = requestAnimationFrame(run);
    };

    const io = 'IntersectionObserver' in window
        ? new IntersectionObserver(([entry]) => {
            near = entry.isIntersecting;
            if (near) schedule();
        }, { rootMargin: '30% 0px 30% 0px' })
        : null;

    io?.observe(el);
    window.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', schedule);
    schedule();

    return () => {
        io?.disconnect();
        window.removeEventListener('scroll', schedule);
        window.removeEventListener('resize', schedule);
        if (raf !== null) cancelAnimationFrame(raf);
    };
}

function register() {
    const Alpine = window.Alpine;

    Alpine.data('lnTilt', () => ({
        move(event) {
            if (reduceMotion || event.pointerType === 'touch') return;
            const card = this.$refs.card;
            if (!card) return;
            const rect = this.$el.getBoundingClientRect();
            const px = (event.clientX - rect.left) / rect.width - 0.5;
            const py = (event.clientY - rect.top) / rect.height - 0.5;
            card.style.setProperty('--ry', `${(-px * 7).toFixed(2)}deg`);
            card.style.setProperty('--rx', `${(py * 6).toFixed(2)}deg`);
        },
        leave() {
            const card = this.$refs.card;
            card?.style.setProperty('--ry', '0deg');
            card?.style.setProperty('--rx', '0deg');
        },
    }));

    Alpine.data('lnOrder', () => ({
        stop: null,
        init() {
            if (reduceMotion) return;
            this.stop = onFrame(this.$el, () => {
                const rect = this.$el.getBoundingClientRect();
                const vh = window.innerHeight;
                // کامل‌شدن نظم وقتی بالای بخش به حدود ۱۵٪ از بالای صفحه برسد
                const o = clamp((vh * 0.95 - rect.top) / (vh * 0.7), 0, 1);
                this.$el.style.setProperty('--o', o.toFixed(3));
            });
        },
        destroy() {
            this.stop?.();
        },
    }));

    Alpine.data('lnJourney', (count = 5) => ({
        step: 0,
        stop: null,
        pinned() {
            return !reduceMotion && window.matchMedia('(min-width: 1024px)').matches;
        },
        init() {
            this.stop = onFrame(this.$el, () => {
                if (!this.pinned()) return;
                const track = this.$refs.track;
                if (!track) return;
                const rect = track.getBoundingClientRect();
                const total = rect.height - window.innerHeight;
                if (total <= 0) return;
                const p = clamp(-rect.top / total, 0, 0.9999);
                this.step = Math.floor(p * count);
                this.$el.style.setProperty('--p', (p * 1).toFixed(3));
            });
        },
        go(index) {
            const track = this.$refs.track;
            if (!track) return;
            const total = track.offsetHeight - window.innerHeight;
            const top = track.getBoundingClientRect().top + window.scrollY + ((index + 0.5) / count) * total;
            window.scrollTo({ top, behavior: reduceMotion ? 'auto' : 'smooth' });
        },
        destroy() {
            this.stop?.();
        },
    }));

    Alpine.data('lnStickyCta', () => ({
        show: false,
        stop: null,
        init() {
            this.stop = onFrame(document.body, () => {
                const end = document.getElementById('start');
                const endTop = end ? end.getBoundingClientRect().top : Infinity;
                this.show = window.scrollY > window.innerHeight * 0.8 && endTop > window.innerHeight * 0.6;
            });
        },
        destroy() {
            this.stop?.();
        },
    }));
}

if (window.Alpine) {
    register();
} else {
    document.addEventListener('alpine:init', register);
}
