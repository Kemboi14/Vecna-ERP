<?php

namespace Modules\CRM\Services;

use Modules\CRM\Models\Customer;
use Modules\CRM\Models\Lead;
use Modules\CRM\Models\Supplier;
use Modules\CRM\Models\PurchaseOrder;
use Modules\CRM\Models\DeliveryTracking;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CRMService
{
    public function createCustomer(array $data): Customer
    {
        $data['customer_code'] = $this->generateCustomerCode();
        $data['status'] = 'lead';
        $data['created_by'] = auth()->id();
        $data['tenant_id'] = tenant()?->id;

        return Customer::create($data);
    }

    public function updateCustomer(int $customerId, array $data): Customer
    {
        $customer = Customer::findOrFail($customerId);
        $customer->update($data);
        return $customer;
    }

    public function createLead(array $data): Lead
    {
        $data['lead_number'] = $this->generateLeadCode();
        $data['status'] = 'new';
        $data['created_by'] = auth()->id();
        $data['tenant_id'] = tenant()?->id;

        return Lead::create($data);
    }

    public function updateLead(int $leadId, array $data): Lead
    {
        $lead = Lead::findOrFail($leadId);
        $lead->update($data);
        return $lead;
    }

    public function convertLeadToCustomer(int $leadId, array $customerData = null): Customer
    {
        $lead = Lead::findOrFail($leadId);
        
        if (!$customerData) {
            $customerData = [
                'company_name' => $lead->company_name,
                'contact_person' => $lead->full_name,
                'email' => $lead->email,
                'phone' => $lead->phone,
                'mobile' => $lead->mobile,
                'address' => $lead->address,
                'city' => $lead->city,
                'customer_type' => 'business',
                'status' => 'active',
                'assigned_to' => $lead->assigned_to,
            ];
        }

        $customer = $lead->convertToCustomer();
        return $customer;
    }

    public function createSupplier(array $data): Supplier
    {
        $data['supplier_code'] = $this->generateSupplierCode();
        $data['status'] = 'active';
        $data['created_by'] = auth()->id();
        $data['tenant_id'] = tenant()?->id;

        return Supplier::create($data);
    }

    public function updateSupplier(int $supplierId, array $data): Supplier
    {
        $supplier = Supplier::findOrFail($supplierId);
        $supplier->update($data);
        return $supplier;
    }

    public function createPurchaseOrder(array $data): PurchaseOrder
    {
        $data['order_number'] = $this->generatePurchaseOrderCode();
        $data['order_date'] = now()->toDateString();
        $data['status'] = 'draft';
        $data['net_amount'] = $data['total_amount'] - ($data['tax_amount'] ?? 0);
        $data['created_by'] = auth()->id();
        $data['tenant_id'] = tenant()?->id;

        return PurchaseOrder::create($data);
    }

    public function approvePurchaseOrder(int $purchaseOrderId): PurchaseOrder
    {
        $purchaseOrder = PurchaseOrder::findOrFail($purchaseOrderId);
        $purchaseOrder->approve(auth()->id());
        return $purchaseOrder;
    }

    public function createDeliveryTracking(array $data): DeliveryTracking
    {
        $data['tracking_number'] = $this->generateTrackingNumber();
        $data['status'] = 'pending';
        $data['created_by'] = auth()->id();
        $data['tenant_id'] = tenant()?->id;

        return DeliveryTracking::create($data);
    }

    public function updateDeliveryStatus(int $trackingId, string $status, array $event = []): DeliveryTracking
    {
        $tracking = DeliveryTracking::findOrFail($trackingId);
        $tracking->updateStatus($status, $event);
        return $tracking;
    }

    public function getCustomerReport(Carbon $startDate, Carbon $endDate, ?int $assignedTo = null): array
    {
        $query = Customer::whereBetween('created_at', [$startDate, $endDate]);

        if ($assignedTo) {
            $query->where('assigned_to', $assignedTo);
        }

        $customers = $query->get();

        $summary = [
            'total_customers' => $customers->count(),
            'active_customers' => $customers->where('status', 'active')->count(),
            'lead_customers' => $customers->where('status', 'lead')->count(),
            'prospect_customers' => $customers->where('status', 'prospect')->count(),
            'total_credit_limit' => $customers->sum('credit_limit'),
            'average_credit_limit' => $customers->avg('credit_limit'),
        ];

        $byType = $customers->groupBy('customer_type')
            ->map(function ($customers, $type) {
                return [
                    'type' => $type,
                    'count' => $customers->count(),
                    'total_credit_limit' => $customers->sum('credit_limit'),
                ];
            })
            ->values();

        $byIndustry = $customers->groupBy('industry')
            ->map(function ($customers, $industry) {
                return [
                    'industry' => $industry,
                    'count' => $customers->count(),
                ];
            })
            ->values();

        return [
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
            'summary' => $summary,
            'by_type' => $byType,
            'by_industry' => $byIndustry,
            'customers' => $customers,
        ];
    }

    public function getLeadReport(Carbon $startDate, Carbon $endDate, ?int $assignedTo = null): array
    {
        $query = Lead::whereBetween('created_at', [$startDate, $endDate]);

        if ($assignedTo) {
            $query->where('assigned_to', $assignedTo);
        }

        $leads = $query->get();

        $summary = [
            'total_leads' => $leads->count(),
            'new_leads' => $leads->where('status', 'new')->count(),
            'qualified_leads' => $leads->where('status', 'qualified')->count(),
            'won_leads' => $leads->where('status', 'won')->count(),
            'lost_leads' => $leads->where('status', 'lost')->count(),
            'total_estimated_value' => $leads->sum('estimated_value'),
            'conversion_rate' => $this->calculateConversionRate($leads),
        ];

        $bySource = $leads->groupBy('source')
            ->map(function ($leads, $source) {
                return [
                    'source' => $source,
                    'count' => $leads->count(),
                    'conversion_rate' => $this->calculateConversionRate($leads),
                    'total_value' => $leads->sum('estimated_value'),
                ];
            })
            ->values();

        $byStatus = $leads->groupBy('status')
            ->map(function ($leads, $status) {
                return [
                    'status' => $status,
                    'count' => $leads->count(),
                    'total_value' => $leads->sum('estimated_value'),
                ];
            })
            ->values();

        return [
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
            'summary' => $summary,
            'by_source' => $bySource,
            'by_status' => $byStatus,
            'leads' => $leads,
        ];
    }

    public function getSupplierReport(Carbon $startDate, Carbon $endDate): array
    {
        $suppliers = Supplier::whereBetween('created_at', [$startDate, $endDate])->get();

        $summary = [
            'total_suppliers' => $suppliers->count(),
            'active_suppliers' => $suppliers->where('status', 'active')->count(),
            'average_rating' => $suppliers->avg('rating'),
            'total_credit_limit' => $suppliers->sum('credit_limit'),
            'average_delivery_time' => $suppliers->avg('delivery_lead_time_days'),
        ];

        $byType = $suppliers->groupBy('supplier_type')
            ->map(function ($suppliers, $type) {
                return [
                    'type' => $type,
                    'count' => $suppliers->count(),
                    'average_rating' => $suppliers->avg('rating'),
                ];
            })
            ->values();

        $byStatus = $suppliers->groupBy('status')
            ->map(function ($suppliers, $status) {
                return [
                    'status' => $status,
                    'count' => $suppliers->count(),
                ];
            })
            ->values();

        return [
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
            'summary' => $summary,
            'by_type' => $byType,
            'by_status' => $byStatus,
            'suppliers' => $suppliers,
        ];
    }

    public function getSalesPipelineReport(Carbon $startDate, Carbon $endDate): array
    {
        $purchaseOrders = PurchaseOrder::whereBetween('order_date', [$startDate, $endDate])
            ->with(['supplier', 'customer'])
            ->get();

        $summary = [
            'total_orders' => $purchaseOrders->count(),
            'total_value' => $purchaseOrders->sum('total_amount'),
            'delivered_orders' => $purchaseOrders->where('status', 'delivered')->count(),
            'pending_orders' => $purchaseOrders->whereIn('status', ['draft', 'sent', 'approved'])->count(),
            'overdue_orders' => $purchaseOrders->filter(fn($po) => $po->isOverdue())->count(),
            'average_order_value' => $purchaseOrders->avg('total_amount'),
        ];

        $bySupplier = $purchaseOrders->groupBy('supplier.company_name')
            ->map(function ($orders, $supplier) {
                return [
                    'supplier' => $supplier,
                    'orders' => $orders->count(),
                    'total_value' => $orders->sum('total_amount'),
                    'delivered' => $orders->where('status', 'delivered')->count(),
                ];
            })
            ->values();

        $byStatus = $purchaseOrders->groupBy('status')
            ->map(function ($orders, $status) {
                return [
                    'status' => $status,
                    'count' => $orders->count(),
                    'total_value' => $orders->sum('total_amount'),
                ];
            })
            ->values();

        return [
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
            'summary' => $summary,
            'by_supplier' => $bySupplier,
            'by_status' => $byStatus,
            'orders' => $purchaseOrders,
        ];
    }

    private function generateCustomerCode(): string
    {
        $prefix = 'CUST';
        $lastCode = Customer::where('customer_code', 'like', $prefix . '%')
            ->orderBy('customer_code', 'desc')
            ->value('customer_code');

        if ($lastCode) {
            $number = (int) substr($lastCode, strlen($prefix)) + 1;
        } else {
            $number = 1;
        }

        return $prefix . str_pad($number, 5, '0', STR_PAD_LEFT);
    }

    private function generateLeadCode(): string
    {
        $prefix = 'LEAD';
        $lastCode = Lead::where('lead_number', 'like', $prefix . '%')
            ->orderBy('lead_number', 'desc')
            ->value('lead_number');

        if ($lastCode) {
            $number = (int) substr($lastCode, strlen($prefix)) + 1;
        } else {
            $number = 1;
        }

        return $prefix . str_pad($number, 5, '0', STR_PAD_LEFT);
    }

    private function generateSupplierCode(): string
    {
        $prefix = 'SUP';
        $lastCode = Supplier::where('supplier_code', 'like', $prefix . '%')
            ->orderBy('supplier_code', 'desc')
            ->value('supplier_code');

        if ($lastCode) {
            $number = (int) substr($lastCode, strlen($prefix)) + 1;
        } else {
            $number = 1;
        }

        return $prefix . str_pad($number, 5, '0', STR_PAD_LEFT);
    }

    private function generatePurchaseOrderCode(): string
    {
        $prefix = 'PO';
        $lastCode = PurchaseOrder::where('order_number', 'like', $prefix . '%')
            ->orderBy('order_number', 'desc')
            ->value('order_number');

        if ($lastCode) {
            $number = (int) substr($lastCode, strlen($prefix)) + 1;
        } else {
            $number = 1;
        }

        return $prefix . str_pad($number, 6, '0', STR_PAD_LEFT);
    }

    private function generateTrackingNumber(): string
    {
        $prefix = 'TRK';
        $lastCode = DeliveryTracking::where('tracking_number', 'like', $prefix . '%')
            ->orderBy('tracking_number', 'desc')
            ->value('tracking_number');

        if ($lastCode) {
            $number = (int) substr($lastCode, strlen($prefix)) + 1;
        } else {
            $number = 1;
        }

        return $prefix . str_pad($number, 8, '0', STR_PAD_LEFT);
    }

    private function calculateConversionRate($leads): float
    {
        $total = $leads->count();
        $won = $leads->where('status', 'won')->count();

        return $total > 0 ? ($won / $total) * 100 : 0;
    }
}
