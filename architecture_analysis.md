# 🏗️ BengkelPro v2.0 — Architecture & Implementation Analysis

## 1. Database Recommendation

### Why NOT SQLite (Current Setup)

| Limitation | Impact on BengkelPro |
|-----------|---------------------|
| Single-writer lock | ❌ Multi-terminal POS is impossible — cashiers block each other |
| No concurrent writes | ❌ Warehouse + Kasir + Admin writing simultaneously = deadlocks |
| No stored procedures | ❌ FIFO batch deduction needs atomic DB-level operations |
| No user-level access control | ❌ Can't enforce RBAC at DB layer |
| File-based | ❌ Risk of corruption under concurrent load |

> [!CAUTION]
> SQLite is completely unsuitable for this project. The multi-terminal POS requirement (M5) alone disqualifies it.

### Recommended: MySQL 8.0+

| Criteria | MySQL 8 | PostgreSQL 15 | SQLite |
|----------|:-------:|:-------------:|:------:|
| Concurrent multi-terminal POS | ✅ | ✅ | ❌ |
| FIFO batch queries (window functions) | ✅ | ✅ | ⚠️ Limited |
| Full-text search (M5-1) | ✅ Native FULLTEXT | ✅ tsvector | ❌ |
| Laravel Sail native support | ✅ First-class | ✅ First-class | ✅ |
| Laravel ecosystem familiarity | ✅ Most common | ⚠️ Less common | ✅ |
| InnoDB row-level locking | ✅ Critical for POS | ✅ MVCC | ❌ |
| JSON columns (for metadata) | ✅ | ✅ Better | ⚠️ |
| Hosting availability (Indonesia) | ✅ Ubiquitous | ⚠️ Less common | ✅ |
| Dev team learning curve | ✅ Low | ⚠️ Medium | ✅ |

> [!IMPORTANT]
> **MySQL 8** is the best fit because:
> 1. Row-level locking (InnoDB) handles concurrent POS terminals
> 2. Native `FULLTEXT` index for product search
> 3. Window functions (`ROW_NUMBER`, `SUM OVER`) for FIFO deduction queries
> 4. Most common DB in Indonesian Laravel hosting (VPS, shared hosting, cloud)
> 5. Laravel Sail has first-class MySQL support

---

## 2. Module Dependency Analysis

```mermaid
graph TD
    M10["🔒 M10: RBAC & Security<br/>(Foundation)"]
    M1["🏢 M1: Multi-Entity & FIFO<br/>(Foundation)"]
    M2A["📋 M2-A: Master Reference<br/>(Lookup Tables)"]
    M2B["📦 M2-B: Master Products"]
    M2C["🎁 M2-C: Bundling & BOM"]
    M3["💲 M3: Price Engine"]
    M4["👥 M4: Customer Management"]
    M7A["📝 M7: HR - Attendance"]
    M7B["💰 M7: HR - Payroll"]
    M5["🛒 M5: POS"]
    M6["🏭 M6: Warehouse & Stock"]
    M8["📊 M8: OPEX"]
    M9["📈 M9: Reporting"]

    M10 --> M2A
    M10 --> M1
    M1 --> M6
    M2A --> M2B
    M2B --> M2C
    M2B --> M3
    M3 --> M4
    M4 --> M5
    M2C --> M5
    M7A --> M5
    M1 --> M5
    M5 --> M7B
    M5 --> M9
    M6 --> M5
    M1 --> M8
    M8 --> M9
    M7B --> M9
    M6 --> M9

    style M10 fill:#dc2626,color:#fff
    style M1 fill:#dc2626,color:#fff
    style M2A fill:#ea580c,color:#fff
    style M2B fill:#ea580c,color:#fff
    style M2C fill:#d97706,color:#fff
    style M3 fill:#d97706,color:#fff
    style M4 fill:#d97706,color:#fff
    style M7A fill:#65a30d,color:#fff
    style M6 fill:#65a30d,color:#fff
    style M5 fill:#0284c7,color:#fff
    style M8 fill:#7c3aed,color:#fff
    style M7B fill:#7c3aed,color:#fff
    style M9 fill:#6b7280,color:#fff
```

**Legend:** 🔴 Phase 1 → 🟠 Phase 2 → 🟡 Phase 3 → 🟢 Phase 4 → 🔵 Phase 5 → 🟣 Phase 6 → ⚫ Phase 7

---

## 3. Implementation Roadmap (6 Phases)

### Phase 1 — Foundation (Week 1-2)
> *Everything depends on this. Zero features work without auth and entity structure.*

