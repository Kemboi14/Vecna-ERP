# Vecna ERP - System Architecture Documentation

## Overview
Vecna ERP is a modern, scalable enterprise resource planning platform built with Laravel. The architecture is designed to support multiple tenants (companies) within a single application instance while maintaining strict data isolation and modularity.

## Technical Stack

| Component | Technology | Rationale |
| :--- | :--- | :--- |
| **Backend** | Laravel 11.x (PHP 8.2+) | Modern features, robust ecosystems, and built-in security. |
| **Tenancy** | stancl/tenancy | Multi-database/schema isolation for true tenant data separation. |
| **Frontend** | Livewire 3 + Alpine.js | Reactive interfaces with server-side simplicity (As per Master Prompt). |
| **Database** | PostgreSQL 15+ | Robust relational support, advanced indexing, and schema support. |
| **Styling** | Tailwind CSS | Utility-first CSS for rapid, consistent UI development. |
| **Admin** | Filament | Rapid development of Super Admin and Tenant Admin panels. |
| **In-Memory** | Redis | High-performance caching and reliable queue management. |

## Architectural Diagrams

### 1. High-Level System Architecture
The following diagram illustrates the relationship between the central application, the Core module, and the domain-specific modules.

```mermaid
graph TD
    User((User)) --> WebServer[Web Server / Nginx]
    WebServer --> Laravel[Laravel Application]
    
    subgraph Core "Core Infrastructure"
        Middleware[Tenancy Middleware]
        Auth[Auth Service]
        Base[Base Models/Traits]
    end
    
    subgraph Modules "Feature Modules"
        Finance[Finance Module]
        HR[HR Module]
        Inventory[Inventory Module]
    end
    
    Laravel --> Middleware
    Middleware --> DB[(PostgreSQL)]
    
    Modules -.-> Core
    Laravel --> Modules
```

### 2. Multi-Tenancy Request Lifecycle
This sequence diagram shows how a request is identified and scoped to a specific tenant.

```mermaid
sequenceDiagram
    participant U as User/Browser
    participant M as TenancyMiddleware
    participant C as App Container
    participant T as Tenant Model
    participant DB as PostgreSQL
    
    U->>M: HTTP Request (host: company.vecna.com)
    M->>T: Find Tenant by domain
    T->>DB: SELECT * FROM tenants WHERE domain = ...
    DB-->>T: tenant_data
    T-->>M: Tenant Instance
    M->>C: Bind 'tenant' instance
    M->>U: Process Request (Models auto-scoped)
```

## Architectural Patterns

### 1. Modular Monolith
To avoid the complexity of microservices while maintaining high cohesion, Vecna uses a modular monolith structure.
- **Directory:** `/modules`
- **Isolation:** Each module (Finance, HR, Inventory) contains its own Models, Controllers, and Service Providers.
- **Autoloading:** PSR-4 mapped in `composer.json` to the `Modules\\` namespace.

### 2. Multi-Tenancy (Schema-Isolated)
The system uses a **Multi-Database (Isolated PostgreSQL Schemas)** model as powered by `stancl/tenancy`.
- **Identification:** Tenants are identified via the request hostname (subdomain or custom domain).
- **Isolation:** Each tenant's data resides in a separate PostgreSQL schema, ensuring strict isolation and preventing cross-tenant data leaks.
- **Provisioning:** Automated schema creation and migration execution during tenant onboarding.

## Core Workflows

### 1. Tenant Onboarding Workflow
The process of adding a new organization to the platform.
1. **Creation:** Admin creates a record in the `tenants` table (Name, Domain, Settings).
2. **DNS Setup:** The tenant's domain or subdomain is pointed to the application IP.
3. **Provisioning:** Initial seed data (default roles, chart of accounts) is generated for the new `tenant_id`.
4. **Access:** Tenant admins are invited to the system via the `Core` module's auth flow.

### 2. Module Development Workflow
Process for adding a new functional module to the ERP.
1. **Structure:** Create directory in `modules/ModuleName`.
2. **Provider:** Define a `ModuleNameServiceProvider` to load migrations and configuration.
3. **Registration:** Register the provider in `bootstrap/providers.php`.
4. **Scoping:** Apply the `TenantScoped` trait to all new models requiring data isolation.

## Database Strategy
- **Shared Schema:** Unified database structure for all tenants.
- **Migration loading:** Managed by module-specific Service Providers.

---
*Created on: 2025-12-19*
| *Version: 1.1 (Workflows & Diagrams)*
