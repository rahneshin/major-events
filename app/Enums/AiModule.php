<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * ماژول‌های برنامه‌ریز AI. مقدارها عمداً با `TaskModule` یکی است تا در Step 18
 * تبدیل پیشنهاد به `Task` بدون نگاشت اضافه انجام شود.
 */
enum AiModule: string
{
    case Strategy = 'strategy';
    case Operations = 'operations';
    case Budget = 'budget';
    case Marketing = 'marketing';
    case Sponsorship = 'sponsorship';
    case Risk = 'risk';
    case Logistics = 'logistics';
    case Competitions = 'competitions';
    case Evaluation = 'evaluation';

    public function label(): string
    {
        return __('ai.module.' . $this->value);
    }

    public function hint(): string
    {
        return __('ai.module_hint.' . $this->value);
    }

    /**
     * کلید موضوع‌های دانش (۱۳ فصل در config/knowledge.php) که برای این ماژول بازیابی می‌شود.
     *
     * @return list<string>
     */
    public function topics(): array
    {
        return match ($this) {
            self::Strategy => ['event_industry', 'event_concept', 'bidding'],
            self::Operations => ['human_resources', 'event_day'],
            self::Budget => ['budgeting'],
            self::Marketing => ['marketing', 'promotion_media'],
            self::Sponsorship => ['sponsorship', 'contracts'],
            self::Risk => ['risk_management'],
            self::Logistics => ['services_logistics'],
            self::Competitions => ['event_day', 'event_concept'],
            self::Evaluation => ['post_event'],
        };
    }

    /** واژه‌های کمکی پرس‌وجوی بازیابی (فارسی + انگلیسی چون منابع دوزبانه‌اند) */
    public function queryTerms(): string
    {
        return match ($this) {
            self::Strategy => 'strategic planning goals stakeholders feasibility برنامه‌ریزی راهبردی اهداف ذی‌نفعان',
            self::Operations => 'operations committees volunteers staffing event day عملیات کمیته داوطلبان نیروی انسانی',
            self::Budget => 'budget cost revenue cash flow بودجه هزینه درآمد',
            self::Marketing => 'marketing promotion media communication بازاریابی تبلیغات رسانه',
            self::Sponsorship => 'sponsorship partners activation contracts اسپانسرینگ حامی قرارداد',
            self::Risk => 'risk management safety insurance مدیریت ریسک ایمنی بیمه',
            self::Logistics => 'logistics venue transport accommodation services لجستیک مکان حمل‌ونقل خدمات',
            self::Competitions => 'competition format schedule officials rules مسابقات برنامه داوران آیین‌نامه',
            self::Evaluation => 'evaluation kpi post event review ارزیابی شاخص پس از رویداد',
        };
    }

    /** بودجه و ریسک همیشه نیازمند تأیید متخصص‌اند (مالی / ایمنی) */
    public function alwaysNeedsExpertReview(): bool
    {
        return in_array($this, [self::Budget, self::Risk], true);
    }

    public function toTaskModule(): TaskModule
    {
        return TaskModule::from($this->value);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $m): string => $m->value, self::cases());
    }
}
