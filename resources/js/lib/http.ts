// JSON requests outside Inertia (the play screen's run endpoints, PRD §6). Sends the
// XSRF-TOKEN cookie back as X-XSRF-TOKEN, which Laravel's CSRF check accepts.

export type JsonResult<T> =
    | { ok: true; status: number; data: T }
    | {
          ok: false;
          status: number;
          message: string;
          errors: string[];
      };

const REQUEST_TIMEOUT_MS = 15_000;

function xsrfToken(): string | null {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : null;
}

/** Per-endpoint wording for a status, e.g. a 409 means something else for a start. */
export type FailureMessages = Partial<Record<number, string>>;

/** A readable message for each failure the run endpoints can return. */
function failureMessage(
    status: number,
    body: Record<string, unknown>,
    messages: FailureMessages = {},
): string {
    const custom = messages[status];

    if (custom !== undefined) {
        return custom;
    }

    switch (status) {
        case 403:
            return 'This run can’t be continued here. Start a new one.';
        case 404:
            return 'This quiz is no longer available.';
        case 409:
            return 'This run has already moved on. Start a new one.';
        case 419:
            return 'Your session expired. Reload the page and try again.';
        case 422:
            return typeof body.message === 'string' && body.errors === undefined
                ? body.message
                : 'This quiz can’t be played yet:';
        case 429:
            return 'Too many runs started. Please wait a minute and try again.';
        default:
            return 'Something went wrong. Check your connection and try again.';
    }
}

export async function postJson<T>(
    url: string,
    body: unknown = {},
    options: { keepalive?: boolean; messages?: FailureMessages } = {},
): Promise<JsonResult<T>> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    const token = xsrfToken();

    if (token !== null) {
        headers['X-XSRF-TOKEN'] = token;
    }

    let response: Response;

    try {
        response = await fetch(url, {
            method: 'POST',
            headers,
            body: JSON.stringify(body),
            credentials: 'same-origin',
            keepalive: options.keepalive,
            // A hung request must not leave the play screen stuck on "checking…".
            signal: AbortSignal.timeout(REQUEST_TIMEOUT_MS),
        });
    } catch {
        return {
            ok: false,
            status: 0,
            message: failureMessage(0, {}),
            errors: [],
        };
    }

    const data = (await response.json().catch(() => ({}))) as Record<
        string,
        unknown
    >;

    if (response.ok) {
        return { ok: true, status: response.status, data: data as T };
    }

    const errors =
        response.status === 422 &&
        typeof data.errors === 'object' &&
        data.errors !== null
            ? Object.values(data.errors as Record<string, string[]>).flat()
            : [];

    return {
        ok: false,
        status: response.status,
        message: failureMessage(response.status, data, options.messages),
        errors,
    };
}
