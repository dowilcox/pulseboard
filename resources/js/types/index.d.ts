export interface NotificationPreferenceChannels {
    in_app: boolean;
    email: boolean;
}

export interface NotificationPreferences {
    task_assigned?: NotificationPreferenceChannels;
    task_commented?: NotificationPreferenceChannels;
    task_comment_replied?: NotificationPreferenceChannels;
    task_mentioned?: NotificationPreferenceChannels;
    task_due_soon?: NotificationPreferenceChannels;
    task_overdue?: NotificationPreferenceChannels;
    task_completed?: NotificationPreferenceChannels;
    task_attachment_added?: NotificationPreferenceChannels;
}

export interface UiPreferences {
    activity_sort_order?: "asc" | "desc";
    board_order?: Record<string, string[]>;
    /** Board IDs the user has starred, in the order they were starred. */
    starred_boards?: string[];
}

/** Saved color mode; "system" follows the OS setting. */
export type ColorMode = "light" | "dark" | "system";

export interface User {
    id: string;
    name: string;
    email: string;
    avatar_url?: string;
    auth_provider: "local" | "saml2" | "oidc";
    is_admin: boolean;
    is_bot: boolean;
    created_by_team_id?: string;
    created_by_team?: Pick<Team, "id" | "name">;
    theme_preference: ColorMode;
    email_notification_prefs?: NotificationPreferences;
    ui_preferences?: UiPreferences;
    deactivated_at?: string;
    email_verified_at?: string;
    created_at: string;
    updated_at: string;
}

export interface PersonalAccessToken {
    id: number;
    name: string;
    abilities: string[];
    last_used_at: string | null;
    created_at: string;
}

export interface TeamMemberPivot {
    id: string;
    user_id: string;
    team_id: string;
    role: "owner" | "admin" | "member";
    created_at: string;
    updated_at: string;
}

export interface UserWithTeamPivot extends User {
    pivot: TeamMemberPivot;
}

export interface Team {
    id: string;
    name: string;
    slug: string;
    description?: string;
    image_url?: string | null;
    settings: Record<string, unknown>;
    created_at: string;
    updated_at: string;
    pivot?: { role: "owner" | "admin" | "member" };
    members?: UserWithTeamPivot[];
    boards?: Board[];
}

export interface TeamMember {
    id: string;
    team_id: string;
    user_id: string;
    role: "owner" | "admin" | "member";
    created_at: string;
    user?: User;
}

export interface BoardSettings {
    auto_move_to_done?: boolean;
}

export interface Board {
    id: string;
    team_id: string;
    name: string;
    slug: string;
    description?: string;
    image_url?: string | null;
    is_archived: boolean;
    sort_order: number;
    default_task_template_id?: string;
    settings?: BoardSettings;
    created_at: string;
    updated_at: string;
    columns?: Column[];
    custom_fields?: BoardCustomField[];
    team?: Team;
}

export type CustomFieldType =
    | "text"
    | "number"
    | "date"
    | "checkbox"
    | "url"
    | "select"
    | "multi_select";

export interface CustomFieldOption {
    id: string;
    label: string;
    color: string;
}

/** A board-level custom field; task values live in `task.custom_fields[id]`. */
export interface BoardCustomField {
    id: string;
    board_id: string;
    name: string;
    type: CustomFieldType;
    options: CustomFieldOption[] | null;
    sort_order: number;
    show_on_card: boolean;
    created_at: string;
    updated_at: string;
}

export interface Column {
    id: string;
    board_id: string;
    name: string;
    color: string;
    wip_limit?: number;
    sort_order: number;
    is_done_column: boolean;
    created_at: string;
    updated_at: string;
    tasks?: Task[];
    tasks_count?: number;
}

export interface PaginatedResponse<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    next_page_url: string | null;
    prev_page_url: string | null;
}

export interface NotificationIndexResponse extends PaginatedResponse<AppNotification> {
    unread_count: number;
}

export interface ChecklistItem {
    id: string;
    text: string;
    completed: boolean;
}

export interface Checklist {
    id: string;
    title: string;
    items: ChecklistItem[];
}

export interface TaskLink {
    id: string;
    url: string;
    label: string;
}

export interface RecurrenceConfig {
    frequency: "daily" | "weekly" | "monthly" | "custom";
    interval: number;
    days_of_week?: number[];
    day_of_month?: number;
    end_date?: string;
    /** Server-managed schedule start, set when the task has no due date. */
    anchor_date?: string;
}

