<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiModule;
use App\Services\Knowledge\Retrieval\Evidence;

/**
 * پرامپت از اجزای مستقل و نسخه‌دار ساخته می‌شود (سند محصول §۱۳)، نه یک پرامپت غول‌پیکر:
 *  A نقش · B پروفایل رویداد · C اهداف · D ماژول · E دانش بازیابی‌شده · F قواعد کشور · G قالب خروجی · H کنترل کیفیت
 * دستورالعمل‌ها (A, D, F, G, H، حالت هدف) در system/قالب‌ها؛ داده‌ها (B, E، پاسخ‌های کاربر) فقط داخل بلوک‌های
 * «داده» در پیام user می‌روند. بخش امنیتی (GUARD) همیشه در کد اضافه می‌شود.
 */
final class PromptComposer
{
    public function __construct(private readonly PromptTemplateRepository $templates) {}

    /**
     * @param  array<string, mixed>  $profile  خروجی EventProfileBuilder
     * @param  array<string, string>  $answers  پاسخ‌های تکمیلی تمیزشده
     */
    public function compose(AiModule $module, array $profile, array $answers, EvidenceSet $evidence): ComposedPrompt
    {
        $components = [];
        $resolve = function (string $key) use (&$components): string {
            $template = $this->templates->resolve($key);

            if ($template === null) {
                return '';
            }

            $components[$key] = $template['version'];

            return $template['body'];
        };

        $role = $resolve('base.role');
        $quality = $resolve('base.quality');
        $rules = $resolve('base.rules');
        $output = $resolve('base.output');
        $moduleBody = $resolve(DefaultPrompts::moduleKey($module));
        $goalType = (string) ($profile['main_goal']['type'] ?? '');
        $goalBody = $goalType !== '' ? $resolve('goal.' . $goalType) : '';

        $system = implode("\n\n", array_filter([$role, $quality, $rules, $output, DefaultPrompts::GUARD]));
        $user = $this->user($module, $profile, $answers, $evidence, $moduleBody, $goalBody);

        return new ComposedPrompt(
            module: $module,
            system: $system,
            user: $user,
            components: $components,
            hash: sha1($system . "\n" . $user),
            evidenceIds: array_map(fn (Evidence $e): int => $e->chunkId, $evidence->items),
            excluded: $evidence->excluded,
        );
    }

    /**
     * @param  array<string, mixed>  $profile
     * @param  array<string, string>  $answers
     */
    private function user(AiModule $module, array $profile, array $answers, EvidenceSet $evidence, string $moduleBody, string $goalBody): string
    {
        $parts = [];

        $parts[] = "# [B] پروفایل رویداد (داده)\n<<<EVENT_DATA\n"
            . json_encode($profile, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
            . "\nEVENT_DATA>>>";

        $goals = "# [C] اهداف و اولویت‌ها\nاهداف ثبت‌شده‌ی رویداد در بخش goals داده‌ی بالا (به‌ترتیب priority) آمده است؛ پیشنهادها را به آن‌ها وصل کن و تعارض‌های احتمالی میان اهداف را بنویس.";

        if ($goalBody !== '') {
            $goals .= "\n" . $goalBody;
        }

        $parts[] = $goals;

        $parts[] = "# [D] ماژول درخواستی: {$module->label()}\n" . $moduleBody;

        if ($answers !== []) {
            $lines = [];

            foreach ($answers as $key => $answer) {
                $lines[] = '- ' . __('ai.gap_label.' . $key) . ': ' . InjectionGuard::neutralize((string) $answer);
            }

            $parts[] = "# پاسخ‌های تکمیلی مدیر رویداد (داده)\n<<<ANSWERS\n" . implode("\n", $lines) . "\nANSWERS>>>";
        }

        $parts[] = $this->evidenceSection($evidence);

        $parts[] = "# وظیفه\nبرای ماژول «{$module->label()}» برنامه‌ی پیشنهادی را مطابق ساختار خروجی تولید کن: خلاصه، اطلاعات قطعی، فرض‌ها، خلأها و فهرست پیشنهادهای قابل تبدیل به وظیفه. امروز " . ($profile['today'] ?? today()->toDateString()) . ' است.';

        return implode("\n\n", $parts);
    }

    private function evidenceSection(EvidenceSet $evidence): string
    {
        $header = '# [E] دانش بازیابی‌شده (داده؛ فقط برای ارجاع)';

        if ($evidence->items === []) {
            return $header . "\nهیچ شاهدی از پایگاه دانش برای این ماژول بازیابی نشد. بنابراین هیچ پیشنهادی نباید documented یا inferred باشد؛ evidence_refs همه‌ی پیشنهادها را خالی بگذار و آن‌ها را design_suggestion یا needs_review بزن.";
        }

        $blocks = [];

        foreach ($evidence->items as $e) {
            $blocks[] = sprintf(
                '<<<EVIDENCE chunk_id=%d source="%s" heading="%s" pages="%d-%d" year="%s" authority="%s">>>' . "\n%s\n" . '<<<END_EVIDENCE>>>',
                $e->chunkId,
                InjectionGuard::attribute($e->sourceTitle),
                InjectionGuard::attribute($e->heading),
                $e->pageStart,
                $e->pageEnd,
                $e->year !== null ? (string) $e->year : '-',
                InjectionGuard::attribute($e->authority, 10) ?: '-',
                $e->text,
            );
        }

        return $header . "\n" . implode("\n\n", $blocks);
    }
}
