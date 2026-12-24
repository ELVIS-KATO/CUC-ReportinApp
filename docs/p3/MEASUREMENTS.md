# Phase 3 measurements (L24, stage 5)

Measured 2026-12-24 on a Windows 11 development machine, branch p3/design-system, Expo SDK 58 web export, production
mode (minified). No Android phone was available: section 4 is the procedure for the owner to run.

## 1. Web production bundle

Command (in `app/`): `EXPO_PUBLIC_GALLERY=1 npx expo export --platform web --clear`. The flag includes the gallery routes; a
normal build is slightly smaller. Sizes are bytes of the files in `dist/`; gzip is `zlib.gzipSync` default level (a server
may do slightly better or worse).

| Item | Raw | Gzip |
|---|---|---|
| All JS (43 files, all routes) | 3,392,159 (3.24 MB) | 930,516 (909 KB) |
| Loaded on first paint: runtime + `__common` + `entry` | 2,530,835 (2.41 MB) | about 651,000 (636 KB) |
| `__common-*.js` (shared libraries) | 1,382,798 | 341,451 |
| `entry-*.js` (app shell, theme, i18n, kit) | 1,138,105 | 300,362 |
| `treasurer-*.js` (gallery sample screens, route chunk) | 88,552 | 29,259 |
| `structure-*.js` (admin structure, route chunk) | 78,400 | 25,463 |
| Other route chunks | 0.8 to 88 KB each | |
| Fonts (`.ttf`) in `dist/` | 7,560,540 | n/a |
| Images (png, ico) | 159,353 | n/a |

Notes
- Route chunks load on demand. The largest route chunks are the admin structure page and the gallery treasurer samples.
- The `.ttf` total is every Inter weight and italic that the font package ships. Only the weights that `useFonts` in
  `app/src/app/_layout.tsx` names are fetched at run time (the measured transfer below, about 2.3 MB uncompressed, includes
  them). Trimming the unused font files from the export is a follow-up (no code in `dist/` needs them).
- Not measured: a normal build without the gallery flag; native bundle size (see section 4).

## 2. Web start-up (time until the Home screen shows)

Method: `scratchpad/startup.cjs`-style Playwright (Chromium) script, mocked API (route interception, instant answers), the
production export served by a local static server with gzip on JS, 390x844 viewport, signed in (token in local storage),
user is a district pastor. The clock starts at navigation commit and stops when the text "Welcome, <name>" is visible
(that is the Home screen with the shell). Six runs per profile, median reported. Browser cache is empty each run.

| Profile | First contentful paint | DOMContentLoaded | Home visible (median) | Runs (ms) |
|---|---|---|---|---|
| No throttling (local) | 1,016 ms | 392 ms | 1,171 ms | 1663, 1134, 1081, 1117, 1617, 1171 |
| CPU 4x slower, 1.6 Mbps (200 KB/s), 150 ms latency | 14,612 ms | 4,451 ms | 15,309 ms | 15309, 15457, 14418, 14688, 14822, 15392 |

Reading: on a good connection a first visit is about 1.2 s. On a slow phone and a slow link the first visit is dominated by the
download of about 2.3 MB (fonts and JS). Repeat visits are not measured here (HTTP cache and font cache would
help a lot; the shared host must send long cache headers for the hashed files under `_expo/static`). The API round trips
(me, config, translations) are instant in this test, so real start-up adds three requests to a real server. The performance
target in `docs/AGENT_PROMPT.md` is to be confirmed on the real phone (section 4); this number is only an upper-level web figure.

## 3. Size of a sent report

What the app sends: the autosave `PUT submissions/{id}` carries `{ answers, changed_paths, base_version }`
(`SaveInput` in `app/src/features/forms/api.ts`); the final `POST submissions/{id}/submit` carries only
`{ acknowledged_warnings, warning_notes }` (47 bytes when empty). A sent report therefore means the largest body, a save
that carries the whole answers document (the first save of a pasted or restored draft, or a resend after a conflict). Normal
autosaves send only changed paths and are a few hundred bytes.

Method: a filled answers document was generated from the real form definitions in `api/database/forms/` (every input of every
section filled: integers 0 to 120, money up to 4,000,000 as `DECIMAL` strings, 600-character narratives, 4 challenge rows,
declaration ticked), shaped as `{ sectionKey: { rowOrFieldKey: value } }` and church rows as
`{ sectionKey: { churchId: { column: value } } }` (the paths in `app/src/features/forms/paths.ts` and
`FormRenderer.tsx`). The script serialised it with `JSON.stringify`. Assumption: the exact row-key scheme for church rows and
repeating rows may differ slightly from the real one; the size is within a few percent either way.

