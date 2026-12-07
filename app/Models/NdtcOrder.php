<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class NdtcOrder extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'ndtc_orders';

    protected $fillable = [
        'vehicle_id',
        'created_by',
        'ndtc_order_id',
        'correlation_id',
        'vin',
        'vehicle_description',
        'transaction_type',
        'status',
        'ndtc_status',
        'transfer_date',
        'submission_count',
        'rejection_count',
        'finalized',
        'ready_to_finalize',
        'new_title_number',
        'approved_at',
        'rejected_at',
        'finalized_at',
        'cancelled_at',
        'order_payload',
        'champ_snapshot',
        'rejection_reasons',
        'last_webhook',
        'last_synced_at',
        'ready_for_documents_at',
        'ready_to_finalize_at'
    ];

    protected $casts = [
        'order_payload'     => 'array',
        'champ_snapshot'    => 'array',
        'rejection_reasons' => 'array',
        'last_webhook'      => 'array',
        'finalized'         => 'boolean',
        'ready_to_finalize' => 'boolean',
        'transfer_date'     => 'date',
        'approved_at'       => 'datetime',
        'rejected_at'       => 'datetime',
        'finalized_at'      => 'datetime',
        'cancelled_at'      => 'datetime',
        'last_synced_at' => 'datetime',
    ];

    // ── STATUS CONSTANTS ──────────────────────────────────────
    const STATUS_DRAFT               = 'DRAFT';
    const STATUS_READY_FOR_DOCUMENTS = 'READY_FOR_DOCUMENTS';
    const STATUS_READY_TO_FINALIZE   = 'READY_TO_FINALIZE';
    const STATUS_PROCESSING          = 'PROCESSING';
    const STATUS_MANUAL_REVIEW       = 'MANUAL_REVIEW';
    const STATUS_ON_HOLD             = 'ON_HOLD';
    const STATUS_APPROVED            = 'APPROVED';
    const STATUS_REJECTED            = 'REJECTED';
    const STATUS_AGING               = 'AGING';
    const STATUS_CANCELLED           = 'CANCELLED';
    const STATUS_TITLE_TERMINATED    = 'TITLE_TERMINATED';
    const STATUS_NOT_FOUND           = 'NOT_FOUND';

    // Terminal statuses — no further actions possible
    const TERMINAL_STATUSES = [
        self::STATUS_APPROVED,
        self::STATUS_CANCELLED,
        self::STATUS_TITLE_TERMINATED,
    ];

    // ── RELATIONSHIPS ─────────────────────────────────────────
    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function documents()
    {
        return $this->hasMany(NdtcOrderDocument::class, 'ndtc_order_id');
    }

    public function webhookLogs()
    {
        return $this->hasMany(NdtcWebhookLog::class, 'order_id');
    }

    public function rejectionHistory()
    {
        return $this->hasMany(NdtcRejectionHistory::class, 'ndtc_order_id');
    }

    // ── SCOPES ───────────────────────────────────────────────
    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function apiCallLogs()
    {
        return $this->hasMany(NdtcApiCallLog::class, 'ndtc_order_id', 'ndtc_order_id')->latest();
    }

    public function scopeActive($query)
    {
        return $query->whereNotIn('status', self::TERMINAL_STATUSES);
    }

    public function scopeRejected($query)
    {
        return $query->where('status', self::STATUS_REJECTED);
    }

    public function scopeAwaitingAction($query)
    {
        // Orders that need agent attention
        return $query->whereIn('status', [
            self::STATUS_DRAFT,
            self::STATUS_READY_FOR_DOCUMENTS,
            self::STATUS_READY_TO_FINALIZE,
            self::STATUS_REJECTED,
            self::STATUS_AGING,
        ]);
    }

    // ── STATUS HELPERS ────────────────────────────────────────
    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES);
    }

    // CHAMP accepts updates only before finalize or after a rejection
    public function canBeEdited(): bool
    {
        return $this->isRejected() || (!$this->finalized && !$this->isTerminal());
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function canBeFinalized(): bool
    {
        return !$this->finalized;
    }

    public function canBeCancelled(): bool
    {
        return !$this->isTerminal() && !in_array($this->status, [
            self::STATUS_PROCESSING,
            self::STATUS_MANUAL_REVIEW,
            self::STATUS_ON_HOLD,
        ]);
    }

    // Documents may only be created while the order is in the client's hands:
    // after Ready For Documents / Ready To Finalize, or after a rejection.
    public function canAcceptDocuments(): bool
    {
        return in_array($this->status, [
            self::STATUS_READY_FOR_DOCUMENTS,
            self::STATUS_READY_TO_FINALIZE,
            self::STATUS_REJECTED,
        ], true);
    }

    public function canBeResubmitted(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function displayData()
    {
        if ($this->champ_snapshot) {
            $snap = $this->champ_snapshot;

            return [
                'source'     => 'synced',
                'vehicle'    => $snap['evidenceDetail']['vehicleDetails'] ?? [],
                'title'      => $snap['evidenceDetail']['existingTitle'] ?? [],
                'disposing'  => $snap['stakeholders']['disposingEntities'][0] ?? [],
                'acquiring'  => $snap['stakeholders']['acquiringEntity'] ?? [],
                'titleWork'  => $snap['stakeholders']['titleWorkEntity'] ?? [],
            ];
        }

        $payload  = $this->order_payload ?? [];
        $evidence = $payload['evidence'] ?? [];

        return [
            'source'     => 'submitted',
            'vehicle'    => $evidence['vehicle'] ?? [],
            'title'      => $evidence['existingTitle'] ?? [],
            'disposing'  => $evidence['disposingEntities'][0] ?? [],
            'acquiring'  => $payload['acquiringEntity'] ?? [],
            'titleWork'  => $payload['titleWorkEntity'] ?? [],
        ];
    }

    private static function statusRank(string $status): int
    {
        return match ($status) {
            self::STATUS_DRAFT               => 1,
            self::STATUS_READY_FOR_DOCUMENTS => 2,
            self::STATUS_READY_TO_FINALIZE   => 3,
            self::STATUS_PROCESSING,
            self::STATUS_MANUAL_REVIEW,
            self::STATUS_ON_HOLD             => 5,
            self::STATUS_REJECTED,
            self::STATUS_CANCELLED           => 6,
            self::STATUS_APPROVED,
            self::STATUS_TITLE_TERMINATED    => 7,
            default                          => 0,
        };
    }

    public function applyStatusIfAdvanced(string $newStatus): void
    {
        if (self::statusRank($newStatus) >= self::statusRank($this->status)) {
            $this->status = $newStatus;
            $this->save();
        }
    }
}
