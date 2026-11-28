// Creator Studio data (Quizzes module, PRD §4/§5/§7).

export type QuizMode = 'strict' | 'casual';
export type QuizStatus = 'draft' | 'published' | 'unpublished';

export type StudioQuiz = {
    id: number;
    ulid: string;
    title: string;
    status: QuizStatus;
    is_listed: boolean;
    mode: QuizMode | null;
    question_count: number;
    updated_at: string | null;
    can: {
        edit: boolean;
        delete: boolean;
        publish: boolean;
        unpublish: boolean;
        duplicate: boolean;
    };
};

export type QuestionDraft = {
    id: number | null;
    prompt: string;
    options: [string, string, string, string];
    correct_option_index: number | null;
};

export type QuizDraft = {
    id: number;
    title: string;
    description: string | null;
    mode: QuizMode | null;
    seconds_per_question: number | null;
    questions: QuestionDraft[];
};
