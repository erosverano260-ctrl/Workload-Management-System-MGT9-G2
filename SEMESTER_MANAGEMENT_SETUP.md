# Semester Management update

## Install the database migration

1. Start Apache and MySQL in XAMPP.
2. Open phpMyAdmin and select the `workload_system` database.
3. Open the **Import** tab.
4. Import `sql/semester_management_migration.sql`.
5. Import `sql/course_majors_migration.sql` to enable major-based subject grouping.
6. Refresh the EE Workload Management System.

Run each migration once on the existing database. Back up the database before applying them.

## What changed

- The admin sidebar and dashboard now open **Semester Management** instead of Course Catalog.
- The original `admin/courses.php` remains available as the master Subject Catalog through the **Manage master subjects** link. Existing course records are preserved.
- Subjects can be assigned a major in the master Subject Catalog; the catalog and semester subject lists group subjects by that major. Existing subjects are assigned to **General** by default and can be edited into their correct major.
- A new semester starts as a Draft. It copies the previous semester's subject list; the first semester starts with all Open subjects.
- The Chairman can add/remove subjects while a semester is Draft or Active.
- Activating a Draft semester marks the previously Active semester Completed.
- Completed semesters can be Archived. Completed and Archived semester records are read-only in this module.
- Schedules are linked to a semester using `schedules.semester_id`. New workloads are saved under the Active semester, and the scheduler and faculty schedule/load views use the Active semester.
- The first semester created adopts existing schedule rows that do not yet have a semester assigned.
- Semester actions are recorded in `semester_activity`.
- The semester page shows assigned subjects, scheduled classes, instructors, scheduled hours per instructor, and activity history.

## Scope note

This update semester-tags scheduled classes and summarizes teaching assignments from those schedules. Existing overload-session and designation-approval records are still handled by their existing modules and are not yet independently versioned by semester. Do not describe those approval records as a complete historical snapshot until that additional integration is implemented.