export interface TaskSummary {
    id: string;
    slug: string;
    task_number?: number;
    title: string;
    column_id: string;
    board_id?: string;
    board?: Pick<Board, "id" | "name" | "slug">;
}

/** A board a task may be moved to, as passed by TaskController@show. */
export interface TaskMoveTarget {
    id: string;
    name: string;
    slug: string;
    columns: Pick<
        Column,
        "id" | "name" | "color" | "is_done_column" | "wip_limit" | "tasks_count"
    >[];
}

/** Server-decided permissions for the task detail page. */
export interface TaskPermissions {
    update: boolean;
    delete: boolean;
    move: boolean;
    saveAsTemplate: boolean;
    /** Delete other people's comments (team owners/admins). */
    deleteAnyComment?: boolean;
}

export interface TaskTemplate {
    id: string;
    team_id: string;
    name: string;
    description_template?: string;
    priority: "urgent" | "high" | "medium" | "low" | "none";
    effort_estimate?: number;
    checklists?: Checklist[];
    label_ids?: string[];
    /** Null once the creating user has been deleted. */
    created_by: string | null;
    created_at: string;
    updated_at: string;
    creator?: User;
}

export interface Task {
    id: string;
    board_id: string;
    column_id: string;
    task_number?: number;
    slug?: string;
    parent_task_id?: string;
    gitlab_project_id?: string;
    title: string;
    description?: string;
    priority: "urgent" | "high" | "medium" | "low" | "none";
    sort_order: number;
    due_date?: string;
    effort_estimate?: number;
    /** Custom field values keyed by BoardCustomField id; null when none. */
    custom_fields: Record<string, unknown> | null;
    completed_at?: string;
    checklists?: Checklist[];
    links?: TaskLink[];
    recurrence_config?: RecurrenceConfig;
    recurrence_next_at?: string;
    /** Null once the creating user has been deleted. */
    created_by: string | null;
    created_at: string;
    updated_at: string;
    assignees?: User[];
    labels?: Label[];
    subtasks?: Task[];
    creator?: User;
    parent_task?: Task;
    dependencies?: Task[];
    blocked_by?: Task[];
    /** Board/list payloads: true while any `blocked_by` task is still open. */
    is_blocked?: boolean;
    /** Loaded on dependency tasks so cross-board chips can link and label. */
    board?: Pick<Board, "id" | "name" | "slug">;
    gitlab_project?: GitlabProject;
    gitlab_refs?: TaskGitlabRef[];
    figma_links?: TaskFigmaLink[];
    comments?: Comment[];
    activities?: Activity[];
    attachments?: Attachment[];
    comments_count?: number;
    attachments_count?: number;
    subtasks_count?: number;
    completed_subtasks_count?: number;
    checklist_progress?: { completed: number; total: number };
    is_completed?: boolean;
}

export interface Label {
    id: string;
    team_id: string;
    name: string;
    color: string;
    created_at: string;
}

export interface Comment {
    id: string;
    task_id: string;
    user_id: string;
    parent_id: string | null;
    body: string;
    created_at: string;
    updated_at: string;
    user?: User;
    replies?: Comment[];
}

export interface Activity {
    id: string;
    task_id: string;
    user_id?: string;
    /** The actor was a user who has since been deleted (user is then null). */
    actor_deleted?: boolean;
    action: string;
    changes: Record<string, unknown>;
    created_at: string;
    user?: User;
}

export interface Attachment {
    id: string;
    task_id: string;
    user_id: string;
    filename: string;
    file_size: number;
    mime_type: string;
    thumbnail_url?: string;
    created_at: string;
    user?: User;
}

export interface AppNotification {
    id: string;
    type: string;
    data: {
        type: string;
        task_id: string;
        task_title: string;
        board_id: string;
        team_id: string;
        team_slug: string;
        board_slug: string;
        task_slug: string;
        message: string;
        [key: string]: unknown;
    };
    read_at: string | null;
    created_at: string;
    /**
     * Server-resolved link (task → board → team) built from current records;
     * null when nothing the user can still access resolves.
     */
    url?: string | null;
    /** Current team/board names for display; null when unresolvable. */
    context?: { team_name: string; board_name: string | null } | null;
}

