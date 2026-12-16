# Project & Task API

Covers project listings and task assignment/tracking (individual, self-assigned, and group tasks) — part of the mobile/legacy JSON API (`routes/api.php`). Base URL: `https://hrms.shurttech.com`.

**Auth for every endpoint in this module:** JWT bearer token + matching `Device-Token` header. Tenant resolved from the JWT user.

No fixed response envelope — shapes are per-controller, taken from the actual code.

---

## Team tasks — what the app should change (2026-12-14)

Employees can have more than one reporting head (`user_reporting_heads`). The task APIs now treat every head equally. **No URL, request field or existing response key was removed or renamed** — old app builds keep working; the items below make the app show the new behaviour correctly.

| Screen / API | What changed on the server | What the app should do |
|---|---|---|
| Manager task list — `GET /api/manager/task/view-assign-by-me` | Lists **all tasks of everyone reporting to me (any head)**, plus tasks I assigned to anyone else. `assigned_by` is now the real assigner (it used to always be my own name). New keys `can_approve`, `is_self_assigned`. | Show Approve / Reject **only when `can_approve` is `true`** (do not compare `assigned_by` with the logged-in name). Show a **"Self assigned"** label when `is_self_assigned` is `true`. Optionally rename the tab to **"Team tasks"**. |
| Create task — `POST /api/manager/task-assign` with `self_assigned = 1` | The task is saved as the employee's own (no longer under the primary head). Every reporting head is notified. | Nothing required. New push / bell type **`task_self_created`** (`task_id` in data) — open the task detail on tap. |
| Approve / reject — `POST /api/manager/update-approval` | Manager task: its assigner. Self task: **any** reporting head. **Admin and HR: any task.** Nobody their own (admin excepted). First decision wins. New messages: `"This task was already approved by <name>."` / `"... rejected by <name>."`, and the "can't approve your own request" message. | Show the `message` as-is when `success` is `false`, then refresh the list. |
| Task detail — `GET /api/task/view-detail/{id}` | Any reporting head can open it. New keys `can_approve`, `is_self_assigned`. | Use `can_approve` for the buttons on this screen too. |
| My tasks — `GET /api/task/view-assign-to-me` | New key `is_self_assigned`; for a self task `assigned_by` is the employee's own name. | Show "Self assigned" instead of the name when `is_self_assigned` is `true`. |
| Notifications | Status updates (in progress / hold / completed) on a self task go to **all** heads; when one head decides a self task, the other heads get an info notice (`task_status_update`). | Nothing required. |

Self tasks created **before** 2026-12-14 were stored under the primary head's name — they keep showing that name with `is_self_assigned = false`, and only that head can decide them.

---


## Project

Controller: `app/Http/Controllers/Api/Project/ProjectController.php`

### GET /api/user/get-project
**Purpose:** List projects visible to the current user — all of the company's projects if the caller's `role` is `manager` or (since 2026-12-11, HR uses the manager screens) `hr`, otherwise only projects they're assigned to. The all-projects branch is a raw `DB::table` query: until 2026-12-11 it had no `tenant_id` filter and listed every company's projects.
**Auth:** JWT + Device-Token. **Permission:** none (role-based branch, not RBAC-driven).

**Success response — `200`:**
```json
{"success": true, "message": "Data fetched Successfully", "data": [{"id": 5, "project_code": "PRJ-01", "name": "Client Onboarding", "start_date": "2026-08-01", "deadline_date": "2026-12-31", "description": "...", "status": "active", "project_head": "Vikram Shah", "member_count": 4}]}
```

**Error responses:** `500 {"success": false, "message": "An Error occured. Please try again later."}`.

**Special behavior / notes:** The `role === 'manager'` check is the plain string column, not RBAC — an `admin` or `hr` user hits the "else" branch and only sees projects they're personally assigned to via `project_assigns`, not every tenant project.

---

### GET /api/manager/get-project
**Purpose:** List projects where the current user is either an active assignee or the project head — de-duplicated.
**Auth:** JWT + Device-Token. **Permission:** none (despite the `manager/` URL prefix, no role/permission gate — any authenticated user can call this). Same list for every role.

**Success response — `200`:** same item shape as `user/get-project`, but `member_count` only counts assignments with `status = 1`.

**Error responses:** `500 {"success": false, "message": "An Error occured. Please try again later.<exception message>"}` (leaks exception text).

---

### GET /api/project-show/{id}
**Purpose:** Full detail of a single project plus its member roster.
**Auth:** JWT + Device-Token. **Permission:** none — **no ownership/membership check; any authenticated user can view any project by ID, including cross-tenant if the ID exists (no explicit `tenant_id` filter in the query).**