| Module | Features | Why First |
|--------|----------|-----------|
| **M10** RBAC | M10-1, M10-2, M10-3, M10-4, M10-7 | Every table needs `created_by` user FK. Every route needs middleware. |
| **M1** Multi-Entity | M1-1 | Entity table is FK'd by batches, OPEX, reports. Must exist before any stock. |
| **Database migration** | Setup MySQL + Sail | Switch from SQLite to MySQL in docker-compose |

**Deliverables:**
- [x] MySQL container in Sail
- [x] `users` table with role enum (super_admin, kasir, gudang)
- [x] `entities` table (Andi, Budi, Ceci)
- [x] Laravel Auth (login/logout, middleware)
- [x] `audit_logs` table + trait
- [x] Role-based route middleware

---

### Phase 2 — Master Data (Week 3-4)
> *Products are the heart of the system. POS, warehouse, pricing — all need products.*

| Module | Features | Why Now |
|--------|----------|---------|
| **M2-A** Reference Tables | M2-A1 → M2-A6 | Products FK to categories, brands, units, racks, suppliers |
| **M2-B** Products | M2-B1 → M2-B10 | Core entity. Every module reads from products. |
| **M2-C** Bundling & BOM | M2-C1 → M2-C3 | Virtual SKUs need product components defined |
| **M3** Price Engine | M3-1, M3-2 | Price matrix must exist before POS can sell anything |

**Deliverables:**
- [x] 6 lookup table CRUDs (categories, brands, motorcycle types, racks, suppliers, units)
- [x] Product CRUD with barcode, SKU generation, tagging
- [x] Unit conversion table
- [x] 4-tier price matrix per product
- [x] Bundling/BOM definitions
- [x] Admin Master Data dashboard (migrate from localStorage → MySQL)

---

### Phase 3 — Operations Core Part 1 (Week 5-6)
> *Before POS can work, we need stock in the system and customers to sell to.*

| Module | Features | Why Now |
|--------|----------|---------|
| **M4** Customer Mgmt | M4-1, M4-2 | POS needs customer selection for tier pricing |
| **M6** Warehouse | M6-1, M6-2, M6-3, M6-5 | POS needs stock > 0 to sell. Stock comes from goods receiving. |
| **M1** FIFO Batches | M1-2, M1-3, M1-4 | Goods receiving creates batches. FIFO logic must work before POS. |
| **M7** HR (Attendance only) | M7-1, M7-2, M7-3 | POS mechanic filter needs attendance data |

**Deliverables:**
- [x] Customer CRUD with tier assignment
- [x] Goods Receiving form (creates batches per entity)
- [x] Unit conversion on receiving
- [x] FIFO stock deduction algorithm
- [x] Aggregated stock view (kasir sees total, not per-entity)
- [x] Employee CRUD + daily attendance module
- [x] Rack transfer functionality

---

### Phase 4 — POS (Week 7-9) ⭐ *The Big One*
> *This is the revenue-generating module. Everything before this was preparation.*

| Module | Features | Why Now |
|--------|----------|---------|
| **M5** Point of Sales | M5-1 → M5-14 | All dependencies are now satisfied |
| **M3** Price Engine | M3-3 | Auto-refresh prices when customer selected |
| **M10** Security | M10-5 | HPP hidden from kasir role |

**Deliverables:**
- [x] Full-text product search (MySQL FULLTEXT)
- [x] 12-column result grid overlay
- [x] Keyboard shortcut navigation
- [x] Customer selection → auto price refresh
- [x] Cart with per-item & global discounts
- [x] PPN calculation
- [x] Transaction metadata (kasir, montir, plate, motorcycle type)
- [x] Mechanic filter from attendance
- [x] FIFO batch deduction on sale
- [x] Thermal receipt printing
- [x] Void with PIN + audit log
- [x] Daily transaction history
- [x] Reprint receipt

---

### Phase 5 — Financial Modules (Week 10-11)
> *Now that POS generates data, we can calculate payroll and track expenses.*

| Module | Features | Why Now |
|--------|----------|---------|
| **M7** HR (Payroll) | M7-4 → M7-8 | Commission calculation needs POS transaction data |
| **M8** OPEX | M8-1 → M8-4 | Independent from POS but needs entity allocation |
| **M6** Stock Opname | M6-4, M6-6 | Needs real stock data to audit against |

**Deliverables:**
- [x] Mechanic commission calculation from POS data
- [x] Monthly payroll generation (base + commission - debts)
- [x] Kasbon (one-time loan) ledger
- [x] Long-term debt ledger with auto-deduction
- [x] OPEX form with receipt photo upload
- [x] OPEX entity allocation
- [x] Stock opname (physical vs system count)

---