export interface GitlabConnection {
    id: string;
    name: string;
    base_url: string;
    is_active: boolean;
    created_at: string;
    updated_at: string;
}

export interface GitlabProject {
    id: string;
    gitlab_connection_id: string;
    team_id: string;
    gitlab_project_id: number;
    name: string;
    path_with_namespace: string;
    default_branch: string;
    web_url: string;
    webhook_id?: number;
    last_synced_at?: string;
    created_at: string;
    updated_at: string;
    connection?: GitlabConnection;
    team?: Team;
}

export interface TaskGitlabRef {
    id: string;
    task_id: string;
    ref_type: "merge_request" | "branch";
    gitlab_iid?: number;
    gitlab_ref?: string;
    title?: string;
    state?: string;
    url: string;
    pipeline_status?: string;
    author?: string;
    meta: Record<string, unknown>;
    last_synced_at: string;
    created_at: string;
    updated_at: string;
}

export interface FigmaConnection {
    id: string;
    name: string;
    is_active: boolean;
    created_at: string;
    updated_at: string;
}

export interface TaskFigmaLink {
    id: string;
    task_id: string;
    figma_connection_id: string;
    file_key: string;
    node_id?: string;
    name: string;
    url: string;
    thumbnail_url?: string;
    last_modified_at?: string;
    meta: Record<string, unknown>;
    last_synced_at: string;
    created_at: string;
    updated_at: string;
    figma_connection?: FigmaConnection;
}

export interface SavedFilter {
    id: string;
    board_id: string;
    user_id: string;
    name: string;
    filter_config: Record<string, unknown>;
    is_default: boolean;
    created_at: string;
    updated_at: string;
}

export interface AutomationRule {
    id: string;
    board_id: string;
    name: string;
    is_active: boolean;
    trigger_type: string;
    trigger_config: Record<string, unknown>;
    action_type: string;
    action_config: Record<string, unknown>;
    created_at: string;
    updated_at: string;
}

export interface BoardTemplate {
    id: string;
    name: string;
    description?: string;
    created_by: string;
    template_data: Record<string, unknown>;
    created_at: string;
    updated_at: string;
    creator?: User;
}

export type SsoProviderType = "saml2" | "oidc";

interface SsoConfigurationBase {
    id: string;
    name: string;
    /** Login button text ("Sign in with <label>"); falls back to name. */
    button_label?: string | null;
    attribute_mapping?: {
        email?: string;
        name?: string;
    } | null;
    is_active: boolean;
    created_at: string;
    updated_at: string;
}

/** Admin view of a SAML2 provider. The certificate is never sent. */
export interface SamlSsoConfiguration extends SsoConfigurationBase {
    provider: "saml2";
    entity_id: string;
    login_url: string;
    logout_url?: string | null;
    metadata_url?: string | null;
    has_certificate: boolean;
}

/** Admin view of an OIDC provider. The client secret is never sent. */
export interface OidcSsoConfiguration extends SsoConfigurationBase {
    provider: "oidc";
    issuer: string;
    client_id: string;
    has_client_secret: boolean;
    scopes: string;
    allowed_algorithms?: string[] | null;
    fetch_userinfo: boolean;
    end_session_enabled: boolean;
    /** Exact redirect URI to register with the IdP. */
    redirect_uri: string;
}

export type SsoConfiguration = SamlSsoConfiguration | OidcSsoConfiguration;

/** An active SSO provider as listed on the login page. */
export interface SsoLoginProvider {
    id: string;
    provider: SsoProviderType;
    label: string;
    url: string;
}

export type BoardViewMode = "kanban" | "list" | "workload";

/** One hit from GET route("search") — the quick switcher task search. */
export interface TaskSearchResult {
    id: string;
    task_number: number | null;
    title: string;
    /** Route key for route("tasks.show", …): "{number}-{slug}" or the id. */
    slug: string;
    completed_at: string | null;
    board: { name: string; slug: string };
    team: { name: string; slug: string };
    column: { name: string } | null;
}

export interface TaskSearchResponse {
    tasks: TaskSearchResult[];
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User;
    };
    currentTeam?: Team;
    teams?: Team[];
    unreadNotificationsCount?: number;
    flash?: {
        success?: string | null;
        error?: string | null;
        token?: string | null;
    };
    reverb?: {
        key: string;
        host: string;
        port: number;
        scheme: string;
    };
};
