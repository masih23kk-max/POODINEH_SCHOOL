# Poodineh School — Project Instructions

## Product and visual direction
- This is a single-school Persian (fa-IR), RTL school platform. Grades are only 7, 8, and 9.
- Keep the interface in Persian; the brand is «پودینه» / Poodineh.
- The visual target is the user-approved illustrated pastel-purple school concept: school/student illustration in the hero, role-entry card, and preview area showing a soft student dashboard alongside a dark admin dashboard. Treat that reference as the source of truth; do not replace it with a generic SaaS template or drift into plain white/navy.
- Shared design colors: deep admin background #11101b, panel #1c1a2a, purple #a99aff, mint #7de0c0, orange #ffb17d, blue #82c9ff. The public/entry experience stays warm pastel and glass-like.
- Use the existing Vazirmatn font assets and shared CSS tokens. Keep PHP/HTML, CSS, JS, and fonts separated.

## Design engineering
- Use the upstream Emil Kowalski design-engineering skill at `.agents/skills/emil-design-eng/SKILL.md` for UI implementation and review.
- Animation must communicate state, spatial relation, or feedback; don't add motion just for decoration. Avoid motion on frequent keyboard actions.
- Prefer transform/opacity for motion; specify animated properties (never `transition: all`); use interruptible CSS transitions for ordinary UI.
- Use responsive layouts, visible keyboard focus, touch-friendly controls, and `prefers-reduced-motion`. Guard hover-only effects with `@media (hover: hover) and (pointer: fine)`.
- UI feedback should be quick: button press feedback around 100–160ms; small UI transitions generally 150–250ms and under 300ms. Use a responsive ease-out for entrances; never use ease-in for UI entrances.
- Review actual states and edge cases, not just the static screenshot. Long Persian names, empty states, errors, mobile widths, and role access matter.

## Engineering workflow
- Inspect existing code and tests before changing behavior. Preserve the existing architecture unless a clear issue requires a focused refactor.
- Do not claim a feature or test passed unless it was actually run.
- Prefer small, coherent commits with clear messages. Run the existing browser smoke workflow after relevant changes and fix failures before continuing.
- Keep production database/configuration separate from CI-only SQLite fixtures.
