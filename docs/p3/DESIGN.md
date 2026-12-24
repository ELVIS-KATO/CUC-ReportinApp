# Phase 3 design: design system, glass, dark theme, motion and the app shell

Owner decisions: D5, D15, D16, D17, D18, D39, D58, D84. The UI redesign merged as PR #7 is the base (tokens, O3 inputs and buttons, responsive shell, dashboard, list screens). Lead decisions L23–L33 settle the phase 3 "ask first" items under D84 and wait for the owner's review.

## 1. What PR #7 left open (gap analysis, main at `4d2c847`)

| Area | Missing or partial |
|---|---|
| Components | Date picker, reusable period picker, generic searchable combobox, select pane, toast provider (the `Toast` exists but nothing uses it), underline-style input, focus rings on chips, segments, filters, sidebar and tab items, checkbox and toggle; several controls below 44 px on phone |
| Glass | No glass at all: `GlassCard` is a solid card; `expo-glass-effect` installed but unused; `detectLiteLook()` and the `liteLook` flag exist but nothing reads them; no print rules |
| Motion | Reanimated 4 installed, unused; modals ignore "reduce motion"; KPI count-up is 600 ms |
| Dark theme | Two surface levels only; several colours hard-coded outside the theme (toast, section badge, modal backdrops, shell badge, FAB) |
| Shell | Officers still see Admin; no Staff page; Notifications and Profile in the sidebar and phone tabs for every role; directors' "My Reports" label; no treasurer navigation |
| Screens | No component gallery, no treasurer sample screens |
| Proof | No size, start-up, frame-rate or contrast measurement; screenshot scripts are local and not committed |

## 2. Lead decisions

**L23 (Q11). Officer navigation.** Sidebar and phone bar: Home, My Reports, Churches, Staff, Announcements. Notifications and Profile move to the top bar (bell and avatar) for every role, as phase 3 asks for pastors. No Approvals and no Admin for officers (D19). Reason: these are the officers' phase 7–8 duties; Announcements is their own module (D40).

**L24. Performance targets.** The proposed targets are adopted as the targets: Android download 30 MB or less per device (App Bundle), cold start to a usable Home 3 s or less, screen change under 300 ms and scrolling at 60 fps, a monthly report sent in 50 KB or less. This phase measures what can be measured on this machine (web bundle size, the size of a sent report, start-up of the web build) and lists what needs a real low-end Android phone (cold start, frame rate), which cannot be measured here.

**L25. Reference images.** `docs/design-references/` has the two home pages and the form builder; there is no input-field image. The inputs follow the OpenMRS O3 / Carbon documentation (D16, D58): label above, filled field with a bottom border that thickens on focus, helper text below, error in red with an icon. When the owner adds an input-field image, the inputs are checked against it.

**L26 (glass, D5, D18). Glass where it is cheap, solid everywhere else.**
- Web: translucent fill with CSS `backdrop-filter` blur for the top bar, sidebar, sheets and dialog surfaces; only where the browser supports it and the user has not asked for reduced transparency.
- iOS: `expo-glass-effect` (already installed) for the same surfaces where the OS supports it.
- Android: solid tinted surfaces. Blur is costly on cheap Android phones (D18), so it is off.
- Everywhere: the existing `liteLook` flag (auto-detected by `detectLiteLook()` and the user's toggle) and the system "reduce transparency" setting switch to the solid fallback.
- Form inputs, table cells and dashboard figures always sit on solid fills; text on glass is checked for WCAG AA in both themes.
- Print and PDF never show glass: a print stylesheet turns glass surfaces solid, and server PDFs never had it.

No new library is added.

**L27. Glass on forms.** Glass may frame a form only as the screen's top bar and sheets. Section panels and inputs are solid (D16: the inputs follow O3). Reason: on the cheapest phones there is no blur anyway, and on web a blurred form panel lowers the contrast of labels for no gain. This answers the "sample form screen in both" conflict without a library or a second build.

**L28. Motion.** Reanimated 4 (installed) for transitions of 150 to 250 ms: screen changes, card expand, sheet and dialog open, list insert, toast in and out. Every animation goes through one hook that honours "reduce motion" (the existing `use-reduced-motion`), and the KPI count-up drops to 250 ms (none with reduce motion). RN `Modal` animations follow the same rule.

**L29. Dark theme layers.** Explicit surface tokens `surface0` (page), `surface1` (card), `surface2` (raised: sheets, menus), `surface3` (overlay), each a visible step, and borders that stay visible on each. Every hard-coded colour outside `constants/theme.ts` moves onto the theme. No pure black except the shadow colour. The brand colours and the light palette do not change.

**L30. Components to build or finish.** Date picker (calendar sheet on phone, popover on web, typed entry still allowed), period picker (month, quarter, half, year, Sabbath week), searchable combobox (single and multi, keyboard on web), select pane (list with search, checkboxes, selected count), toast provider (queue, polite announcements for screen readers), underline input style (L25), focus rings on every focusable control, 44 px touch targets on phone everywhere. All built in our own components on React Native primitives (D58).

**L31. Component gallery.** A screen at `/gallery`, visible only in development builds and to the IT admin, showing every component in every state in both themes. It is also what the screenshot script captures.

**L32. Treasurer sample screens (D15, D39).** Built from the paper cash book, cash declaration and tithe register in `docs/paper-forms/treasury/`, with sample data only and a visible "Sample — not live" banner: Home (this week's status, totals by fund, reminders, sign-off), This Sabbath (cash book entry with the type-to-find givers list and the new-giver step that warns of similar names, D32), Cash declaration (denominations from the money setting of phase 2, L5), deposit slip photo (picker shown, nothing uploaded), sign-off panel (treasurer and district pastor, D3), Givers, History in paper view, and the Executive Treasurer's view (totals by fund and by church, trust versus local, exceptions list). The fund columns shown are the paper's, labelled as sample, because CUC's fund list is phase 11 (Q20). They are reachable from the gallery only, not from any real role's navigation, until phase 11.

**L33. Orientation and screenshots.** The app allows both orientations (`app.config.ts`), and landscape paper forms suggest turning the phone (D30). A committed Playwright script (`app/e2e/screenshots.spec.ts`, run on demand, not in the default e2e run) captures the gallery, the shells of every role and the treasurer screens at 1440, 768 and 390 px in light and dark, using the e2e demo accounts.

## 3. Acceptance

The gallery; the treasurer sample screens; the measurements of L24 (with what could not be measured stated); a contrast check (a Vitest test computing WCAG ratios for every text/surface pair in both themes, glass included); screenshots per L33; a description of the frame-rate check that needs an Android phone; Vitest, `tsc`, lint, `npm audit --omit=dev`; the Pest suite unchanged.
