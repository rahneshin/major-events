@extends('layouts.public')

@section('title', config('app.name') . ' — رویداد ورزشی‌ات را مثل قهرمان‌ها برگزار کن')
@section('meta_description', 'کمیته، وظیفه، بودجه، ریسک، قرعه‌کشی و اسپانسر؛ همه‌ی کارهای یک رویداد ورزشی در یک پنل فارسی و راست‌به‌چپ. ورود فقط با شماره‌ی موبایل.')

@section('content')
@php
    // ----- داده‌ی نمایشی (فقط برای کارت نمونه‌ی هیرو) -----
    $demoStart = now()->addDays(12)->addHours(5)->addMinutes(20)->toIso8601String();

    // عکس‌های اختیاری: فایل را با همین نام در public/images/landing بگذارید (hero.jpg|webp و finale.jpg|webp)؛ اگر نبود، طرح گرافیکی نمایش داده می‌شود.
    $photo = function (string $name): ?string {
        foreach (['webp', 'jpg', 'jpeg'] as $ext) {
            if (is_file(public_path("images/landing/{$name}.{$ext}"))) {
                return asset("images/landing/{$name}.{$ext}");
            }
        }
        return null;
    };
    $heroPhoto = $photo('hero');
    $finalePhoto = $photo('finale');

    $ticker = [
        ['فوتبال', 'football'], ['والیبال', 'volleyball'], ['بسکتبال', 'basketball'], ['شنا', 'swimming'], ['دو و میدانی', 'athletics'],
        ['کشتی', null], ['هندبال', null], ['تکواندو', null], ['بدمینتون', null], ['تنیس روی میز', null], ['ژیمناستیک', null], ['فوتسال', null],
    ];

    // از هرج‌ومرج به نظم: [روش قدیم، روش جدید، آیکن، x، y، r]
    $chaos = [
        ['اکسل «نسخه‌ی ۷ نهایی»', 'بودجه‌ی مصوب و هزینه‌ی واقعی', 'medal', 40, -30, -5],
        ['۱۴ گروه پیام‌رسان برای کمیته‌ها', 'کمیته، رئیس و اعضا در یک جا', 'whistle', -50, 26, 4],
        ['دفترچه‌ی یادداشت روی میز', 'وظیفه با موعد و یادآور', 'stopwatch', 30, 40, 6],
        ['رسیدها در گالری گوشی', 'تراکنش با رسید ضمیمه', 'flag', -30, -40, -4],
        ['«فلانی قول داده بود…»', 'مسئول مشخص برای هر ریسک', 'cross', 54, 10, 7],
        ['فایل ورد برنامه‌ی بازی‌ها', 'قرعه‌کشی و جدول خودکار', 'trophy', -44, -12, -6],
    ];

    $steps = [
        ['plan',   '۰۱', 'طرح را بریز',               'نوع ورزش، مقیاس، تاریخ شمسی، محل و اهداف رویداد را در یک پروفایل ثبت کن. از همین‌جا همه‌چیز به هدف‌هایت وصل می‌شود.', 'رویداد و اهداف'],
        ['team',   '۰۲', 'تیمت را بچین',              'کمیته‌های فنی، پزشکی، بازاریابی و داوطلبان را بساز، رئیس بگذار و اعضا را با پیامک دعوت کن. هرکس فقط چیزی را می‌بیند که باید ببیند.', 'کمیته‌ها و نقش‌ها'],
        ['tasks',  '۰۳', 'کارها را پخش کن',           'وظیفه‌ها را بین کمیته‌ها تقسیم کن، وابستگی بده و روی برد کانبان یا تقویم شمسی دنبال‌شان کن. یادآور قبل از دیر شدن می‌رسد.', 'وظایف و تقویم'],
        ['money',  '۰۴', 'پول و ریسک را زیر نظر بگیر', 'بودجه‌ی مصوب را با هزینه‌ی واقعی مقایسه کن و ریسک‌ها را روی ماتریس احتمال و اثر ببین؛ هر ریسک یک مسئول دارد.', 'بودجه و ریسک'],
        ['league', '۰۵', 'مسابقه را راه بینداز',     'ثبت‌نام تیم‌ها، قرعه‌کشی قطعی و قابل بررسی، برنامه‌ی بازی‌ها، ثبت نتیجه و جدول رده‌بندی؛ تا مدال‌ها.', 'مسابقات (حساب سازمانی)'],
    ];

    // [عنوان، توضیح، آیکن، وضعیت، عریض؟]
    $modules = [
        ['مسابقات و قرعه‌کشی', 'ثبت‌نام تیم‌ها، قرعه‌کشی با الگوریتم قطعی، برنامه‌ی بازی‌ها، نتایج، رده‌بندی و مدال. قرعه را کد انجام می‌دهد، نه حدس.', 'trophy', 'live', true],
        ['رویداد و اهداف', 'پروفایل رویداد، نوع ورزش، مقیاس، تاریخ و محل؛ اهداف مشخص و قابل پیگیری.', 'flag', 'live', false],
        ['اعضا و دعوت پیامکی', 'دعوت با لینک پیامکی، پذیرش خودکار، کمیته و پست؛ پنل «پست‌ها و وظایف من».', 'whistle', 'live', false],
        ['سازمان‌ها', 'یک سازمان برای چند رویداد؛ عضو و نقش‌های مدیریتی کنار هم.', 'medal', 'live', false],
        ['کمیته‌ها', 'کمیته‌ی فنی، پزشکی، بازاریابی و داوطلبان، با رئیس و اعضا.', 'stopwatch', 'live', false],
        ['وظایف و تقویم شمسی', 'کانبان، وابستگی، موعد، یادآور و تقویم شمسی.', 'stopwatch', 'live', false],
        ['بودجه و درآمد', 'خطوط بودجه به ریال، نسخه‌ی مصوب و مقایسه با هزینه‌ی واقعی.', 'medal', 'live', false],
        ['ریسک و ایمنی', 'رجیستر ریسک، ماتریس ۵×۵، قالب‌های پیشنهادی، وظیفه‌ی کنترلی و ثبت حادثه.', 'cross', 'live', false],
        ['اسپانسرینگ و بازاریابی', 'بسته‌های حمایت، دارایی‌های تبلیغاتی و تقویم کمپین.', 'trophy', 'live', false],
        ['داشبورد و اعلان‌ها', 'وضعیت کل رویداد در یک نگاه و اعلان‌های درون‌برنامه.', 'eye', 'live', false],
        ['خروجی PDF، Word و Excel', 'گزارش رویداد، بودجه و وظایف را به‌صورت فایل آماده‌ی ارائه بگیر؛ با پیوند دانلود موقت و محدودیت امن.', 'flag', 'live', false],
        ['پایگاه دانش و برنامه‌ریز هوشمند', 'منابع خودت را بارگذاری کن و پیشنهاد مستند با ارجاع به منبع بگیر. هیچ پیشنهادی بدون تأیید تو وارد برنامه نمی‌شود.', 'eye', 'soon', false],
    ];
    $liveCount = collect($modules)->where(3, 'live')->count();

    $limit = fn ($value) => $value === null ? 'نامحدود' : fa_num((string) $value);
    $ind = config('plans.individual.limits');
    $org = config('plans.organizational.limits');

    $faq = [
        ['ورود چطور انجام می‌شود؟', 'فقط با شماره‌ی موبایل و کد یک‌بارمصرف پیامکی. رمز عبور ندارد و چیزی برای فراموش‌کردن نیست.'],
        ['اعضای تیمم را چطور وارد کنم؟', 'با لینک دعوت پیامکی. عضو لینک را باز می‌کند، با موبایلش وارد می‌شود و به‌طور خودکار در کمیته و پست تعیین‌شده قرار می‌گیرد.'],
        ['فرق حساب عادی و سازمانی چیست؟', 'حساب عادی برای برگزارکننده‌ای است که یک رویداد را اداره می‌کند. حساب سازمانی برای مجموعه‌هایی با چند رویداد، تیم و نقش‌های مدیریتی است و مسابقات هم در آن فعال است. سقف‌ها در بخش «نوع حساب» پایین همین صفحه آمده است.'],
        ['قرعه‌کشی را هوش مصنوعی انجام می‌دهد؟', 'نه. قرعه‌کشی و جدول مسابقات با الگوریتم قطعی و قابل بررسی انجام می‌شود تا همه بتوانند نتیجه را راستی‌آزمایی کنند.'],
        ['برنامه‌ریز هوشمند چه زمانی می‌آید و چطور کار می‌کند؟', 'در دست توسعه است. قاعده‌ی ثابتش این است که فقط پیشنهاد می‌دهد؛ هر پیشنهاد تا تأیید خودت وارد کمیته، وظیفه، بودجه یا ریسک نمی‌شود.'],
        ['تاریخ‌ها شمسی‌اند؟', 'بله. همه‌ی صفحه‌ها فارسی، راست‌به‌چپ و با تاریخ شمسی نمایش داده می‌شوند و روی موبایل راحت کار می‌کنند.'],
    ];