| Report | Body bytes | KB | Against 50 KB target |
|---|---|---|---|
| `church_monthly` (quarterly church statistics), 15 churches, 16 columns | 6,673 | 6.5 | 13% |
| `church_monthly`, 40 churches | 17,638 | 17.2 | 34% |
| `church_monthly`, 80 churches (very large district) | 35,194 | 34.4 | 69% |
| `district_monthly`, all 14 sections filled | 3,597 | 3.5 | 7% |
| Submit call (any form) | 47 | 0.05 | under 1% |

All are under 50 KB before compression; the host's gzip would make them about 4 to 6 times smaller. A district with more than
about 115 churches would pass 50 KB uncompressed, which no CUC district comes near.

## 4. What needs a real low-end Android phone (owner procedure)

Not measurable here: cold start, scroll and transition frame rate, glass on a weak GPU, the installed size. Use a low-end
phone (about 2 GB RAM, for example a Tecno, Infinix or Samsung A-series), USB debugging on, `adb` installed, a release
build (not the development client, which is much slower).

### 4.1 Build and size
1. In `app/`, one-time: `npx eas-cli login`, then `npx eas-cli build:configure`.
2. Android App Bundle for the store: `npx eas-cli build --platform android --profile production` (needs an `eas.json`
   production profile). Download the `.aab`. Its size is the file size. The download the user sees is smaller: run
   `bundletool build-apks --bundle=app.aab --output=app.apks --mode=universal` then check `app.apks` (zip) size, or upload to
   Play Console internal testing and read "Download size" under the bundle explorer.
3. For a quick installable test build: `npx eas-cli build --platform android --profile preview` (set `"buildType": "apk"` in
   the profile), then `adb install app.apk`. APK size: `ls -l app.apk` (or `dir app.apk`).
4. Target: record the AAB size, the universal APK size and the installed size (Settings > Apps > CUC Reporting > Storage).

### 4.2 Cold start
1. Close the app, then clear it from recents. For a true cold start also run `adb shell am force-stop <package>`
   (the package is `android.package` in `app.config.ts`).
2. `adb shell am start -W -n <package>/.MainActivity` and read `TotalTime` (to first frame) and `WaitTime`.
   Repeat 10 times; report the median and the worst.
3. For "usable" time (login or Home shown), screen-record (`adb shell screenrecord /sdcard/start.mp4`, stop with Ctrl+C,
   `adb pull /sdcard/start.mp4`) and count frames from tap to the Home heading.
4. Do it once on Wi-Fi and once on mobile data, signed in with cached config.

### 4.3 Frame rate and the glass surfaces
Android always uses the solid fallback (no glass) per L26, so the check is that nothing is slow, not that glass looks right.
1. Open Developer options > Profile GPU rendering > On screen as bars (or `adb shell dumpsys gfxinfo <package> framestats`).
2. Run these flows and read the janky-frame percentage that `adb shell dumpsys gfxinfo <package> reset`, the flow, then
   `adb shell dumpsys gfxinfo <package>` print ("Janky frames"):
   - sign in, then Home (screen transition 200 ms)
   - open and close the avatar menu and the phone More sheet (sheet 250 ms)
   - open a date picker sheet and a combobox sheet
   - scroll the Reports list and the Staff list (50+ rows)
   - scroll the treasurer cash book sideways (gallery build)
   - turn Lite look on and off in Profile and repeat
3. Pass mark: under 10% janky frames and no frame over 700 ms. Note the phone model, Android version and RAM.
4. For a deeper look use Android Studio Profiler (CPU and GPU) or `adb shell dumpsys gfxinfo`; for the JS thread use the
   React Native "Perf Monitor" from the dev menu (shake the phone, Show Perf Monitor) in a profiling build (UI FPS and JS FPS).
5. Also toggle Settings > Accessibility > Remove animations on, and confirm screens change without motion.
6. If an iPhone is available: Settings > Accessibility > Display > Reduce Transparency, and confirm the glass bars go solid.

### 4.4 Record
Report to the Lead: phone model, Android version, RAM, AAB and APK sizes, median cold-start `TotalTime`, janky-frame percent for
each flow, and any screen that stutters.
