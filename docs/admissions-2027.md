# 2027 Admissions Workflow

## Scope

This additive ERP upgrade supports Form 1 and Form 5 applications, private application documents, review decisions, 2027 class capacity, accepted-offer reservations and controlled conversion to the existing Student, Enrollment, Invoice and Accounting records. It does not modify existing students or enrollments during migration. Existing classes keep `capacity = null`, which means the prior unlimited-capacity behavior remains until management configures a limit.

No production migration or seed command has been run as part of development.

## Setup after deployment

1. Confirm the production backup and restore procedure required by the school.
2. Review the additive migration `2026_11_11_000001_create_admissions_workflow_tables.php`.
3. Run the migration through the approved Laravel Cloud command workflow: `php artisan migrate --force`.
4. Add admissions permissions without resetting existing role assignments: `php artisan db:seed --class=AdmissionsPermissionSeeder --force`.
5. In **Academic → Classes**, create the 2027 Form 1 and Form 5 classes/streams and set their capacity. Leave the capacity blank when no cap is intended.
6. Configure approved 2027 Term 1 fee structures, revenue mappings, the receivable mapping and the posting accounting period before staff convert an offer to an ERP student.

The targeted permission seeder only adds permissions to the named admissions roles; it does not call `syncPermissions` and does not reset other role grants. School admins and headmasters can override a full class with a recorded reason. Deputy headmasters can review and decide applications but do not receive the capacity override permission.

## Staff workflow

1. Open **Academic → Admissions 2027** and record an application or review one received from the school website integration.
2. Set document categories required for that individual application. The application is complete when required fields are present and every required category has an uploaded document.
3. Review the private documents and choose Under review, Incomplete, Waitlisted, Accepted or Rejected. Incomplete, waitlisted and rejected decisions require a reason.
4. An accepted application must have a 2027 class/stream. Its seat is reserved until it is enrolled, withdrawn or moved to another status.
5. An authorized capacity override requires a reason and is recorded in the application event history.
6. Choose **Create student, enrollment and invoice** after confirming the student's identity, assigned class and fees. Conversion is idempotent. It blocks possible first-name/last-name/date-of-birth matches and admission/registration number matches (including archived students) for manual review.
7. Conversion uses 2027 Term 1 fee structures and checks the active receivable/revenue mappings and an open accounting period covering the invoice date. Failure rolls back the whole conversion. It does not invent fees, accounts or payment records. The invoice due date is left unset because no admissions due-date policy is configured.
8. Record payments from the generated invoice using the normal ERP payment workflow. That creates the usual payment allocation, accounting journal, cashbook entry and receipt.

Applications can still be received when a class is full. Acceptance into a full class is blocked unless an authorized override is recorded; this preserves the applicant for waitlist/review instead of losing the submission.

## Website-to-ERP API contract

The ERP intake endpoint is `POST /api/v1/admissions/applications` (multipart form data), protected by Sanctum, the tenant middleware, the `admissions.submit` permission, the `admissions:submit` token ability and rate limiting. It derives the school from the authenticated integration user's `school_id`; clients cannot supply a tenant ID.

Required request fields: `idempotency_key`, `academic_year=2027`, `entry_form` (`Form 1` or `Form 5`), student first/last name, date of birth, gender, previous school, residency, guardian first/last name, relationship, phone and address. Form 5 also requires `subject_combination` (use “To be confirmed” where appropriate). Other names, birth-certificate number, guardian email/alternative phone and requested class ID are optional. Website submissions use a server-owned required document checklist (`birth_certificate` and `previous_school_report` by default); clients cannot weaken it. Reviewers can add requirements for an individual application.

Files are sent as `documents[birth_certificate]`, `documents[previous_school_report]`, `documents[guardian_id]`, `documents[transfer_letter]`, `documents[passport_photo]`, or `documents[other]`. Accepted formats are PDF, DOC/DOCX, JPG and PNG, up to 10 MB per file. They are stored on the private `local` disk and are never exposed as public URLs.

Successful response (HTTP 201) returns `application_number`, `status`, `submitted_at` and a confirmation message. Repeating a request with the same school and idempotency key returns the existing application rather than creating another. The website must keep the Sanctum token on its server, never in browser JavaScript. Create a dedicated integration user with only the `admissions-integration` role and issue its limited token through the school's approved credential process. Do not copy credentials into source code, this document or public logs.

The endpoint does not decide applications, reserve seats, create students, issue invoices or post payments.

## Operational boundaries

- Student profile, enrollment, invoice and accounting writes occur only after a staff member explicitly converts an accepted application.
- Applicants with identity ambiguity stay in review; the system does not merge them into an existing student.
- Existing classes without a configured cap are not blocked.
- Reducing a configured cap below existing allocations flags the class as over capacity but preserves every existing record.
- `admissions-integration` should not be used for interactive staff access.