@endphp

{{-- ============ ۱) HERO ============ --}}
<section class="ln-hero pt-28 pb-16 text-white sm:pt-32 sm:pb-24" x-data="lnTilt" @pointermove.window.passive="move($event)" @pointerleave="leave()">
    @if ($heroPhoto)<div class="ln-hero-photo" style="background-image:url('{{ $heroPhoto }}')"></div>@endif
    <div class="ln-speed" aria-hidden="true"></div>
    <div class="ln-slash parallax-slow hidden lg:block" aria-hidden="true"></div>
    <div class="ln-slash-2 parallax-fast hidden lg:block" aria-hidden="true"></div>

    <div class="mx-auto grid max-w-6xl items-center gap-14 px-4 sm:px-6 lg:grid-cols-12">
        <div class="lg:col-span-7">
            <p class="animate-rise inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/5 px-3.5 py-1.5 text-xs font-medium text-pool-100">
                <span class="h-2 w-2 rounded-full bg-flag-500"></span>
                ورود فقط با شماره‌ی موبایل · بدون رمز عبور
            </p>

            <h1 class="animate-rise stagger-1 mt-6 text-4xl font-bold leading-[1.45] sm:text-6xl sm:leading-[1.4]" style="--d: 80ms">
                رویداد ورزشی‌ات را<br>
                مثل <span class="ln-mark">قهرمان‌ها</span> برگزار کن
            </h1>

            <p class="animate-rise stagger-1 mt-6 max-w-xl text-lg leading-9 text-ink-300" style="--d: 160ms">
                کمیته، وظیفه، بودجه، ریسک، قرعه‌کشی و اسپانسر؛ همه در یک پنل فارسی.
                بدون اکسل‌های «نسخه‌ی ۷» و گروه‌های شلوغ پیام‌رسان.
            </p>

            <div class="animate-rise stagger-1 mt-9 flex flex-wrap items-center gap-3" style="--d: 240ms">
                <a href="{{ route('auth.login') }}" class="btn-flag px-7 py-3.5 text-base">
                    شروع رایگان با موبایل
                    <svg class="h-4 w-4 rtl:rotate-180" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"/></svg>
                </a>
                <a href="#journey" class="btn-ghost-light px-6 py-3.5 text-base">ببین چطور کار می‌کند</a>
            </div>

            <ul class="animate-rise stagger-1 mt-10 flex flex-wrap gap-x-7 gap-y-3 text-sm text-ink-300" style="--d: 320ms">
                @foreach (['تاریخ شمسی', 'دعوت اعضا با پیامک', 'مناسب موبایل'] as $point)
                    <li class="flex items-center gap-2">
                        <svg class="h-4 w-4 text-flag-500" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8.5l3.2 3.2L13 4.8"/></svg>
                        {{ $point }}
                    </li>
                @endforeach
            </ul>
        </div>

        {{-- کارت زنده‌ی رویداد (نمونه) --}}
        <div class="relative lg:col-span-5" aria-hidden="true">
            <div x-ref="card" class="ln-tilt ln-glass relative rounded-[1.75rem] p-5 sm:p-6">
                <div class="flex items-center gap-3">
                    <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-flag-500 text-ink-950"><x-sport-icon name="volleyball" class="h-6 w-6" /></span>
                    <div class="min-w-0">
                        <p class="truncate font-bold">لیگ والیبال دانشگاه‌ها</p>
                        <p class="text-xs text-ink-300">کارت نمونه · نوع حساب سازمانی</p>
                    </div>
                    <span class="ms-auto rounded-lg bg-signal-500/90 px-2 py-1 text-xs font-bold">زنده</span>
                </div>

                <div class="mt-6" x-data="countdown('{{ $demoStart }}')">
                    <p class="text-xs text-ink-300">تا شروع رویداد</p>
                    <div class="mt-2 grid grid-cols-4 gap-2 text-center" dir="rtl">
                        @foreach ([['d', 'روز'], ['h', 'ساعت'], ['m', 'دقیقه'], ['s', 'ثانیه']] as [$unit, $label])
                            <div class="ln-digit rounded-xl py-3">
                                <p class="text-2xl font-bold text-flag-500" x-text="{{ $unit }}">۰۰</p>
                                <p class="text-[0.7rem] text-ink-400">{{ $label }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="mt-6 grid grid-cols-[auto_1fr] items-center gap-4">
                    <svg class="h-16 w-16 -rotate-90" viewBox="0 0 64 64" fill="none">
                        <circle cx="32" cy="32" r="26" stroke="rgba(255,255,255,.12)" stroke-width="6"/>
                        <circle class="ring-fill" x-reveal cx="32" cy="32" r="26" stroke="var(--color-flag-500)" stroke-width="6" stroke-linecap="round" stroke-dasharray="163" style="--full:163; --off:46"/>
                    </svg>
                    <div class="space-y-2.5 text-sm">
                        <div class="flex justify-between"><span class="text-ink-300">آمادگی رویداد</span><b>۷۲٪</b></div>
                        <div class="flex justify-between"><span class="text-ink-300">وظایف باز</span><b>۱۸</b></div>
                        <div class="flex justify-between"><span class="text-ink-300">بودجه‌ی مصرف‌شده</span><b>۶۴٪</b></div>
                    </div>
                </div>
            </div>

            <div class="parallax-fast absolute -top-5 -start-3 hidden sm:block">
                <div class="animate-float-y rounded-2xl bg-white px-4 py-3 text-sm font-bold text-ink-900 shadow-2xl shadow-black/40">
                    <span class="text-success-600">✓</span> قرعه‌کشی انجام شد
                </div>
            </div>
            <div class="parallax-slow absolute -bottom-6 -end-2 hidden sm:block">
                <div class="animate-float-y rounded-2xl bg-ink-900 px-4 py-3 text-sm font-bold text-white shadow-2xl shadow-black/40 ring-1 ring-white/15" style="animation-delay: -2s">
                    <span class="text-signal-500">●</span> ۳ ریسک نیازمند اقدام
                </div>
            </div>
        </div>
    </div>
</section>

{{-- ============ ۲) TICKER ============ --}}
<section class="border-y border-ink-800 bg-ink-950 py-4 text-ink-300" aria-label="ورزش‌هایی که می‌توانید برگزار کنید">
    <div class="ln-marquee">
        <div class="ln-marquee-track" aria-hidden="true">
            @foreach ([1, 2] as $copy)
                <ul class="flex shrink-0 items-center gap-10 pe-10 text-base font-bold">
                    @foreach ($ticker as [$label, $icon])
                        <li class="flex items-center gap-3 whitespace-nowrap">
                            @if ($icon)<x-sport-icon :name="$icon" class="h-5 w-5 text-flag-500" />@else<span class="h-1.5 w-1.5 rounded-full bg-pool-500"></span>@endif
                            {{ $label }}
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </div>
        <p class="sr-only">فوتبال، والیبال، بسکتبال، شنا، دو و میدانی، کشتی، هندبال، تکواندو، بدمینتون، تنیس روی میز، ژیمناستیک و فوتسال</p>
    </div>
