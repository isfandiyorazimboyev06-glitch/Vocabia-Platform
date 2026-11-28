// What the backend shares as `auth.user` (HandleInertiaRequests). Deliberately has no
// email or google_id (PRD §3).
export type User = {
    id: number;
    name: string;
    avatar_url: string | null;
};

export type Auth = {
    user: User | null;
};
