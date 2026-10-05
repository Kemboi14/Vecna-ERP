> **Historical design note.** This document predates the October 2026 rebuild and does not describe the current system. See README.md and SYSTEM_ARCHITECTURE.md.

# Phase 4: Accounting & Compliance - System Design

## Phase Goal
Build comprehensive accounting and compliance system with Kenya-first features including KRA VAT reporting, M-Pesa reconciliation, and audit-ready financial records.

## Core Requirements

### 1. Chart of Accounts (Per Tenant)
- Standard Kenya accounting framework
- Customizable per business type
- Hierarchical account structure
- Opening/closing balance management

### 2. Double-Entry Ledger
- Immutable transaction records
- Automatic journal entry generation
- Balance validation
- Trial balance generation

### 3. Invoice & Receipt Management
- Customer invoicing
- Receipt generation
- Payment tracking
- Credit note management

### 4. Expense Tracking
- Categorized expenses
- Receipt attachment
- Approval workflows
- Reimbursement tracking

### 5. M-Pesa Integration
- Transaction reconciliation
- Automatic fee calculation
- Settlement tracking
- Dispute management

### 6. VAT Compliance
- 16% VAT calculation (Kenya standard)
- VAT-exempt items handling
- Input/output VAT tracking
- Quarterly VAT reporting

### 7. KRA Reporting
- VAT return format (iTAX compatible)
- Export functionality
- Historical data archiving
- Compliance status tracking

## Technical Architecture

### Database Schema Extensions

#### Enhanced Chart of Accounts
```sql
accounts:
- parent_id (hierarchy)
- account_type (asset/liability/equity/revenue/expense)
- vat_applicable (boolean)
- vat_rate (decimal)
- is_active (boolean)
- opening_balance (decimal)
- current_balance (decimal)
```

#### Enhanced Journal Entries
```sql
journal_entries:
- reference_number (auto-generated)
- transaction_date
- description
- status (draft/posted/void)
- total_debit (decimal)
- total_credit (decimal)
- created_by (user_id)
- approved_by (user_id, nullable)
- approved_at (timestamp, nullable)
```

#### VAT Tracking
```sql
vat_transactions:
- journal_entry_id (foreign key)
- vat_type (input/output)
- vat_amount (decimal)
- vat_rate (decimal)
- net_amount (decimal)
- gross_amount (decimal)
```

#### M-Pesa Transactions
```sql
mpesa_transactions:
- transaction_id (unique)
- phone_number
- amount (decimal)
- transaction_type
- transaction_date
- business_shortcode
- msisdn
- reference_id (links to sales/expenses)
- reconciliation_status
- fees (decimal)
```

### Business Logic Flow

#### Sales Transaction Flow
1. **Sale Creation** → Generate invoice
2. **VAT Calculation** → Apply 16% VAT (if applicable)
3. **Journal Entry** → Double-entry posting
4. **M-Pesa Payment** → Record and reconcile
5. **Receipt Generation** → Customer receipt

#### Purchase Transaction Flow
1. **Purchase Order** → Supplier order
2. **Goods Received** → Inventory update
3. **Invoice Processing** → Supplier invoice
4. **VAT Input** → Track input VAT
5. **Payment Processing** → M-Pesa/bank transfer

#### Expense Transaction Flow
1. **Expense Entry** → Categorize expense
2. **Receipt Upload** → Attach documentation
3. **Approval** → Manager approval workflow
4. **Payment** → Process payment
5. **Journal Entry** → Record expense

### Integration Points

#### Existing Phase 3 Integration
- **POS Sales** → Enhanced with VAT and invoicing
- **Purchasing** → Enhanced with supplier invoices
- **Inventory** → Cost of goods sold calculation
- **Finance** → Enhanced double-entry system

#### New Phase 4 Features
- **VAT Engine** → Centralized tax calculation
- **M-Pesa Gateway** → Transaction reconciliation
- **Reporting Engine** → KRA-compliant reports
- **Document Management** → Receipt/invoice storage

## Security & Compliance

### Data Protection
- **GDPR/KDPA Compliance** → Personal data protection
- **Financial Data Encryption** → Sensitive data protection
- **Audit Trail** → Immutable change tracking
- **Role-Based Access** → Principle of least privilege

### Financial Controls
- **Segregation of Duties** → Approval workflows
- **Transaction Limits** → User-based limits
- **Reconciliation Requirements** → Daily/monthly checks
- **Backup & Recovery** → Data protection

## Kenya-Specific Features

### VAT Compliance
- **16% Standard Rate** → Default VAT rate
- **Zero-Rated Items** → Exempt goods/services
- **Input VAT Credit** → Supplier VAT tracking
- **Quarterly Returns** → KRA filing preparation

### M-Pesa Integration
- **Daraja API** → Transaction processing
- **B2C/C2T** → Payment types
- **Reconciliation** → Automatic matching
- **Fee Calculation** → Transaction fee tracking

### KRA Integration
- **iTAX Format** → Standardized reporting
- **PIN Validation** → Taxpayer verification
- **Electronic Filing** → Direct submission
- **Compliance Status** → Real-time tracking

## Implementation Phases

### Phase 4.1: Core Accounting (Week 1-2)
- Enhanced Chart of Accounts
- Double-entry ledger improvements
- Basic financial reporting
- Trial balance generation

### Phase 4.2: Invoicing & Expenses (Week 3-4)
- Customer invoicing system
- Expense tracking with receipts
- Approval workflows
- Payment processing

### Phase 4.3: VAT & M-Pesa (Week 5-6)
- VAT calculation engine
- M-Pesa reconciliation
- Input/output VAT tracking
- Tax reporting preparation

### Phase 4.4: KRA Reporting (Week 7-8)
- KRA VAT return generation
- iTAX format compliance
- Historical data management
- Compliance dashboard

## Testing Strategy

### Unit Testing
- VAT calculation accuracy
- Journal entry balancing
- Exchange rate calculations
- Tax rate applications

### Integration Testing
- End-to-end transaction flows
- M-Pesa API integration
- KRA report generation
- Multi-tenant isolation

### Compliance Testing
- KRA format validation
- VAT calculation verification
- Audit trail completeness
- Data protection compliance

## Performance Considerations

### Database Optimization
- Indexed account lookups
- Partitioned journal entries by date
- Cached account balances
- Optimized reporting queries

### Background Processing
- VAT calculations queued
- M-Pesa reconciliation async
- Report generation scheduled
- Data archiving automated

## Monitoring & Alerts

### Financial Monitoring
- Daily balance reconciliation
- VAT liability tracking
- Cash flow monitoring
- Expense threshold alerts

### System Monitoring
- Transaction processing times
- API response monitoring
- Database performance
- Backup completion status

## Success Metrics

### Functional Requirements
- 100% accurate VAT calculations
- Sub-2-second transaction processing
- 99.9% M-Pesa reconciliation success
- KRA-compliant report generation

### Business Requirements
- Reduced manual accounting work by 80%
- Improved VAT compliance accuracy
- Faster financial closing cycles
- Enhanced audit readiness

---

*Design Date: December 19, 2025*
*Phase Status: Design Complete - Ready for Implementation*