</section>

{{-- ============ ۳) از هرج‌ومرج به نظم ============ --}}
<section class="bg-ink-50 py-20 sm:py-28" x-inview.mid="active = ''">
    <div class="mx-auto max-w-6xl px-4 sm:px-6">
        <div class="max-w-2xl">
            <p class="text-sm font-bold text-pool-600">مسئله</p>
            <h2 class="mt-3 text-3xl font-bold leading-[1.5] text-ink-900 sm:text-5xl sm:leading-[1.45]">
                رویدادت الان <span class="text-signal-600">کجا</span> پخش شده؟
            </h2>
            <p class="mt-5 text-lg leading-9 text-ink-500">
                اکسل، چند گروه پیام‌رسان، دفترچه و قول‌وقرار شفاهی. اسکرول کن و ببین وقتی همه‌چیز یک‌جا باشد چه می‌شود.
            </p>
        </div>

        <div x-data="lnOrder" class="ln-order mt-14">
            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($chaos as [$old, $new, $icon, $x, $y, $r])
                    <li class="ln-order-card relative rounded-2xl border border-ink-200 bg-white p-5 shadow-sm" style="--x: {{ $x }}; --y: {{ $y }}; --r: {{ $r }}">
                        <div class="flex items-center gap-3">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-pool-50 text-pool-700"><x-sport-icon :name="$icon" class="h-5 w-5" /></span>
                            <p class="ln-old relative text-sm font-medium text-ink-500">
                                {{ $old }}
                                <span class="ln-strike" aria-hidden="true"></span>
                            </p>
                        </div>
                        <p class="ln-new mt-4 flex items-center gap-2 border-t border-ink-100 pt-4 text-base font-bold text-ink-900">
                            <svg class="h-5 w-5 shrink-0 text-success-600" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8.5l3.2 3.2L13 4.8"/></svg>
                            {{ $new }}
                        </p>
                    </li>
                @endforeach
            </ul>
            <p class="ln-order-tag mt-8 inline-flex items-center gap-3 rounded-2xl bg-ink-950 px-5 py-3.5 text-sm font-bold text-white">
                <span class="h-2.5 w-2.5 rounded-full bg-flag-500"></span>
                همه در یک پنل، با نقش و دسترسی مشخص برای هرکس
            </p>
        </div>
    </div>