**Success response — `200`:**
```json
{
  "success": true, "message": "Data fetched Successfully",
  "data": {
    "project": {"id": 5, "project_code": "PRJ-01", "name": "Client Onboarding", "start_date": "2026-08-01", "deadline_date": "2026-12-31", "description": "...", "status": "active", "project_head": "Vikram Shah", "member_count": 4},
    "members": [{"id": 101, "employee_id": "EMP-101", "name": "Asha Rao", "email": "asha@example.com", "is_head": 0, "profile_image": "https://hrms.shurttech.com/uploads/users/asha.jpg", "designation": "Software Engineer", "department": "Engineering", "assigned_at": "2026-08-01T09:00:00.000000Z", "status": "active"}]
  }
}
```

**Error responses:** `500 {"success": false, "message": "An Error occured. Please try again later."}` (also returned, rather than a 404, when the ID doesn't exist — `project` comes back `null`/empty and `members` empty).

---

## Task

Controller: `app/Http/Controllers/Api/Task/TaskController.php`

### POST /api/manager/task-assign
**Purpose:** Create a task — individually assigned, self-assigned (routes to the creator's reporting head as the "assigned by"), or a group task with a completion rule.
**Auth:** JWT + Device-Token. **Permission:** none — **despite the `manager/` URL prefix, there is no role/permission check in the code (commented out); any authenticated user can create and assign tasks to anyone.**
**Content-Type:** `multipart/form-data` if attaching a file/voice note.

**Request body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `title` | string | Yes | Max 255. |
| `description` | string | Yes | |
| `task_date` | date | Yes | ≥ today. |
| `deadline_date` | date | No | ≥ today. |
| `priority` | string | Yes | `low`, `medium`, `high`, `critical`. |
| `self_assigned` | integer | Yes | `0` = assign to someone else, `1` = self-assigned, `2` = group task. |
| `assigned_to` | integer | Conditional | Required (and must exist in `users`) when `self_assigned = 0`. |
| `project_id` | integer | No | Must exist in `projects`. |
| `file` | file | No | `jpg,jpeg,png,pdf,doc,docx,xls,xlsx`, max 5120 KB. |
| `voice_file` | file | No | Any mime, max 10240 KB. |
| `group_members` | array of integers | Conditional | Required when `self_assigned = 2`; min 2, each must exist in `users` and be distinct. |
| `group_completion_rule` | string | Conditional | Required when `self_assigned = 2`; one of `all_must_complete,any_one,percentage,lead_decides`. |
| `completion_threshold` | integer | Conditional | Required if `group_completion_rule = percentage`; 1–100. |
| `group_lead_id` | integer | Conditional | Required if `group_completion_rule = lead_decides`; must exist in `users`. |

**File uploads:** `file` → `public/uploads/task/document/`; `voice_file` → `public/uploads/task/voice/`.

**Success response — `200`:** `{"success": true, "message": "Task created successfully!"}` (or, for a group task: `"Group task created and assigned to {N} members."`)

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Validation failure | `{"success": false, "message": "<first validator error>"}` |
| 500 | Unhandled | `{"success": false, "message": "An error occurred. Please try again later. "}` |

**Special behavior / notes:** `task_code` is generated inside a locked DB transaction (`TASK-00001`, `TASK-00002`, ...) to avoid duplicates under concurrent submits, wrapping back to `TASK-00001` after `99999`. For `self_assigned = 1` (self-assigned), the task's `assigned_by` is set to the creator's `reporting_head` (from `user_job_details`) rather than the creator themselves — i.e. self-assigned tasks are still logically "assigned by" the employee's manager for approval-flow purposes. One push notification is sent per group member; a per-member notification failure is logged and does not fail the request or other members' notifications.

---

### GET /api/manager/task/view-assign-by-me
**Purpose:** Paginated **team task list** (changed 2026-12-14): every task of everyone who reports to the current user through **any** reporting head (`user_reporting_heads`, not only the primary one), whoever assigned it, **plus** every task the current user assigned to someone else. The user's own self-tasks are not listed. Logic: `App\Services\Task\TeamTaskListService` + `TaskVisibilityService::teamTaskQuery()`.
**Auth:** JWT + Device-Token. **Permission:** none (despite the `manager/` prefix — any authenticated user can call this; someone with no reportees sees only what they assigned).

**Query parameters (filters):**
| Field | Notes |
|---|---|
| `assigned_to` | only tasks that have this assignee, or `all`. |
| `project_id` | filter to one project, or `all`. |
| `date_from` / `date_to` | range on `deadline_date`. |
| `status` | exact match, or `all`. |
| `priority` | exact match, or `all`. |
| `sort_by` | `priority_asc`, `deadline_asc`, `deadline_desc`, `created_desc`, `created_asc`; default sorts by priority descending (`critical` first). |
| `per_page` | default 15. |

**Success response — `200`:**
```json
{
  "success": true, "message": "Tasks assigned by you fetched successfully",
  "data": [{"id": 88, "task_code": "TASK-00088", "title": "Prepare Q3 report", "priority": "high", "status": "completed", "task_date": "2026-09-25", "deadline_date": "2026-10-01", "project_name": "Client Onboarding", "project_code": "PRJ-01", "assigned_to": "Asha Rao", "assigned_by": "Vikram Shah", "task_mode": "individual", "can_approve": true, "is_self_assigned": false}],
  "pagination": {"current_page": 1, "last_page": 1, "per_page": 15, "total": 1, "first_page_url": "...", "last_page_url": "...", "prev_page_url": null, "next_page_url": null}
}
```

| Key | Meaning |
|---|---|
| `assigned_by` | The real assigner's name — the caller's own name when the caller assigned it; for a **self task** the employee's own name. (Before 2026-12-14 it was always the caller's name.) |
| `is_self_assigned` | `true` when the employee created the task for themselves — show a "Self assigned" label. Self tasks created before 2026-12-14 were saved under the primary head and show `false` with that head's name. |
| `can_approve` | `true` only when the task is `completed` **and** the caller may decide it: the assigner for a manager-assigned task, any reporting head for a self task, Admin / HR for any task, never one's own task (admin excepted). Show Approve / Reject only when `true`. |

**Error responses:** `500 {"success": false, "message": "An error occurred. Please try again later."}`.

---

### GET /api/task/view-assign-to-me
**Purpose:** Paginated list of tasks assigned to the current user, sorted by priority then nearest deadline. `is_self_assigned` (added 2026-12-14) is `true` for an individual task the employee created for themselves — `assigned_by` is then their own name; show a "Self assigned" label.
**Auth:** JWT + Device-Token. **Permission:** none.

**Query parameters:** `per_page` (default 15).

**Success response — `200`:**
```json
{
  "success": true, "message": "Tasks assigned to you fetched successfully",
  "data": [{"id": 88, "task_code": "TASK-00088", "task_mode": "individual", "title": "Prepare Q3 report", "priority": "high", "status": "pending", "task_date": "2026-09-25", "deadline_date": "2026-10-01", "project_name": "Client Onboarding", "project_code": "PRJ-01", "assigned_by": "Vikram Shah", "assigned_to": "Asha Rao", "is_self_assigned": false}],
  "pagination": {"current_page": 1, "last_page": 1, "per_page": 15, "total": 1, "first_page_url": "...", "last_page_url": "...", "prev_page_url": null, "next_page_url": null}
}
```

**Error responses:** `500 {"success": false, "message": "An error occurred. Please try again later."}`.

---

### POST /api/task/update-status
**Purpose:** Update the caller's own task-assignment status, optionally extending the deadline (and thereby requesting approval if marking as completed).
**Auth:** JWT + Device-Token. **Permission:** none — checked inline (caller must be assigned to the task).

**Request body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `id` | integer | Yes | Must exist in `tasks`. |
| `status` | string | Yes | `pending`, `in_progress`, `hold`, `completed`, `cancelled`. |
| `remarks` | string | Yes | Max 1000. |
| `extend_deadline` | boolean | Yes | |
| `new_deadline` | date | Conditional | Required if `extend_deadline = true`. |
| `extension_reason` | string | No | Max 500. |

**Success response — `200`:** `{"success": true, "message": "Task updated successfully"}` (with suffixes appended: `" and deadline extended to {date}"` if extended, `". Approval request has been sent to the task assigner."` if marking completed.)

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Validation failure | `{"success": false, "message": "<first validator error>"}` |
| 200 | Caller not assigned to the task | `{"success": false, "message": "You are not assigned to this task. Only assigned users can update tasks."}` |
| 200 | Task already in a final state (`completed`, `approved`, `rejected`, `cancelled`) | `{"success": false, "message": "Cannot update a {status} task. Please contact admin if needed."}` |
| 200 | `extend_deadline = true` but no `new_deadline` supplied | `{"success": false, "message": "New deadline is required when extending deadline."}` |
| 500 | Unhandled — **leaks raw exception text appended to the message, plus a separate `error` field when `app.debug` is true** | `{"success": false, "message": "An error occurred. Please try again later.<exception message>", "error": "<exception message or null>"}` |

**Special behavior / notes:** Every status change writes an immutable `TaskUpdate` audit row (old/new deadline, remarks, who/when). Marking `completed` does not itself finalize the task — it stays `completed` pending the assigner's separate approval via `task-approval`.

---

### POST /api/manager/update-approval
**Purpose:** Approve or reject a completed task; rejecting spins up a brand-new task (same details, `parent_task_id` linked) reassigned to the same person.
**Auth:** JWT + Device-Token. **Permission:** none — checked inline via `TaskVisibilityService::decisionError()` (2026-12-14): a manager-assigned task only by its assigner (`task_assigns.assigned_by = caller`); a **self task** (employee assigned it to themselves) by **any** of the employee's reporting heads; **Admin and HR may decide any task**; never one's own task (admin excepted). The task row is locked (`lockForUpdate`) so when two heads decide at once only the first counts. Use the list's `can_approve` to show the buttons.

**Request body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `id` | integer | Yes | Must exist in `tasks`. |
| `status` | string | Yes | `approved` or `rejected`. |
| `remarks` | string | Yes | Max 1000. |

**Success response — `200`:** `{"success": true, "message": "Task approved successfully"}` or `{"success": true, "message": "Task rejected and new task created successfully. The employee has been reassigned the task."}`

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Validation failure | `{"success": false, "message": "<first validator error>"}` |
| 200 | Caller may not decide this task | `{"success": false, "message": "Only the person who assigned this task can approve/reject it."}` |
| 200 | The employee tries to decide their own self task | `{"success": false, "message": "You can't approve your own request. It goes to your reporting head, HR or admin."}` |
| 200 | Already decided (e.g. another head was first) | `{"success": false, "message": "This task was already approved by <name>."}` (or `rejected`) |
| 200 | Task in any other non-`completed` status | `{"success": false, "message": "Only completed tasks can be approved or rejected."}` |
| 500 | Unhandled — leaks exception text | `{"success": false, "message": "An error occurred. Please try again later. <exception message>"}` |

**Special behavior / notes:** On rejection, a full duplicate `Task` row is created (new `task_code`, `parent_task_id` pointing at the original, `rejection_remarks` set to the approver's remarks) and re-assigned to the same employee with a fresh `pending` status — this is how "send back for rework" is modeled, not an in-place reopen. A rejected self task comes back as a self task. The decision is stored in `task_approvals.approved_by` (whoever decided). The others who could have decided get an info notification (`TaskNotificationService::notifyTaskDecided`): for a self task the employee's **other** reporting heads ("<head> approved <employee>'s self task …"); for a manager task decided by Admin / HR, that manager ("<admin> approved <employee>'s task …"). The web `POST /tasks/approval-status` follows the same rules (400 instead of 200 on refusal).

---

### GET /api/task/view-detail/{taskId}
**Purpose:** Full task detail — assignment info, members (individual/group), status-update history, and approval record.
**Auth:** JWT + Device-Token. **Permission:** `TaskPermissionService::canAccessTask()` — caller is an assignee, an assigner, **any reporting head of an assignee** (added 2026-12-14, so an employee's second head can open the task), or an elevated role (admin / HR). Otherwise `200 {"success": false, "message": "You do not have access to this task."}`.

**Added keys (2026-12-14):** `is_self_assigned` (bool — the employee created it for themselves; same as `self_assigned == 1`) and `can_approve` (bool — the task is `completed` and the caller may decide it: the assigner of a manager task, any reporting head of a self task, Admin / HR for any task, never one's own — admin excepted). Show Approve / Reject only when `can_approve` is `true`.

**Success response — `200`:** A large object: core task fields (`id`, `task_code`, `title`, `description`, `priority`, `status`, `task_date`, `deadline_date`, `file`/`voice_file` as full asset URLs, `is_overdue`), `assigned_by`, `assigned_to` (string name, or `"Self Assigned"`, or `null` for group tasks), `project` (name/code/description or `null`), `approval` (legacy shape) and `approval_details` (fuller shape) if an approval exists, `updates[]` (full audit trail), plus group-task fields (`task_mode`, `self_assigned`, `group_completion_rule`, `completion_threshold`, `group_lead_id`, `original_deadline_date`, `extension_count`), `assigned_by_details`, `assigned_to_details` (individual tasks only), `members[]` (full roster with `individual_status`/`individual_remarks`/`started_at`/`completed_at` per member), `member_count`, `group_lead_details`.

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | No access (not assigned, not assigner, not elevated) | `{"success": false, "message": "You do not have access to this task."}` |
| 200 | Not found | `{"success": false, "message": "Task not found."}` |
| 500 | Unhandled — leaks exception text | `{"success": false, "message": "An error occurred. Please try again later.<exception message>"}` |