### Phase 6 — Reporting & Polish (Week 12-14)
> *All data now flows through the system. Reports aggregate everything.*

| Module | Features | Why Now |
|--------|----------|---------|
| **M9** Reporting | M9-1 → M9-8 | Needs data from POS, warehouse, HR, OPEX |
| **M10** Alerts | M10-6 | Low-stock notifications need stock movement data |

**Deliverables:**
- [x] P/L report per entity (FIFO-based segmentation)
- [x] Product vs Service income separation
- [x] Stock on hand report (filterable per entity)
- [x] Sales recap (daily/weekly/monthly)
- [x] Purchase recap per supplier
- [x] OPEX recap per period
- [x] Mechanic leaderboard
- [x] Void transaction audit report
- [x] Selective low-stock alerts

---

## 4. Entity-Relationship Diagram (ERD)

```mermaid
erDiagram
    %% ===== FOUNDATION =====
    users {
        bigint id PK
        string name
        string username UK
        string email
        string password
        enum role "super_admin, kasir, gudang"
        boolean is_active
        timestamps created_at
    }

    entities {
        bigint id PK
        string name "Andi, Budi, Ceci"
        string description
        boolean is_active
        timestamps created_at
    }

    audit_logs {
        bigint id PK
        bigint user_id FK
        string action
        string auditable_type
        bigint auditable_id
        json old_values
        json new_values
        string ip_address
        timestamps created_at
    }

    %% ===== MASTER REFERENCE =====
    categories {
        bigint id PK
        string name UK
        string description
        timestamps created_at
    }

    brands {
        bigint id PK
        string name UK
        timestamps created_at
    }

    motorcycle_types {
        bigint id PK
        string name
        string brand
        timestamps created_at
    }

    rack_locations {
        bigint id PK
        string code UK
        string description
        timestamps created_at
    }

    suppliers {
        bigint id PK
        string name
        string contact_person
        string phone
        string address
        timestamps created_at
    }

    units {
        bigint id PK
        string name UK
        string abbreviation
        timestamps created_at
    }

    unit_conversions {
        bigint id PK
        bigint from_unit_id FK
        bigint to_unit_id FK
        decimal conversion_factor
    }

    %% ===== PRODUCTS =====
    products {
        bigint id PK
        string sku UK
        string name
        bigint category_id FK
        bigint brand_id FK
        bigint base_unit_id FK
        bigint rack_location_id FK
        enum product_type "product, service"
        decimal price_tier_1 "HET / Eceran"
        decimal price_tier_2 "Grosir"
        decimal price_tier_3 "Agen"
        decimal price_tier_4 "Dealer"
        integer min_stock_threshold
        boolean is_flagged_for_alert
        text notes
        timestamps created_at
    }

    product_barcodes {
        bigint id PK
        bigint product_id FK
        string barcode UK
    }

    product_aliases {
        bigint id PK
        bigint product_id FK
        string alias
    }

    product_motorcycle_types {
        bigint product_id FK
        bigint motorcycle_type_id FK
    }

    product_substitutes {
        bigint product_id FK
        bigint substitute_product_id FK
    }

    product_suppliers {
        bigint id PK
        bigint product_id FK
        bigint supplier_id FK
        decimal last_purchase_price
        timestamp last_purchased_at
    }

    %% ===== BUNDLING & BOM =====
    bundles {
        bigint id PK
        bigint product_id FK "Virtual SKU"
        string name
        timestamps created_at
    }

    bundle_components {
        bigint id PK
        bigint bundle_id FK
        bigint component_product_id FK
        decimal quantity
    }

    service_bom {
        bigint id PK
        bigint service_product_id FK
        bigint material_product_id FK
        decimal quantity "Supports decimal e.g. 0.25"
    }

    %% ===== CUSTOMERS =====
    customers {
        bigint id PK
        string name
        string phone
        string address
        enum business_type "retail, bengkel, langganan, dealer"
        tinyint price_tier "1-4"
        timestamps created_at
    }

    %% ===== STOCK & BATCHES =====
    stock_batches {
        bigint id PK
        bigint product_id FK
        bigint entity_id FK
        bigint supplier_id FK
        bigint receiving_id FK
        decimal purchase_price "HPP per unit"
        decimal quantity_received
        decimal quantity_remaining
        bigint unit_id FK
        timestamp received_at
        timestamps created_at
    }

    goods_receivings {
        bigint id PK
        string receipt_number UK
        bigint entity_id FK
        bigint supplier_id FK
        bigint received_by FK "user_id"
        date received_date
        text notes
        timestamps created_at
    }

    goods_receiving_items {
        bigint id PK
        bigint receiving_id FK
        bigint product_id FK
        decimal quantity
        bigint unit_id FK
        decimal quantity_in_base_unit
        decimal purchase_price
    }

    rack_transfers {
        bigint id PK
        bigint product_id FK
        bigint from_rack_id FK
        bigint to_rack_id FK
        bigint transferred_by FK
        timestamps created_at
    }

    stock_opnames {
        bigint id PK
        bigint product_id FK
        bigint rack_location_id FK "nullable - partial filter"
        bigint category_id FK "nullable - partial filter"
        decimal system_qty
        decimal physical_qty
        decimal difference
        enum adjustment_type "addition, deduction, none"
        bigint conducted_by FK
        text notes
        timestamp opname_date
    }

    %% ===== POS TRANSACTIONS =====
    sales {
        bigint id PK
        string invoice_number UK
        bigint customer_id FK
        bigint cashier_id FK "user_id"
        bigint mechanic_id FK "employee_id"
        string plate_number
        string motorcycle_type
        decimal subtotal
        decimal discount_amount
        enum discount_type "fixed, percentage"
        decimal tax_amount
        decimal grand_total
        enum payment_method "cash, qris"
        decimal cash_received
        decimal change_amount
        enum status "completed, voided"
        text void_reason
        bigint voided_by FK
        timestamp voided_at
        timestamps created_at
    }

    sale_items {
        bigint id PK
        bigint sale_id FK
        bigint product_id FK
        string custom_print_name "Receipt override"
        decimal quantity
        decimal unit_price
        decimal discount_amount
        enum discount_type "fixed, percentage"
        decimal subtotal
        tinyint price_tier_used
    }

    sale_item_batches {
        bigint id PK
        bigint sale_item_id FK
        bigint stock_batch_id FK
        decimal quantity_deducted
        decimal hpp_at_sale "Snapshot HPP"
    }

    %% ===== HR & PAYROLL =====
    employees {
        bigint id PK
        bigint user_id FK "nullable"
        string name
        string position
        decimal base_salary
        boolean is_active
        timestamps created_at
    }

    attendances {
        bigint id PK
        bigint employee_id FK
        date attendance_date
        enum status "hadir, izin, sakit, alpha"
        time check_in
        time check_out
        bigint recorded_by FK
        timestamps created_at
    }

    payrolls {
        bigint id PK
        bigint employee_id FK
        integer month
        integer year
        decimal base_salary
        decimal commission
        decimal debt_deduction
        decimal net_salary
        bigint generated_by FK
        timestamps created_at
    }

    employee_loans {
        bigint id PK
        bigint employee_id FK
        enum loan_type "kasbon, hutang"
        decimal principal_amount
        decimal remaining_balance
        decimal installment_amount
        decimal interest_rate_flat "flat % for hutang, 0 for kasbon"
        integer total_installments "number of months"
        text notes
        enum status "active, paid_off, cancelled"
        bigint approved_by FK
        timestamps created_at
    }

    loan_payments {
        bigint id PK
        bigint loan_id FK
        bigint payroll_id FK "nullable"
        decimal amount
        date payment_date
        timestamps created_at
    }

    %% ===== OPEX =====
    opex_categories {
        bigint id PK
        string name UK
    }

    opex_expenses {
        bigint id PK
        bigint category_id FK
        bigint entity_id FK "nullable = shared"
        boolean is_shared
        decimal amount
        date expense_date
        text description
        string receipt_photo "file path"
        bigint submitted_by FK
        timestamps created_at
    }

    %% ===== RELATIONSHIPS =====
    users ||--o{ audit_logs : "creates"
    users ||--o{ sales : "cashier"
    users ||--o{ goods_receivings : "receives"

    entities ||--o{ stock_batches : "owns"
    entities ||--o{ goods_receivings : "receives_for"
    entities ||--o{ opex_expenses : "charged_to"

    categories ||--o{ products : "classifies"
    brands ||--o{ products : "branded"
    units ||--o{ products : "measured_in"
    rack_locations ||--o{ products : "stored_at"

    products ||--o{ product_barcodes : "has"
    products ||--o{ product_aliases : "aliased"
    products }o--o{ motorcycle_types : "compatible"
    products }o--o{ products : "substitutes"
    products ||--o{ product_suppliers : "supplied_by"
    products ||--o{ stock_batches : "stocked_as"

    suppliers ||--o{ goods_receivings : "supplies"
    suppliers ||--o{ product_suppliers : "offers"

    bundles ||--o{ bundle_components : "contains"
    products ||--o{ bundles : "virtual_sku"

    customers ||--o{ sales : "buys"

    sales ||--o{ sale_items : "contains"
    sale_items ||--o{ sale_item_batches : "deducted_from"
    stock_batches ||--o{ sale_item_batches : "sourced"

    goods_receivings ||--o{ goods_receiving_items : "includes"
    goods_receivings ||--o{ stock_batches : "creates"

    employees ||--o{ attendances : "records"
    employees ||--o{ payrolls : "paid"
    employees ||--o{ employee_loans : "borrows"
    employee_loans ||--o{ loan_payments : "repaid"
    payrolls ||--o{ loan_payments : "deducts"

    opex_categories ||--o{ opex_expenses : "categorizes"
```

