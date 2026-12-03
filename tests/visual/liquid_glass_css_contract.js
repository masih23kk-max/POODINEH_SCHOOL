'use strict';

const fs = require('node:fs');
const path = require('node:path');
const postcss = require('postcss');

const cssPath = path.join(__dirname, '..', '..', 'assets', 'css', 'liquid-glass.css');
const css = fs.readFileSync(cssPath, 'utf8');
const root = postcss.parse(css, { from: cssPath });
const selectors = new Set();

root.walkRules((rule) => {
    if (!rule.selector || rule.nodes === undefined) {
        throw new Error('Invalid or empty CSS rule near line ' + rule.source.start.line);
    }
    selectors.add(rule.selector);
});

const requiredSelectors = [
    '.hero-login .role-card',
    '.student-dashboard-preview',
    '.admin-dashboard-preview',
    '.admin-dashboard .admin-sidebar',
    '.student-dashboard-page .student-sidebar',
    '.teacher-dashboard-page .teacher-sidebar',
    '.parent-grades-page .grades-section',
    '.change-password-page .password-card',
    '.logout-page .logout-card',
    'body.dark-mode.logout-page .logout-card',
    '.parent-dashboard-page .classes-header',
    '.parent-dashboard-nav',
    '.parent-dashboard-page .parent-dashboard-nav .classes-back'
];

const missing = requiredSelectors.filter((selector) => {
    return !Array.from(selectors).some((entry) => entry.includes(selector));
});

if (missing.length) {
    throw new Error('Missing Liquid Glass selectors: ' + missing.join(', '));
}

const requiredFeatures = [
    'prefers-reduced-motion',
    ':focus-visible',
    '@supports not (backdrop-filter: blur(1px))',
    '@media (forced-colors: active)'
];

for (const feature of requiredFeatures) {
    if (!css.includes(feature)) {
        throw new Error('Missing Liquid Glass accessibility feature: ' + feature);
    }
}

const forcedColorsBlock = css.split('@media (forced-colors: active)')[1] || '';
if (!forcedColorsBlock.includes('.logout-page')) {
    throw new Error('Logout confirmation is missing forced-colors keyboard focus styling.');
}

console.log(
    'Liquid Glass CSS parsed successfully (' +
    root.nodes.length +
    ' top-level nodes, ' +
    selectors.size +
    ' selector rules).'
);
