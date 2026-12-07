<?php

namespace App\Actions\Ndtc;

use App\Models\NdtcOrder;
use App\Models\NdtcOrderDocument;
use App\Services\Ndtc\NdtcApiService;

class SyncOrderFromChamp
{
    public function __construct(private NdtcApiService $api) {}

    /**
     * @throws \Exception if the API call itself fails
     */
    public function execute(NdtcOrder $order): void
    {
        if (!$order->ndtc_order_id) {
            throw new \Exception('Order has not been submitted to NDTC yet.');
        }

        $response   = $this->api->getOrder($order->ndtc_order_id);
        $ndtcStatus = $response['orderStatus'] ?? $order->ndtc_status;

        if ($ndtcStatus) {
            $order->applyStatusIfAdvanced($this->mapOrderStatusToAppStatus($ndtcStatus));
        }

        $vehicle = $response['evidenceDetail']['vehicleDetails'] ?? [];
        $description = trim(implode(' ', array_filter([
            $vehicle['year'] ?? null, $vehicle['make'] ?? null, $vehicle['model'] ?? null,
        ])));

        $order->update([
            // CHAMP is the source of truth: mirror the fields the page reads from local columns
            'transfer_date'       => isset($response['transferDate'])
                ? substr($response['transferDate'], 0, 10)
                : $order->transfer_date,
            'transaction_type'    => $response['transactionType'] ?? $order->transaction_type,
            'vehicle_description' => $description ?: $order->vehicle_description,
            'ndtc_status'     => $ndtcStatus,
            'champ_snapshot'  => $response,
            'last_synced_at'  => now(),
        ]);

        $remoteDocs = collect($response['evidenceDetail']['attachedDocuments'] ?? []);
        $remoteIds  = $remoteDocs->pluck('id')->filter()->all();

        foreach ($remoteDocs as $remoteDoc) {
            //dump($remoteDoc['id']);
            $localDoc = $order->documents()
                ->where('ndtc_document_id', $remoteDoc['id'])
                ->first();

            if ($localDoc) {
                $localDoc->update([
                    'status'            => NdtcOrderDocument::STATUS_UPLOADED,
                    'file_display_name' => $remoteDoc['fileDisplayName'] ?? $localDoc->file_display_name,
                    'file_mime_type'    => $remoteDoc['fileType'] ?? $localDoc->file_mime_type,
                    'file_size_bytes'   => $remoteDoc['byteSize'] ?? $localDoc->file_size_bytes,
                    'upload_error'      => null,
                ]);
            } else {
                $order->documents()->create([
                    'ndtc_document_id'    => $remoteDoc['id'],
                    'document_content'    => $remoteDoc['documentContent'] ?? 'OTHER_EVIDENCE',
                    'file_display_name'   => $remoteDoc['fileDisplayName'] ?? null,
                    'file_mime_type'      => $remoteDoc['fileType'] ?? null,
                    'file_size_bytes'     => $remoteDoc['byteSize'] ?? null,
                    'status'              => NdtcOrderDocument::STATUS_UPLOADED,
                    'is_system_generated' => true,
                    'uploaded_at'         => now(),
                ]);
            }
        }

        $order->documents()
            ->whereNotNull('ndtc_document_id')
            ->whereNotIn('ndtc_document_id', $remoteIds)
            ->get()
            // CHAMP dropped or regenerated these (e.g. a new title application after an edit): remove, don't keep id-less rows
            ->each->delete();
    }

    private function mapOrderStatusToAppStatus(string $ndtcOrderStatus): string
    {
        return match ($ndtcOrderStatus) {
            'DRAFT'                          => NdtcOrder::STATUS_DRAFT,
            'PROCESSING'                      => NdtcOrder::STATUS_PROCESSING,
            'MANUAL_REVIEW_REQUIRED'         => NdtcOrder::STATUS_MANUAL_REVIEW,
            'AUTO_APPROVED',
            'AUTO_APPROVED_WITH_CORRECTIONS',
            'MANUALLY_APPROVED',
            'COMPLETED'                      => NdtcOrder::STATUS_APPROVED,
            'AUTO_REJECTED',
            'MANUALLY_REJECTED'              => NdtcOrder::STATUS_REJECTED,
            'CANCELLED'                      => NdtcOrder::STATUS_CANCELLED,
            'TITLE_TERMINATED'               => NdtcOrder::STATUS_TITLE_TERMINATED,
            'TITLE_REACTIVATED'              => NdtcOrder::STATUS_APPROVED,
            default                          => $ndtcOrderStatus,
        };
    }
}