---

## 5. Key Database Design Decisions

### FIFO Deduction — How it Works

```
Sale of 5 units of Product X:

stock_batches (ordered by received_at ASC):
┌─────────┬────────┬──────────┬───────────┐
│ batch   │ entity │ received │ remaining │
├─────────┼────────┼──────────┼───────────┤
│ B-001   │ Andi   │ Jan 01   │ 2         │ ← deduct 2 (now 0)
│ B-002   │ Budi   │ Jan 05   │ 10        │ ← deduct 3 (now 7)
│ B-003   │ Ceci   │ Jan 10   │ 8         │ ← untouched
└─────────┴────────┴──────────┴───────────┘

sale_item_batches records:
  → batch B-001: 2 units (HPP: Rp 50,000)
  → batch B-002: 3 units (HPP: Rp 52,000)

This creates the audit trail for P/L per entity!
```

> [!IMPORTANT]
> The `sale_item_batches` junction table is the **key** to the entire multi-entity P/L report. It records which entity's stock was sold, at what HPP, enabling automatic profit segmentation.

### Full-Text Search Index

```sql
ALTER TABLE products ADD FULLTEXT idx_search (name);
-- Also create a search_text column combining name + aliases + brand for wider search
```

### Price Tier Logic (in POS)

```
Customer selected → customer.price_tier = 3
Cart items auto-recalculate:
  product.price_tier_3 → applied to all items
  No manual price override allowed (M3-2)
```