</section>

{{-- ============ ۴) مسیر کار (تنها بخش pin‌شده) ============ --}}
<section id="journey" class="bg-ink-950 text-white" x-inview.mid="active = 'journey'">
    <div x-data="lnJourney({{ count($steps) }})" style="--n: {{ count($steps) }}; --p: 0">

        {{-- دسکتاپ: pin‌شده و وابسته به اسکرول --}}
        <div class="ln-pin">
            <div class="ln-track" x-ref="track">
                <div class="ln-sticky mx-auto max-w-6xl px-4 sm:px-6">
                    <div>
                        <p class="text-sm font-bold text-flag-500">مسیر کار</p>
                        <h2 class="mt-3 text-4xl font-bold leading-[1.5]">از اولین جلسه تا سوت پایان</h2>

                        <div class="ln-rail mt-8">
                        <span class="ln-rail-line" aria-hidden="true"><i></i></span>
                        <ol class="space-y-1">
                            @foreach ($steps as $i => [$key, $num, $title, $text, $tag])
                                <li class="ln-step ps-14" :class="step === {{ $i }} && 'is-on'">
                                    <button type="button" @click="go({{ $i }})" class="relative block w-full py-2 text-start" :aria-current="step === {{ $i }} ? 'step' : null">
                                        <span class="ln-dot absolute start-0 top-1.5 flex h-10 w-10 items-center justify-center rounded-full border border-white/25 bg-ink-950 text-sm font-bold">{{ $num }}</span>
                                        <span class="block text-xl font-bold leading-8">{{ $title }}</span>
                                        <span class="ln-step-body"><span class="block"><span class="mt-1 block max-w-md text-sm leading-7 text-ink-300">{{ $text }}</span></span></span>
                                    </button>
                                </li>
                            @endforeach
                        </ol>
                        </div>
                    </div>

                    <div class="relative" aria-hidden="true">
                        <div class="ln-device">
                            <div class="ln-win-bar absolute inset-x-0 top-0 z-10"><i></i><i></i><i></i>
                                <span class="ms-3 text-xs text-ink-500">پنل رویداد · نمونه</span>
                            </div>
                            @foreach ($steps as $i => [$key])
                                <div class="ln-screen" :class="step === {{ $i }} && 'is-on'">
                                    @include('public.landing.mock', ['name' => $key])
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- موبایل / حرکت کاهش‌یافته / بدون JS: پشت‌سرهم و کامل --}}
        <div class="ln-stack mx-auto max-w-6xl px-4 py-20 sm:px-6 sm:py-28">
            <p class="text-sm font-bold text-flag-500">مسیر کار</p>
            <h2 class="mt-3 text-3xl font-bold leading-[1.5] sm:text-5xl">از اولین جلسه تا سوت پایان</h2>
            <ol class="mt-12 space-y-14">
                @foreach ($steps as [$key, $num, $title, $text, $tag])
                    <li class="grid gap-6 lg:grid-cols-2 lg:items-center">
                        <div>
                            <span class="ln-outline text-6xl font-bold text-flag-500">{{ $num }}</span>
                            <h3 class="mt-2 text-2xl font-bold">{{ $title }}</h3>
                            <p class="mt-3 leading-8 text-ink-300">{{ $text }}</p>
                            <span class="mt-4 inline-block rounded-full border border-white/15 px-3 py-1 text-xs text-pool-200">{{ $tag }}</span>
                        </div>
                        <div class="ln-win reveal text-ink-900" x-reveal aria-hidden="true">
                            <div class="ln-win-bar"><i></i><i></i><i></i><span class="ms-3 text-xs text-ink-500">نمونه</span></div>
                            <div class="p-4 sm:p-5">@include('public.landing.mock', ['name' => $key])</div>
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>
</section>

