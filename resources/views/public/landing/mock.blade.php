{{--
    مدل‌های ساده‌ی پنل برای لندینگ (داده‌ی نمونه، فقط نمایشی).
    استفاده: @include('public.landing.mock', ['name' => 'plan'])  — نام‌ها: plan | team | tasks | money | league
--}}
@switch($name)

    @case('plan')
        <div class="flex items-center gap-3">
            <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-pool-600 text-white"><x-sport-icon name="volleyball" class="h-6 w-6" /></span>
            <div class="min-w-0">
                <p class="truncate font-bold text-ink-900">لیگ والیبال دانشگاه‌ها</p>
                <p class="text-xs text-ink-500">نمونه‌ی پروفایل رویداد</p>
            </div>
            <span class="ms-auto rounded-lg bg-flag-100 px-2 py-1 text-xs font-bold text-flag-900">پیش‌نویس</span>
        </div>
        <dl class="mt-4 grid grid-cols-3 gap-2 text-center text-xs">
            @foreach ([['ورزش', 'والیبال'], ['مقیاس', 'ملی'], ['شروع', '۱۴۰۵/۱۲/۱۰']] as [$k, $v])
                <div class="rounded-xl bg-ink-50 px-2 py-2.5"><dt class="text-ink-400">{{ $k }}</dt><dd class="mt-0.5 font-bold text-ink-800">{{ $v }}</dd></div>
            @endforeach
        </dl>
        <p class="mt-5 text-xs font-bold text-ink-500">اهداف رویداد</p>
        <ul class="mt-2 space-y-2 text-sm text-ink-700">
            @foreach (['ثبت‌نام ۱۶ تیم دانشگاهی', 'جذب ۳ اسپانسر اصلی', 'پخش زنده‌ی فینال'] as $i => $goal)
                <li class="flex items-center gap-2.5 rounded-xl border border-ink-100 px-3 py-2.5">
                    <span class="flex h-5 w-5 items-center justify-center rounded-full {{ $i < 2 ? 'bg-success-500 text-white' : 'border-2 border-ink-200' }}">
                        @if ($i < 2)<svg class="h-3 w-3" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.5 6.5l2.5 2.5 4.5-5.5"/></svg>@endif
                    </span>
                    {{ $goal }}
                </li>
            @endforeach
        </ul>
        <div class="mt-5">
            <div class="flex justify-between text-xs text-ink-500"><span>تکمیل پروفایل</span><span class="font-bold text-ink-800">۸۰٪</span></div>
            <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-ink-100"><div class="bar-fill h-full rounded-full bg-pool-500" style="--w:80%"></div></div>
        </div>
        @break

    @case('team')
        <div class="flex items-center justify-between">
            <p class="font-bold text-ink-900">کمیته‌ها</p>
            <span class="rounded-lg bg-pool-50 px-2 py-1 text-xs font-bold text-pool-700">۴ کمیته · نمونه</span>
        </div>
        <div class="mt-3 grid grid-cols-2 gap-3">
            @foreach ([['فنی و داوری', 'whistle', 'pool', ['ع', 'م', 'س']], ['پزشکی', 'cross', 'signal', ['ز', 'ر']], ['بازاریابی', 'flag', 'flag', ['ن', 'ه', 'ب', 'پ']], ['داوطلبان', 'stopwatch', 'success', ['ک', 'ف', 'ل']]] as [$name, $icon, $tone, $people])
                <div class="rounded-2xl border border-ink-100 p-3">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl
                        {{ $tone === 'pool' ? 'bg-pool-50 text-pool-700' : ($tone === 'signal' ? 'bg-signal-50 text-signal-600' : ($tone === 'flag' ? 'bg-flag-100 text-flag-800' : 'bg-success-50 text-success-700')) }}">
                        <x-sport-icon :name="$icon" class="h-5 w-5" />
                    </span>
                    <p class="mt-2 text-sm font-bold text-ink-800">{{ $name }}</p>
                    <div class="mt-2 flex -space-x-2 space-x-reverse">
                        @foreach ($people as $j => $ch)
                            <span class="flex h-7 w-7 items-center justify-center rounded-full border-2 border-white text-xs font-bold text-white
                                {{ ['bg-pool-500', 'bg-ink-700', 'bg-flag-600', 'bg-success-600'][$j % 4] }}">{{ $ch }}</span>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
        <div class="mt-4 flex items-center gap-3 rounded-2xl bg-ink-950 px-4 py-3 text-sm text-white">
            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-flag-500 text-ink-950"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v11H8l-4 4z"/></svg></span>
            دعوت‌نامه با پیامک برای ۶ عضو ارسال شد.
        </div>
        @break

    @case('tasks')
        <div class="flex items-center justify-between">
            <p class="font-bold text-ink-900">برد وظایف</p>
            <span class="rounded-lg bg-ink-100 px-2 py-1 text-xs font-bold text-ink-600">نمونه</span>
        </div>
        <div class="mt-3 grid grid-cols-3 gap-2.5 text-xs">
            @foreach ([
                ['در انتظار', 'bg-ink-100 text-ink-600', [['رزرو سالن اصلی', 'فنی', '۱۴۰۵/۱۰/۲۰'], ['طراحی بنر', 'بازاریابی', '۱۴۰۵/۱۰/۳۰']]],
                ['در جریان', 'bg-pool-100 text-pool-800', [['دعوت از داوران', 'فنی', '۱۴۰۵/۱۰/۱۸'], ['تأیید بیمه', 'پزشکی', '۱۴۰۵/۱۰/۲۵']]],
                ['انجام‌شده', 'bg-success-100 text-success-800', [['ثبت‌نام اولیه تیم‌ها', 'فنی', '۱۴۰۵/۰۹/۲۵'], ['مجوز سالن', 'داوطلبان', '۱۴۰۵/۰۹/۲۰']]],
            ] as [$col, $tone, $cards])
                <div class="rounded-2xl bg-ink-50 p-2">
                    <p class="rounded-lg px-2 py-1 text-center font-bold {{ $tone }}">{{ $col }}</p>
                    <div class="mt-2 space-y-2">
                        @foreach ($cards as [$t, $c, $d])
                            <div class="rounded-xl border border-ink-100 bg-white p-2.5 shadow-sm">
                                <p class="font-bold leading-5 text-ink-800">{{ $t }}</p>
                                <p class="mt-1.5 text-ink-400">{{ $c }}</p>
                                <p class="mt-1 rounded-md bg-ink-50 px-1.5 py-0.5 text-[0.7rem] text-ink-500">{{ $d }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
        <p class="mt-3 flex items-center gap-2 rounded-xl bg-flag-50 px-3 py-2 text-xs text-flag-900">
            <x-sport-icon name="stopwatch" class="h-4 w-4 shrink-0" /> یادآور: «دعوت از داوران» تا ۲ روز دیگر موعد دارد.
        </p>
        @break

    @case('money')
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <p class="font-bold text-ink-900">بودجه: مصوب و واقعی</p>
                <ul class="mt-3 space-y-3 text-xs">
                    @foreach ([['اجاره‌ی سالن', 90, 82, false], ['داوری و کادر فنی', 70, 74, true], ['تبلیغات', 55, 31, false], ['پذیرایی', 40, 18, false]] as [$label, $plan, $real, $over])
                        <li>
                            <div class="flex justify-between text-ink-600"><span>{{ $label }}</span><span class="{{ $over ? 'font-bold text-expense-600' : '' }}">{{ $over ? 'بالاتر از مصوب' : 'در محدوده' }}</span></div>
                            <div class="relative mt-1.5 h-2.5 rounded-full bg-ink-100">
                                <div class="bar-fill absolute inset-y-0 start-0 rounded-full bg-pool-200" style="--w: {{ $plan }}%"></div>
                                <div class="bar-fill absolute inset-y-0 start-0 rounded-full {{ $over ? 'bg-expense-500' : 'bg-pool-600' }}" style="--w: {{ $real }}%; --d: .4s"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
            <div>
                <p class="font-bold text-ink-900">ماتریس ریسک ۵×۵</p>
                <div class="mt-3 grid grid-cols-5 gap-1" dir="ltr">
                    @for ($row = 5; $row >= 1; $row--)
                        @for ($col = 1; $col <= 5; $col++)
                            @php
                                $score = $row * $col;
                                $tone = $score >= 15 ? 'bg-signal-500' : ($score >= 8 ? 'bg-flag-400' : ($score >= 4 ? 'bg-success-300' : 'bg-success-100'));
                                $dot = in_array([$row, $col], [[4, 4], [3, 2], [2, 5]], true);
                            @endphp
                            <div class="relative aspect-square rounded-md {{ $tone }}">
                                @if ($dot)<span class="absolute inset-0 m-auto h-2.5 w-2.5 rounded-full bg-ink-950 ring-2 ring-white"></span>@endif
                            </div>
                        @endfor
                    @endfor
                </div>
                <p class="mt-2 text-xs text-ink-500">احتمال و اثر، با مسئول برای هر ریسک.</p>
            </div>
        </div>
        @break

    @case('league')
        <div class="flex items-center justify-between">
            <p class="font-bold text-ink-900">جدول حذفی</p>
            <span class="rounded-lg bg-flag-100 px-2 py-1 text-xs font-bold text-flag-900">قرعه‌کشی قطعی · نمونه</span>
        </div>
        <svg viewBox="0 0 380 210" class="mt-3 w-full text-ink-700" role="img" aria-label="نمونه‌ی جدول حذفی ۸ تیمی">
            {{-- مسیرها: هر خط با pathLength=1 رسم می‌شود (ln-draw) --}}
            <g fill="none" stroke="var(--color-pool-400)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path class="ln-draw" pathLength="1" style="--d:.1s" d="M270 24 H258 V78 H270 M258 51 H246"/>
                <path class="ln-draw" pathLength="1" style="--d:.2s" d="M270 132 H258 V186 H270 M258 159 H246"/>
                <path class="ln-draw" pathLength="1" style="--d:.5s" d="M160 51 H148 V159 H160 M148 105 H136"/>
            </g>
            {{-- یک‌چهارم نهایی: ۴ بازی --}}
            @foreach ([[3, 'تیم ۱', 'تیم ۲', true], [57, 'تیم ۳', 'تیم ۴', false], [111, 'تیم ۵', 'تیم ۶', true], [165, 'تیم ۷', 'تیم ۸', false]] as $k => [$y, $a, $b, $firstWins])
                <g class="ln-pop" style="--d: {{ 0.06 * $k }}s">
                    <rect x="270" y="{{ $y }}" width="100" height="42" rx="8" fill="#fff" stroke="var(--color-ink-200)"/>
                    <text x="361" y="{{ $y + 17 }}" text-anchor="end" font-size="10" font-weight="{{ $firstWins ? 700 : 500 }}" fill="currentColor">{{ $a }}</text>
                    <text x="361" y="{{ $y + 34 }}" text-anchor="end" font-size="10" font-weight="{{ $firstWins ? 500 : 700 }}" fill="currentColor">{{ $b }}</text>
                </g>
            @endforeach
            {{-- نیمه‌نهایی --}}
            <g class="ln-pop" style="--d:.5s">
                <rect x="160" y="30" width="86" height="42" rx="8" fill="#fff" stroke="var(--color-ink-200)"/>
                <text x="238" y="47" text-anchor="end" font-size="10" font-weight="700" fill="currentColor">تیم ۱</text>
                <text x="238" y="64" text-anchor="end" font-size="10" fill="currentColor">تیم ۴</text>
                <rect x="160" y="138" width="86" height="42" rx="8" fill="#fff" stroke="var(--color-ink-200)"/>
                <text x="238" y="155" text-anchor="end" font-size="10" font-weight="700" fill="currentColor">تیم ۵</text>
                <text x="238" y="172" text-anchor="end" font-size="10" fill="currentColor">تیم ۸</text>
            </g>
            {{-- فینال --}}
            <g class="ln-pop" style="--d:.9s">
                <rect x="30" y="80" width="106" height="50" rx="10" fill="var(--color-flag-500)"/>
                <text x="83" y="99" text-anchor="middle" font-size="9" font-weight="700" fill="var(--color-ink-950)">فینال</text>
                <text x="83" y="118" text-anchor="middle" font-size="11" font-weight="700" fill="var(--color-ink-950)">تیم ۱ ‑ تیم ۵</text>
            </g>
        </svg>
        <div class="mt-2 flex flex-wrap gap-2 text-xs">
            @foreach (['ثبت‌نام تیم‌ها', 'قرعه‌کشی با الگوریتم قطعی', 'برنامه‌ی بازی‌ها', 'نتایج و رده‌بندی', 'مدال‌ها'] as $chip)
                <span class="rounded-full border border-ink-200 px-2.5 py-1 font-medium text-ink-600">{{ $chip }}</span>
            @endforeach
        </div>
        @break

@endswitch
