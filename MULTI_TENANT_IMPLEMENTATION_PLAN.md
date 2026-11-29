# Smart Math Corner Multi-School Implementation Plan

## Current project audit

- The application is a procedural PHP application using PDO/MySQL, server-rendered pages, Bootstrap, and custom JavaScript. It is not a Laravel project.
- Existing user roles are `admin`, `teacher`, `parent`, and `learner`. Root login routes these roles to their existing dashboards. An existing school multi-tenancy report is present, but the current schema and user flows do not implement schools or tenant boundaries.
- Existing learning modules and activities are shared curriculum content. Learner progress, classes, assignments, users, notifications, payments, subscriptions, and reporting are stored in the existing system and must be retained.
- The project already has session, CSRF, rate-limiting, PDO, input-validation, and password-hashing helpers. Some legacy pages bypass those common helpers and use their own session checks.
- The current setup has several historical SQL/PHP migrations and deployed tables beyond the original `database.sql`, so new schema changes must be idempotent and safe on an upgraded database.

## Implementation sequence

1. Preserve a full source snapshot before edits. Do not execute schema changes against a configured database until a database backup is available.
2. Add an idempotent tenant migration for schools, school memberships, school-admin/super-admin roles, and optional tenant keys on school-owned data while leaving existing records intact.
3. Add tenant/session helpers that derive the school only from the authenticated account and reject inactive or unapproved school memberships.
4. Add public school application and independent learner registration workflows. School applications remain pending until reviewed; existing independent registration remains available.
5. Add Super Admin school review, activation/suspension, and a system overview. Keep the existing legacy `admin` tools working during the transition.
6. Add a School Admin dashboard and scoped school staff/student/class overview. Expand tenant predicates to each existing write/report workflow before enabling school accounts for that workflow.
7. Extend teacher assignment, progress/reporting, notifications, and exports with tenant checks; add parent consent/linking and independent-learning reporting.
8. Add scheduled monthly reports and export formats after confirming the deployed data schema and available PDF/Excel libraries.
9. Run syntax, migration dry-run/idempotency, registration, permissions, and cross-school isolation checks before production rollout.

## First implementation slice

This code change establishes the schema and authentication foundation, school application/review, Super Admin school controls, and a School Admin landing dashboard. It intentionally leaves the large historical database untouched until its exact deployed schema can be backed up and migrated. Existing learning content and legacy accounts are preserved and do not get silently assigned to a school.

## Important rollout condition

`database/migrations_v14_multi_tenant.sql` is a manual, repeatable migration. Back up the live database, inspect the target schema, then apply it before enabling the new school routes. Existing application routes must be progressively updated to add tenant predicates; the new helper fails closed when tenant context is missing, but it cannot automatically secure legacy SQL statements that do not call it.