{{-- ============ ۵) ماژول‌ها (Bento) ============ --}}
<section id="modules" class="bg-white py-20 sm:py-28" x-inview.mid="active = 'modules'">
    <div class="mx-auto max-w-6xl px-4 sm:px-6">
        <div class="flex flex-wrap items-end justify-between gap-6">
            <div class="max-w-2xl">
                <p class="text-sm font-bold text-pool-600">امکانات</p>
                <h2 class="mt-3 text-3xl font-bold leading-[1.5] text-ink-900 sm:text-5xl sm:leading-[1.45]">هرچه برای یک رویداد لازم است، کنار هم</h2>
            </div>
            <dl class="flex gap-8 text-ink-900">
                @foreach ([[$liveCount, 'ماژول فعال'], [5, 'نقش دسترسی'], [2, 'نوع حساب']] as [$value, $label])
                    <div>
                        <dt class="text-4xl font-bold text-pool-700"><span x-data="counter({{ $value }})" x-inview.once="run()" x-text="shown">{{ fa_num((string) $value) }}</span></dt>
                        <dd class="mt-1 text-sm text-ink-500">{{ $label }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>

        <ul class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($modules as $i => [$title, $desc, $icon, $state, $wide])
                @php $live = $state === 'live'; @endphp
                <li class="reveal {{ $wide ? 'lg:col-span-2' : '' }}" x-reveal style="--d: {{ ($i % 3) * 70 }}ms">
                    <div class="ln-bento-card h-full rounded-3xl border p-6 {{ $live ? 'border-ink-200 bg-white' : 'border-dashed border-ink-300 bg-ink-50' }}">
                        <div class="relative flex items-start justify-between gap-4">
                            <span class="flex h-12 w-12 items-center justify-center rounded-2xl {{ $live ? ($wide ? 'bg-flag-500 text-ink-950' : 'bg-pool-50 text-pool-700') : 'bg-ink-100 text-ink-400' }}">
                                <x-sport-icon :name="$icon" class="h-6 w-6" />
                            </span>
                            <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $live ? 'bg-success-100 text-success-800' : 'bg-ink-100 text-ink-600' }}">{{ $live ? 'فعال' : 'به‌زودی' }}</span>
                        </div>
                        <h3 class="relative mt-5 text-lg font-bold {{ $live ? 'text-ink-900' : 'text-ink-600' }}">{{ $title }}</h3>
                        <p class="relative mt-2 max-w-md text-sm leading-7 text-ink-500">{{ $desc }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</section>

{{-- ============ ۶) نوع حساب ============ --}}
<section id="plans" class="bg-ink-50 py-20 sm:py-28" x-inview.mid="active = 'plans'">
    <div class="mx-auto max-w-6xl px-4 sm:px-6">
        <p class="text-sm font-bold text-pool-600">نوع حساب</p>
        <h2 class="mt-3 max-w-2xl text-3xl font-bold leading-[1.5] text-ink-900 sm:text-5xl sm:leading-[1.45]">یک رویداد یا یک مجموعه؛ هرکدام را بخواهی</h2>
        <p class="mt-5 max-w-2xl text-lg leading-9 text-ink-500">سقف‌ها قابل تنظیم‌اند و هر زمان می‌توانی حساب را ارتقا بدهی.</p>

        <div class="mt-12 grid gap-6 md:grid-cols-2">
            <div class="reveal rounded-3xl border border-ink-200 bg-white p-8" x-reveal>
                <h3 class="text-xl font-bold text-ink-900">حساب عادی</h3>
                <p class="mt-1 text-sm text-ink-500">برای برگزارکننده‌ای که یک رویداد را اداره می‌کند.</p>
                <ul class="mt-6 space-y-3 text-sm text-ink-700">
                    @foreach ([
                        $limit($ind['active_events']) . ' رویداد فعال',
                        'تا ' . $limit($ind['committees_per_event']) . ' کمیته در هر رویداد',
                        'تا ' . $limit($ind['members_per_event']) . ' عضو و ' . $limit($ind['tasks_per_event']) . ' وظیفه در هر رویداد',
                        'وظیفه، بودجه و ریسک در نسخه‌ی ساده، با خروجی PDF',
                    ] as $item)
                        <li class="flex gap-3"><svg class="mt-1 h-4 w-4 shrink-0 text-pool-600" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8.5l3.2 3.2L13 4.8"/></svg>{{ $item }}</li>
                    @endforeach
                    <li class="flex gap-3 text-ink-400"><span class="w-4 shrink-0 text-center" aria-hidden="true">–</span> بدون سازمان و مسابقات</li>
                </ul>
                <a href="{{ route('auth.login') }}" class="btn-ghost mt-8 w-full">شروع با حساب عادی</a>
            </div>

            <div class="reveal relative overflow-hidden rounded-3xl bg-ink-950 p-8 text-white" x-reveal style="--d: 90ms">
                <div class="ln-slash-sm" aria-hidden="true"></div>
                <div class="relative ps-24">
                    <h3 class="text-xl font-bold">حساب سازمانی</h3>
                    <p class="mt-1 text-sm text-ink-300">برای فدراسیون، باشگاه یا مجموعه‌ای با چند رویداد.</p>
                    <ul class="mt-6 space-y-3 text-sm text-ink-100">
                        @foreach ([
                            'رویداد، کمیته، عضو و وظیفه‌ی ' . $limit($org['active_events']),
                            'تا ' . $limit($org['organizations']) . ' سازمان با دعوت عضو و نقش‌ها',
                            'مسابقات، قرعه‌کشی و اسپانسرینگ',
                            'خروجی PDF، Word و Excel',
                            'پایگاه دانش و برنامه‌ریز هوشمند با سهمیه‌ی ماهانه (به‌زودی)',
                        ] as $item)
                            <li class="flex gap-3"><svg class="mt-1 h-4 w-4 shrink-0 text-flag-500" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8.5l3.2 3.2L13 4.8"/></svg>{{ $item }}</li>
                        @endforeach
                    </ul>
                    <a href="{{ route('auth.login') }}" class="btn-flag mt-8 w-full">شروع با حساب سازمانی</a>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- ============ ۷) سؤال‌های پرتکرار ============ --}}
