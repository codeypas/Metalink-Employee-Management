<?php

namespace App\Models;

use App\Support\Duration;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'user_id', 'work_date', 'clock_in_at', 'clock_out_at', 'break_seconds', 'worked_seconds', 'is_late',
    'late_minutes', 'auto_closed', 'work_mode', 'status', 'updated_by', 'clock_out_reminded_at', 'clock_in_ip', 'note', 'approval_status', 'approved_by', 'approved_at',
])]
class AttendanceDay extends Model
{
    use HasFactory;

    /**
     * Managers can fix a day's times for this many days, today included. Older days are locked for everyone.
     */
    public const EDITABLE_DAYS = 7;

    /**
     * Statuses a manager can set by hand. Without one, the status follows the clock.
     *
     * @var array<string, string>
     */
    public const STATUSES = [
        'no_show' => 'No-show',
        'sick' => 'Sick',
        'excused' => 'Excused absence',
    ];

    /**
     * @var array<string, string>
     */
    public const WORK_MODES = ['office' => 'In office', 'remote' => 'Remote', 'field' => 'Client site'];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'clock_in_at' => 'datetime',
            'clock_out_at' => 'datetime',
            'approved_at' => 'datetime',
            'clock_out_reminded_at' => 'datetime',
            'is_late' => 'boolean',
            'auto_closed' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public static function isEditableDate(CarbonInterface $date): bool
    {
        $day = $date->copy()->startOfDay();

        return $day->lessThanOrEqualTo(today()) && $day->greaterThanOrEqualTo(today()->subDays(self::EDITABLE_DAYS - 1));
    }

    public function isEditable(): bool
    {
        return self::isEditableDate($this->work_date);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * The status a manager marked by hand, such as "Sick", or null.
     */
    public function markedStatusLabel(): ?string
    {
        return self::STATUSES[$this->status] ?? null;
    }

    public function breaks(): HasMany
    {
        return $this->hasMany(BreakSession::class);
    }

    public function activeBreak(): HasOne
    {
        return $this->hasOne(BreakSession::class)->whereNull('ended_at')->latestOfMany('started_at');
    }

    public function isOpen(): bool
    {
        return $this->clock_in_at !== null && $this->clock_out_at === null;
    }

    public function isOnBreak(): bool
    {
        return $this->isOpen() && $this->activeBreak !== null;
    }

    /**
     * Break time so far, including a break that is still running.
     */
    public function currentBreakSeconds(): int
    {
        $running = $this->activeBreak ? (int) $this->activeBreak->started_at->diffInSeconds(now()) : 0;

        return $this->break_seconds + $running;
    }

    /**
     * Worked time so far: elapsed time minus breaks.
     */
    public function currentWorkedSeconds(): int
    {
        if (! $this->clock_in_at) {
            return 0;
        }

        if (! $this->isOpen()) {
            return $this->worked_seconds;
        }

        return max(0, (int) $this->clock_in_at->diffInSeconds(now()) - $this->currentBreakSeconds());
    }

    /**
     * How late the clock-in was, e.g. "25m late", or null when on time.
     */
    public function lateLabel(): ?string
    {
        return $this->is_late ? Duration::minutes($this->late_minutes).' late' : null;
    }

    public function breakOverrunSeconds(): int
    {
        return max(0, $this->currentBreakSeconds() - Setting::breakAllowanceSeconds());
    }

    public function workedHours(): float
    {
        return round($this->currentWorkedSeconds() / 3600, 2);
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isOnBreak() => 'On break',
            $this->isOpen() => 'Working',
            $this->clock_out_at !== null => 'Clocked out',
            default => 'Not started',
        };
    }
}
