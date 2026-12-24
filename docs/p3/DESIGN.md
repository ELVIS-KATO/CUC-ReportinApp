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

## 4. Lead decisions from the build and review (L91–L105)

Taken during the phase 3 build and its review (48 findings, 42 confirmed by a verifier and fixed or recorded here). Pending the owner's review, like L23–L33.

**L91. Amber as text.** A separate token `warnText` carries amber text: light `#8a5200` (at least 4.5:1 on every light surface), dark the same as `warn`. `warn` and the amber chart colour stay as they are (the brand and light palette do not change, L29). Text is held to 4.5:1 in both themes with no exemptions. Chart fills in light (amber `#e0a43a`, green `#4aa37b`) are below 3:1 on the page tint. They are accepted because charts sit on cards and every series also carries its label or value (colour is never the only cue, WCAG 1.4.1).

**L92. Fixed colours ratchet.** `app/tests/no-fixed-colours.test.ts` freezes each file's count of the fixed light palette (`Colors.white`, `navy`, `teal`, `ink`, `inkSoft`, `mist`, `danger`, `success`, `warning`). The form-filling files are at 0. About 130 uses remain in 29 files (admin, profile, approvals, sign-in family, reports). Each later phase converts the files it touches and lowers their baselines; a baseline never goes up. Brand areas use `OnBrand`, letterhead previews use `Paper`.

**L93. Light surface layers.** In light, `surface1` to `surface3` are all white (the light palette is fixed). The steps come from borders and elevation. Strictly rising luminance is required in dark only.

**L94. Periods in pickers.** A Sabbath week runs Sunday to Saturday and ends on the Sabbath. A fiscal year that starts in January is named by its year ("2026"). Otherwise it is named by the year it starts in; that name is provisional until the owner sets a fiscal start other than January. A picked period is always matched to the API's period records by its start and end dates, never by its number or label.

**L95. Toasts.** Errors are announced assertively and everything else politely. A toast with an action stays until it is dismissed.

**L96. Roles for screen readers.** The segmented control is a radio group. `DataTable` keeps button roles for sortable headers, so the e2e name lookups stay as they are, until an accessibility pass moves it to grid roles.

**L97. Menus.**
- The IT admin sees Staff (read-only; the role holds `staff.view`).
- Officer assistants get the generic menu built from their permissions.
- The system owner sees Home and Admin until phase 10 builds the owner portal.
- Reports appears only with a `reports.view.*` or `reports.fill.*` permission (D2, D62).
- Notifications and Profile are in the top bar only. Their pages still open by URL.

**L98. Gallery access.** The gallery and the treasurer sample screens open for the IT admin or the system owner, and only in a development build or an export built with `EXPO_PUBLIC_GALLERY=1` (a review build for the owner). Production builds for the host never set the flag. The gallery code ships as route chunks that load only when opened (the treasurer chunk is about 29 KB gzip). Leaving it out of production bundles is not worth a build split now.

**L99. Treasurer samples (sample rules only, replaced in phase 11).**
- Cash book column 19 is calculated as 50% of the combined offering, marked as an open question (P50).
- Local funds are the amount received less the trust funds remitted.
- Other currencies are never converted (P56).
- A cash declaration difference is a warning, not a block (P58).
- The district pastor signs after the treasurer, with the deposit slip attached (paper Note 2).
- "Banked after the due day" and "not banked" appear in the app only (D53).
- History opens each week as a read-only paper cash book. The monthly tithe register (INVENTORY 19) is deferred to phase 11.

**L100. Screenshot data.** `app/e2e/screenshots.spec.ts` uses a mocked API (`app/e2e/p3-mocks.ts`, with roles copied from `Access.php`) in place of the L33 demo accounts. That keeps it fast and stable, and it covers all seven role shells, the church treasurer included. A screenshot run against the real e2e API is part of the final full run (D85).

**L101. Start-up time.**
- What fails: the throttled web profile (4x CPU, 1.6 Mbps, 150 ms) takes 11.4 s cold and 8.9 s warm against the 3 s target (docs/p3/MEASUREMENTS.md). Unthrottled it is under 1 s. This is recorded as a failing measurement, not hidden.
- The planned fixes:
  - long cache headers for `_expo/static` in the host config (`deploy/`, backend);
  - leaving the unused Inter weights out of the export;
  - a leaner first-paint bundle.
- When: a performance pass before the final full run. The phone figure is the owner's procedure in MEASUREMENTS section 4.

**L102. Autosave size.** Every autosave sends the whole answers document. One body is at most about 35 KB for an 80-church district, under the 50 KB target (L24). A filling session is several hundred KB. Phase 4 (form definition v2) decides with the backend whether a save sends only the changed values.

**L103. npm audit.** `npm audit --omit=dev` reports 7 advisories (5 moderate, 2 high), in `minimatch` in the Expo toolchain and `domutils`/`css-what` under `react-native-svg`. The only npm fix is a breaking downgrade, so nothing is force-fixed (L38). The SVG parser only reads the app's own bundled images. Revisit at each Expo SDK patch upgrade.

**L104. Phone tab labels.** With five tabs at 390 px, a label shrinks to fit (10 px minimum) and then wraps to two lines. A long single word wraps at a soft hyphen in its middle ("Announc- / ements"). It is never cut off and gets no new shorter wording.

**L105. Staff postings shape.** `GET /staff` returns `postings: [{post_type, position, target}]`, as the controller already does. `API_CONTRACT.md` says so.
