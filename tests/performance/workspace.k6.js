import http from 'k6/http';
import { check, fail, sleep } from 'k6';

// Never point this smoke test at a deployed installation. The account and
// origin belong only to the disposable E2E fixture in GitHub Actions.
const origin = 'http://127.0.0.1:8000';
if (__ENV.PITMETRIC_PERFORMANCE_FIXTURE !== '1') {
    throw new Error('Start the isolated performance fixture before running k6.');
}

export const options = {
    vus: 2,
    duration: '20s',
    noCookiesReset: true,
    // CI guardrails, not a production capacity estimate.
    thresholds: {
        checks: ['rate==1'],
        http_req_failed: ['rate<0.01'],
        'http_req_duration{name:ready}': ['p(95)<1000'],
        'http_req_duration{name:home}': ['p(95)<2000'],
        'http_req_duration{name:dashboard}': ['p(95)<2500'],
        'http_req_duration{name:sessions}': ['p(95)<2500'],
    },
};

let authenticated = false;

function get(path, name) {
    return http.get(origin + path, { tags: { name }, redirects: 0, timeout: '10s' });
}

function authenticate() {
    const login = get('/login', 'login');
    const token = login.html().find('input[name="_token"]').first().attr('value');
    if (!check(login, { 'login form is available': response => response.status === 200 && Boolean(token) })) {
        fail('Temporary fixture login form unavailable');
    }

    const response = http.post(origin + '/login', {
        email: 'e2e@pitmetric.test',
        password: 'PitMetric-E2E-2026!',
        _token: token,
    }, { tags: { name: 'authenticate' }, redirects: 0, timeout: '10s' });

    if (!check(response, { 'fixture session created': result => result.status === 302 && String(result.headers.Location).includes('/dashboard') })) {
        fail('Temporary fixture authentication failed');
    }

    authenticated = true;
}

export default function () {
    if (!authenticated) authenticate();

    const ready = get('/health/ready', 'ready');
    check(ready, { 'readiness responds OK': response => response.status === 200 && response.json('status') === 'ok' });

    const publicHome = get('/it', 'home');
    check(publicHome, { 'public home responds': response => response.status === 200 && response.body.includes('PitMetric') });

    for (const [path, name] of [['/dashboard', 'dashboard'], ['/sessions', 'sessions']]) {
        const response = get(path, name);
        check(response, { [`${name} renders the authenticated workspace`]: result => result.status === 200 && result.body.includes('data-pm-workspace') });
    }

    sleep(1);
}
