> **Historical design note.** This document predates the October 2026 rebuild and does not describe the current system. See README.md and SYSTEM_ARCHITECTURE.md.

# Phase 3: Inventory + POS + Purchasing + Accounting Implementation

## Overview
Phase 3 implements the core ERP functionality with integrated inventory management, point-of-sale system, purchasing workflow, and double-entry accounting. This phase delivers the first real business value with complete transaction flows.

## Architecture

### Multi-Module Integration
- **Inventory Module**: Product catalog, stock management, locations, movements
- **POS Module**: Sales terminal, cart management, payment processing
- **Purchasing Module**: Purchase orders, goods receipt, supplier management
- **Finance Module**: Double-entry accounting, chart of accounts, journal entries

### Data Flow
```
Purchase Order → Goods Received → Stock In → POS Sale → Stock Out → Accounting
```

## Key Features Implemented

### 1. Inventory Management
- **Products**: Categories, units, pricing, barcodes, alert levels
- **Locations**: Multi-location stock (shops, warehouses)
- **Stock Management**: Real-time quantity tracking
- **Stock Movements**: Complete audit trail with references

### 2. Point of Sale (POS)
- **POS Terminal**: Livewire-based interactive sales interface
- **Cart Management**: Add/remove items, quantity validation
- **Payment Processing**: Cash, M-Pesa, card methods
- **Stock Integration**: Real-time stock deduction and validation

### 3. Purchasing Workflow
- **Purchase Orders**: Supplier orders with item details
- **Goods Received**: Receipt and stock update process
- **Bill Management**: Supplier invoice tracking
- **Stock Integration**: Automatic stock increase on receipt

### 4. Accounting System
- **Chart of Accounts**: Complete Kenya-first accounting structure
- **Double-Entry Journal**: Automated journal entry creation
- **Transaction Tracking**: Sales, purchases, expenses
- **Account Balances**: Real-time balance calculations

## Technical Implementation

### Database Schema

#### Core Tables
- `products` - Product catalog with pricing and alerts
- `locations` - Multi-location stock management
- `stocks` - Current stock levels per product/location
- `stock_movements` - Complete stock movement audit trail
- `sales` - POS sales transactions
- `sale_items` - Individual sale line items
- `purchase_orders` - Supplier purchase orders
- `goods_received` - Goods receipt records
- `accounts` - Chart of accounts
- `journal_entries` - Double-entry journal records
- `journal_entry_lines` - Individual journal line items

### Key Relationships
- Products → Stocks (1:N) - Stock per location
- Products → Stock Movements (1:N) - Movement history
- Sales → Sale Items (1:N) - Sale details
- Purchase Orders → Goods Received (1:N) - Receipt tracking
- Journal Entries → Journal Entry Lines (1:N) - Double entries

### Business Logic Integration

#### POS Sales Flow
1. **Cart Management**: Add products with stock validation
2. **Checkout**: Create sale record and items
3. **Stock Deduction**: Automatic stock quantity reduction
4. **Stock Movement**: Create audit trail entry
5. **Accounting**: Generate double-entry journal entries

#### Purchase Order Flow
1. **PO Creation**: Supplier order with items
2. **Goods Receipt**: Receive items and update stock
3. **Stock Increase**: Automatic stock quantity addition
4. **Stock Movement**: Create inbound movement record
5. **Accounting**: Generate purchase-related entries

#### Accounting Integration
- **Sales**: Debit Cash, Credit Revenue
- **Purchases**: Debit Inventory, Credit Accounts Payable
- **Expenses**: Debit Expense, Credit Cash/Payable

## Observer Pattern Implementation

### Finance Observers
- `SaleObserver`: Creates transactions and journal entries for sales
- `ExpenseObserver`: Handles expense accounting entries

### Inventory Observers
- `SaleObserver`: Records stock movements for sales
- `GoodsReceivedObserver`: Records stock movements for purchases

## Services

### StockAlertService
- **Low Stock Detection**: Products below alert quantity
- **Out of Stock Detection**: Zero stock items
- **Location-based Alerts**: Per-location stock checking

### Usage
```php
$alertService = new StockAlertService();
$lowStock = $alertService->getLowStockProducts();
$outOfStock = $alertService->getOutOfStockProducts();
```

## Frontend Components

### POS Terminal (Livewire)
- **Product Search**: Real-time product lookup
- **Cart Management**: Interactive cart with validation
- **Stock Validation**: Prevents overselling
- **Payment Processing**: Multiple payment methods

### Filament Resources
- **ProductResource**: Product catalog management
- **StockResource**: Stock level monitoring
- **SaleResource**: Sales transaction management
- **PurchaseOrderResource**: Purchase order workflow
- **AccountResource**: Chart of accounts management

## Security & Multi-Tenancy

### Tenant Isolation
- All models use tenant-scoped queries
- Stock movements are tenant-isolated
- Accounting entries are tenant-specific
- No cross-tenant data access

### Role-Based Permissions
- `view_inventory`: View products and stock
- `manage_inventory`: Edit products and stock
- `view_pos`: Access POS terminal
- `create_sales`: Process sales transactions
- `view_reports`: Access financial reports

## Testing Strategy

### Integration Points Tested
1. **POS Sales**: Stock deduction → Movement recording → Accounting entries
2. **Purchase Receipt**: Stock increase → Movement recording → Cost accounting
3. **Low Stock Alerts**: Alert threshold detection and notification
4. **Multi-Location**: Stock tracking across multiple locations

### Test Coverage
- Unit tests for business logic
- Feature tests for complete workflows
- Tenant isolation verification
- Accounting balance validation

## Deployment Considerations

### Database Performance
- Indexed foreign keys for fast joins
- Composite indexes on frequently queried columns
- Tenant-scoped queries for performance

### Queue Processing
- Stock movement recording can be queued
- Accounting entries can be processed asynchronously
- Low stock alerts can be batch processed

### Monitoring
- Stock level monitoring alerts
- Accounting balance reconciliation
- Transaction volume tracking

## Future Enhancements

### Phase 4 Preparations
- **Advanced Reporting**: Financial statements and inventory reports
- **Barcode Scanning**: Hardware integration for POS
- **Supplier Portal**: External supplier access
- **Multi-Currency**: Kenya Shilling with forex support

### Scalability
- **Caching**: Redis for stock levels and product data
- **Background Jobs**: Heavy accounting calculations
- **Database Optimization**: Partitioning for large datasets

## Troubleshooting

### Common Issues
1. **Stock Mismatches**: Check stock_movement table for audit trail
2. **Accounting Imbalances**: Verify journal_entry_lines balance
3. **Tenant Isolation**: Ensure all queries use tenant context
4. **Permission Errors**: Check user roles and assignments

### Debug Tools
- `php artisan tenants:list` - Verify tenant setup
- Stock movement logs for audit trails
- Journal entry verification for accounting

## Conclusion

Phase 3 successfully implements a complete ERP core with integrated inventory, POS, purchasing, and accounting functionality. The system provides:

- **Real-time Stock Management**: Multi-location inventory tracking
- **Complete Sales Workflow**: POS with automatic accounting
- **Purchase Management**: End-to-end procurement process
- **Double-Entry Accounting**: Compliant financial tracking
- **Tenant Isolation**: Secure multi-tenant architecture

The implementation follows clean architecture principles with proper separation of concerns, comprehensive testing, and future extensibility.

---

*Implementation Date: December 19, 2025*
*Phase Status: Complete*
