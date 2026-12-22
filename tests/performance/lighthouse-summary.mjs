import { readFileSync, readdirSync } from 'node:fs';

const directory = process.argv[2] ?? 'performance-results';
const reports = readdirSync(directory).filter(name => /^lighthouse-.*\.json$/.test(name)).sort();
if (reports.length !== 2) throw new Error('Expected two Lighthouse reports (desktop and mobile).');

console.log('| Lighthouse lab profile | Performance | Accessibilità | LCP (ms) | TBT (ms) | CLS |');
console.log('| --- | ---: | ---: | ---: | ---: | ---: |');
for (const name of reports) {
    const report = JSON.parse(readFileSync(`${directory}/${name}`, 'utf8'));
    if (report.runtimeError) throw new Error(`${name}: Lighthouse runtime error`);
    const url = new URL(report.finalDisplayedUrl ?? report.finalUrl);
    if (url.origin !== 'http://127.0.0.1:8000' || url.pathname !== '/it') {
        throw new Error(`${name}: unexpected final URL`);
    }
    const performance = report.categories?.performance?.score;
    const accessibility = report.categories?.accessibility?.score;
    const lcp = report.audits?.['largest-contentful-paint']?.numericValue;
    const tbt = report.audits?.['total-blocking-time']?.numericValue;
    const cls = report.audits?.['cumulative-layout-shift']?.numericValue;
    if (![performance, accessibility, lcp, tbt, cls].every(Number.isFinite)) {
        throw new Error(`${name}: incomplete Lighthouse measurements`);
    }
    console.log(`| ${name.replace('lighthouse-', '').replace(/\.report\.json$|\.json$/g, '')} | ${Math.round(performance * 100)} | ${Math.round(accessibility * 100)} | ${Math.round(lcp)} | ${Math.round(tbt)} | ${cls.toFixed(3)} |`);
}