---

## 6. Effort Estimation

| Phase | Duration | Key Deliverable |
|-------|----------|----------------|
| **Phase 1** Foundation | 2 weeks | Auth, RBAC, entities, audit log |
| **Phase 2** Master Data | 2 weeks | Products, pricing, lookups, bundling |
| **Phase 3** Operations Core | 2 weeks | Customers, warehouse, attendance, FIFO |
| **Phase 4** POS | 3 weeks | Full POS with search, FIFO deduction, printing |
| **Phase 5** Financial | 2 weeks | Payroll, loans, OPEX |
| **Phase 6** Reporting | 2-3 weeks | All reports, alerts, polish |
| | **~14 weeks** | **76 features complete** |

---

## 7. Finalized Decisions ✅

| # | Decision | Answer | Rationale |
|---|----------|--------|-----------|
| 1 | **Database** | **MySQL 8** | Confirmed. Best fit for concurrent POS, FULLTEXT search, Indonesian hosting. |
| 2 | **HPP Method** | **FIFO** | PM requirement. Stock deducted from oldest batch first, HPP tracked per batch. |
| 3 | **Void Behavior** | **FIFO Reversal** — stock returns to original batches | Maintains HPP accuracy and entity P/L integrity. Without reversal, voided sales permanently "lose" stock from the wrong entity. |
| 4 | **Stock Opname** | **Partial** — per rack or per category | A busy bengkel can't shut down to count everything. Partial opname lets them audit section by section during operations. |
| 5 | **Debt Interest** | **Flat rate** | Simpler, standard for small business kasbon/employee loans. Amortized schedules are overkill for this context. |
| 6 | **UI Strategy** | **Keep localStorage UI** during development + **maintenance page** for unready modules | Existing UI stays functional. Modules migrated one-by-one to MySQL backend. Unfinished modules show a maintenance/coming-soon page. |

> [!NOTE]
> **Void FIFO Reversal Logic:** When a sale is voided, the system reads `sale_item_batches` and restores `quantity_remaining` back to each original `stock_batch`. This is an atomic DB transaction to prevent partial reversals.

> [!NOTE]
> **Partial Stock Opname:** The `stock_opnames` table supports filtering by `rack_location_id` or `category_id`. An opname session can target a specific rack (e.g., "Rak A1") or category (e.g., "Oli"), without requiring a full warehouse count.

> [!NOTE]
> **Maintenance Page Strategy:** Routes for modules not yet migrated to MySQL will render a styled "🚧 Modul Dalam Pengembangan" page with estimated availability date, while existing localStorage-based modules continue to work normally.

