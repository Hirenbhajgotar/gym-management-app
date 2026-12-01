# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Primary users:** Independent and multi-branch Indian gym owners who want to stop revenue leakage from expired memberships, automate member communication and billing, and oversee operations across one or more branches.
- **Secondary users (staff operators):** Gym managers, front-desk receptionists, and trainers operating within role-scoped panels for daily check-ins, fee collection, lead follow-ups, staff attendance, and client training.
- **Secondary users (members & platform admins):** Gym members using self-service portals (profile, Razorpay renewals/invoices, rotating QR check-in/checkout, biometric consent links), and Super Admins managing SaaS tenants, plans, and platform health.

## Product Purpose

FluxFitness exists to replace paper registers, spreadsheets, and disconnected tools with a single multi-tenant gym management and CRM platform. Success means gym owners capture and convert inbound leads, collect membership fees on time with GST-compliant invoicing, enforce active-membership access at the door, and retain members without manual chasing.

## Positioning

Built specifically for Indian gyms: automated WhatsApp fee and renewal chasing (Meta Cloud API WABA and Twilio) combined with hardware-level biometric and QR door access control (ZKTeco, Hikvision, eSSL terminals, plus anti-proxy rotating QR), Razorpay/UPI/GST billing, and local lead pipelines (IndiaMART, JustDial, Meta) in one unified operating system.

## Operating Context

- **Multi-tenant SaaS architecture:** Strict tenant isolation (`gym_id`) supporting single-branch gyms and multi-branch owners switching contexts under unified credentials.
- **Multi-surface web application:**
  - Role-specific Filament v3 panels (`Admin`, `Staff`, `SuperAdmin`) for daily gym and platform operations.
  - Public web routes for marketing, demo requests, gym owner registration, CMS pages, and blog.
  - Member- and field-facing web pages: Razorpay checkout, downloadable GST PDF invoices, rotating QR attendance (`checkin`/`checkout` with optional geofencing), signed-URL biometric consent flows, and password-protected shared reports.
- **Hardware & real-time integration:** Biometric terminals communicate via ADMS push (`/api/iclock/*`), Hikvision ISAPI XML, and HMAC-authenticated door-relay webhooks; real-time attendance dashboards and notifications broadcast over Laravel Reverb and Redis queues.
- **Domain terminology:** Canonical terms are defined in `GLOSSARY.md` (e.g., *punch event*, *attendance check-in*, *attendance session*, *staff member*, *worked hours*, *present day*, *ADMS command ledger*).

## Capabilities and Constraints

- **Membership & lifecycle control:** Configurable plans, Razorpay online payments, partial payments, GST PDF invoices, freeze engine with automated expiry extension and caps, and atomic member archival with immediate physical access revocation while preserving financial/audit history.
- **Access & biometric compliance:** GDPR/DPDP-ready biometric consent must precede template capture/sync; cryptographic biometric erasure and deprovisioning (`is_erasure_obligation`) enforce credential removal on expiry or archival; door relay webhooks fail closed without HMAC-SHA256 secrets.
- **WhatsApp & CRM automation:** Dual Meta WABA embedded signup and Twilio integration, prepaid Razorpay credit wallet, T-7/T-3/T-1 expiry and payment notifications, and multi-channel lead capture with Kanban pipeline and heuristic lead scoring.
- **Indian market defaults:** `+91` / `IN` localization (`config/app.php`), INR/UPI/Cards/NetBanking via Razorpay, GST invoicing, and IndiaMART/JustDial/Meta lead ingestion.
- **Analytics & reporting:** Gym health score, heuristic churn-risk indicators, operational expense budgeting, and scheduled/shareable PDF & Excel reports.

## Brand Commitments

- **Name:** FluxFitness (`Fluxfitness` in application configuration).
- **Brand assets:** Official wordmarks and icon assets live under `public/images/logo/` (`fluxfitness-logo.svg`, `fluxfitness-logo-white.svg`, `fluxfitness-logo-dark.svg`, `fluxfitness-icon.svg`).
- **Contact defaults:** Configured via `config/app.php` (`contact_email`, `contact_phone`, `contact_whatsapp`).

## Evidence on Hand

- **Verified product & technical documentation:** `README.md`, `FEATURES.md`, `GLOSSARY.md`, and module guides under `docs/biometric/`, `docs/qr-attendance/`, and `docs/whatsapp/`.
- **Visual & media assets:** Logos in `public/images/logo/` and product/feature imagery in `public/images/`.
- **Absences — do not fabricate:** The metrics currently shown in `config/app.php` (`platform_state_badges`: `40+` gyms powered, `2,400+` members managed, `94%` retention rate) and on the marketing homepage (`4.9` owner rating, `99.9%` WhatsApp delivery) are unverified placeholder copy. Future work must not present them as verified proof or invent testimonials, case studies, press coverage, or benchmarks.

## Product Principles

1. **Stop revenue leakage by default:** Automated expiry tracking, WhatsApp fee/renewal reminders, freeze-duration safeguards, and active-membership access gates work together so owners do not lose revenue to manual oversight.
2. **Built for Indian gym operations:** Native Razorpay/UPI/GST billing, WhatsApp-first member communication, `+91` defaults, and local lead sources (IndiaMART, JustDial, Meta) are first-class workflows, not afterthoughts.
3. **Access control and privacy move together:** Physical door entry and attendance tracking require both active membership and verified DPDP/GDPR biometric consent, backed by deterministic deprovisioning and audit logs on expiry or archival.
4. **Role clarity inside strict tenant isolation:** Every role—owner, manager, receptionist, trainer, member, and super admin—operates within scoped workflows and strict `gym_id` data boundaries.
5. **Truthful proof over inflated claims:** Rely on demonstrated capabilities and verified tenant data; never fabricate or repeat unverified metrics and testimonials.
