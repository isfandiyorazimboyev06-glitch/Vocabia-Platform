// Player history (Progress module, PRD §7 My plays and sidebar; Q8 pagination).

/** PRD §5/§7: unpublished quizzes are "Unavailable"; their creator sees "Unpublished". */
export type PlayAvailability = 'available' | 'unpublished' | 'unavailable';

export type RecentPlay = {
    ulid: string;
    title: string;
    passed: boolean;
    availability: PlayAvailability;
};

export type PlayEntry = {
    ulid: string;
    title: string;
    availability: PlayAvailability;
    passed: boolean;
    attempts: number;
    best_reached: number;
    question_count: number;
    first_passed_at: string | null;
};

export type Pagination = {
    current_page: number;
    last_page: number;
    total: number;
};

/** The quiz page's upvote button (Voting, PRD §9, Q7). */
export type VoteState = {
    voted: boolean;
    can_toggle: boolean;
    note: string | null;
};