<section id="faq" class="bg-white py-20 sm:py-28" x-inview.mid="active = 'faq'">
    <div class="mx-auto grid max-w-6xl gap-12 px-4 sm:px-6 lg:grid-cols-12">
        <div class="lg:col-span-4">
            <p class="text-sm font-bold text-pool-600">سؤال‌های پرتکرار</p>
            <h2 class="mt-3 text-3xl font-bold leading-[1.5] text-ink-900 sm:text-4xl">قبل از شروع چه چیزی را بدانم؟</h2>
        </div>
        <div class="space-y-3 lg:col-span-8">
            @foreach ($faq as [$q, $a])
                <details class="ln-faq rounded-2xl border border-ink-200 bg-white px-5 py-4 open:border-pool-300 open:bg-pool-50/40">
                    <summary class="flex items-center justify-between gap-4 text-base font-bold text-ink-900">
                        {{ $q }}
                        <span class="ln-faq-plus flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-ink-100 text-ink-600" aria-hidden="true">
                            <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M8 3v10M3 8h10"/></svg>
                        </span>
                    </summary>
                    <p class="mt-3 max-w-2xl text-sm leading-8 text-ink-600">{{ $a }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>

{{-- ============ ۸) CTA پایانی ============ --}}
<section id="start" class="ln-hero py-24 text-white sm:py-32">
    @if ($finalePhoto)<div class="ln-hero-photo" style="background-image:url('{{ $finalePhoto }}')"></div>@endif
    <div class="ln-speed" aria-hidden="true"></div>
    <div class="mx-auto max-w-3xl px-4 text-center sm:px-6">
        <h2 class="text-4xl font-bold leading-[1.45] sm:text-6xl sm:leading-[1.4]">سوت شروع را <span class="ln-mark">تو</span> بزن</h2>
        <p class="mx-auto mt-6 max-w-xl text-lg leading-9 text-ink-300">شماره‌ی موبایلت را وارد کن، کد پیامکی را بگیر و اولین رویدادت را بساز.</p>
        <div class="mt-10 flex flex-wrap items-center justify-center gap-3">
            <a href="{{ route('auth.login') }}" class="btn-flag px-9 py-4 text-lg">ورود با موبایل</a>
            <a href="#journey" class="btn-ghost-light px-7 py-4 text-lg">مرور دوباره‌ی مسیر</a>
        </div>
    </div>
</section>

{{-- نوار CTA چسبنده‌ی موبایل: بعد از هیرو ظاهر می‌شود --}}
<div x-data="lnStickyCta" class="pointer-events-none fixed inset-x-0 bottom-0 z-40 md:hidden">
    <div class="ln-sticky-cta pb-safe pointer-events-auto border-t border-white/10 bg-ink-950/95 px-4 pt-3 backdrop-blur"
         :class="show ? 'translate-y-0 opacity-100' : 'translate-y-full opacity-0'" :aria-hidden="show ? 'false' : 'true'">
        <a href="{{ route('auth.login') }}" class="btn-flag mb-3 w-full py-3.5 text-base" :tabindex="show ? 0 : -1">شروع رایگان با موبایل</a>
    </div>
</div>
@endsection
