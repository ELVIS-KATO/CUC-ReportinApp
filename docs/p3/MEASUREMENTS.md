# Phase 3 measurements (L24, stage 5)

Measured 2026-12-24 on a Windows 11 development machine, branch p3/design-system, Expo SDK 58 web export, production
mode (minified). No Android phone was available: section 4 is the procedure for the owner to run.

## 1. Web production bundle

Command (in `app/`): `EXPO_PUBLIC_GALLERY=1 npx expo export --platform web --clear`. The flag is only read at run time
(`galleryAllowed()`); nothing in the bundler leaves out `app/(app)/gallery`, so `features/gallery` and `features/treasury`
(about 2,000 lines) ship in every production web and native bundle, with or without the flag. They are route chunks, loaded
only when opened. Excluding them from production builds is a proposal to the Lead (L31 says the gallery is for the IT admin). Sizes are bytes of the files in `dist/`; gzip is `zlib.gzipSync` default level (a server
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

Method: `app/scripts/measure-startup.cjs` (Playwright, Chromium), mocked API (route interception, instant answers), the
production export served by a local static server (`npx serve -s dist`, no cache headers set), 390x844 viewport, signed in,
user is a district pastor. Commands (in `app/`): `EXPO_PUBLIC_GALLERY=1 npx expo export --platform web --clear`, then
`npx serve -s dist -l <free port>`, then `node scripts/measure-startup.cjs http://127.0.0.1:<port>`. The clock starts at navigation
commit and stops when "Welcome, <name>" is visible. Six runs per profile, median reported. Cold = empty cache; warm = second
visit in the same browser context.

Target (L24): screen change under 300 ms and a usable start on a cheap phone; the AGENT_PROMPT start-up target is about 3 s.

Re-measured 2026-12-24 after the review fixes:

| Profile | First contentful paint | DOMContentLoaded | Home visible (median) | Against about 3 s |
|---|---|---|---|---|
| No throttling (local) | 916 ms | 299 ms | 974 ms | pass |
| CPU 4x slower, 1.6 Mbps, 150 ms latency, cold | 10,760 ms | 4,483 ms | 11,352 ms | FAIL (about 3.8x over) |
| Same, warm (second visit) | 8,560 ms | 3,677 ms | 8,902 ms | FAIL (about 3x over) |

Reading: the throttled profile misses the target, cold and warm. Warm is only about 2.5 s better because this test server sends no
long cache headers and the 4x CPU slowdown dominates parsing 2.4 MB of JS. This is a web figure under a harsh profile, not the
phone result (section 4 is that). Proposals to the Lead: long cache headers for `_expo/static` on the host, trimming unused
font files, and a leaner first-paint bundle. The API round trips (me, config, translations) are instant in this test, so real
start-up adds three requests.

## 3. Size of a sent report

What the app sends: the autosave `PUT submissions/{id}` carries `{ answers, na_flags, changed_paths, base_version }`
(`SaveInput` in `app/src/features/forms/api.ts`). **`answers` is the whole document on every autosave**, not only the changed
values (the screen calls `save.mutate({ id, answers: current, ... })` after a 1.5 s debounce); `changed_paths` is extra. The final
`POST submissions/{id}/submit` carries only `{ acknowledged_warnings, warning_notes }` (47 bytes when empty). Each response also
returns the saved submission, which was not measured.

So the figures below are the size of **every** autosave, not just the largest one. Data used while filling is autosaves times that
size: for example 60 autosaves of a 40-church `church_monthly` (the document grows as it is filled, so about half of the full
size on average) is roughly 60 x 9 KB = 0.5 MB sent, before the responses; at the full size it would be about 1 MB. The 50 KB
per-report figure in L24 is the size of one body, not what a pastor uses on mobile data over a filling session. This session total
is an estimate; it was not measured on a real fill. Proposal (needs the backend engineer and `API_CONTRACT.md`): let the save
send only the changed values, or measure real fill sessions first.

Reproduce the body sizes: `node scripts/measure-report-size.cjs` (in `app/`).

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
   production profile; `eas.json` does not exist yet and step 1 creates it). Download the `.aab`. Its size is the file size. The
   download the user sees is per device: `bundletool build-apks --bundle=app.aab --output=app.apks` (no universal mode), then
   `bundletool get-size total --apks=app.apks --device-spec=<spec of the test phone>` (`bundletool get-device-spec` makes the
   spec), or read "Download size" for that device in Play Console. Target (L24): 30 MB or less.
3. For a quick installable test build: `npx eas-cli build --platform android --profile preview` (set `"buildType": "apk"` in
   the profile), then `adb install app.apk`. APK size: `ls -l app.apk` (or `dir app.apk`).
4. Record the AAB size, the per-device download size from step 2, the APK size and the installed size (Settings > Apps > CUC Reporting > Storage).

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
3. Pass mark (L24: 60 fps scrolling, screen changes under 300 ms): janky frames close to 0 % while scrolling, and no
   transition frame, nor a whole screen change, over 300 ms. Note the phone model, Android version and RAM.
4. For a deeper look use Android Studio Profiler (CPU and GPU) or `adb shell dumpsys gfxinfo`; for the JS thread use the
   React Native "Perf Monitor" from the dev menu (shake the phone, Show Perf Monitor) in a profiling build (UI FPS and JS FPS).
5. Also toggle Settings > Accessibility > Remove animations on, and confirm screens change without motion.
6. If an iPhone is available: Settings > Accessibility > Display > Reduce Transparency, and confirm the glass bars go solid.

### 4.4 Record
Report to the Lead: phone model, Android version, RAM, AAB and APK sizes, median cold-start `TotalTime`, janky-frame percent for
each flow, and any screen that stutters.
