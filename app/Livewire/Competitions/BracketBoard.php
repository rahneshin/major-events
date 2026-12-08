<?php

declare(strict_types=1);

namespace App\Livewire\Competitions;

use App\Enums\MatchStatus;
use App\Enums\StageFormat;
use App\Models\Competition;
use App\Models\SportMatch;
use App\Services\Competitions\Engine\DoubleEliminationGenerator;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Step 12F — نمای فقط‌خواندنی جدول حذفی (برنده‌ها / بازنده‌ها / فینال بزرگ).
 * ثبت نتیجه همچنان در بخش «برنامه‌ی بازی‌ها» است؛ اینجا فقط وضعیت و مسیر پیشروی دیده می‌شود.
 */
class BracketBoard extends Component
{
    public Competition $competition;

    public function mount(Competition $competition): void
    {
        $this->authorize('view', $competition);
        $this->competition = $competition;
    }

    public function render(): View
    {
        $stage = $this->competition->stages()->where('format', StageFormat::DoubleElim->value)->first();

        $columns = [];
        $labels = [];

        if ($stage !== null) {
            $matches = $stage->matches()->with(['a', 'b'])->orderBy('number')->get();
            $k = (int) $stage->config('bracket.winners_rounds', 0);
            $l = (int) $stage->config('bracket.losers_rounds', 0);

            foreach ($matches as $match) {
                $columns[$match->bracket][(int) $match->round][] = $match;
            }

            foreach ([DoubleEliminationGenerator::WINNERS, DoubleEliminationGenerator::LOSERS, DoubleEliminationGenerator::GRAND_FINAL] as $bracket) {
                if (! isset($columns[$bracket])) {
                    continue;
                }

                ksort($columns[$bracket]);
                foreach (array_keys($columns[$bracket]) as $round) {
                    $labels[$bracket][$round] = $this->roundLabel($bracket, $round, $k, $l);
                }
            }
        }

        return view('livewire.competitions.bracket-board', [
            'stage' => $stage,
            'columns' => $columns,
            'labels' => $labels,
        ]);
    }

    private function roundLabel(string $bracket, int $round, int $winnersRounds, int $losersRounds): string
    {
        if ($bracket === DoubleEliminationGenerator::GRAND_FINAL) {
            return $round === 1 ? __('bracket.ui.grand_final') : __('bracket.ui.grand_final_reset');
        }

        $total = $bracket === DoubleEliminationGenerator::WINNERS ? $winnersRounds : $losersRounds;

        return match (true) {
            $total > 0 && $round === $total => __('bracket.ui.round_final_' . $bracket),
            default => __('bracket.ui.round_n', ['n' => fa_num($round)]),
        };
    }

    /**
     * متن یک سمت بازی: نام شرکت‌کننده، یا منبعی که او از آن می‌آید.
     */
    public function slot(SportMatch $match, string $side): string
    {
        $name = $side === 'a' ? $match->a?->name : $match->b?->name;
        if ($name !== null) {
            return $name;
        }

        $source = $side === 'a' ? $match->a_source : $match->b_source;

        return match (true) {
            is_array($source) && isset($source['winner_of']) => __('bracket.ui.winner_of', ['n' => fa_num($source['winner_of'])]),
            is_array($source) && isset($source['loser_of']) => __('bracket.ui.loser_of', ['n' => fa_num($source['loser_of'])]),
            is_array($source) && isset($source['reset_of']) => __('bracket.ui.reset_side_' . $side),
            default => '—',
        };
    }

    public function statusLabel(SportMatch $match): string
    {
        return match (true) {
            $match->status === MatchStatus::Cancelled => __('bracket.ui.not_needed'),
            $match->winner_id !== null && $match->result_status !== null => __('bracket.ui.done'),
            $match->a_id !== null && $match->b_id !== null => __('bracket.ui.ready'),
            default => __('bracket.ui.waiting'),
        };
    }
}
