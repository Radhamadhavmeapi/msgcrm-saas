# Screenshot specs

One JSON file per section (`<section>.json`), an array of shots. `node scripts/docs-screenshots.mjs [filter]`
logs in on the DEV app, runs the actions, draws the highlight, masks phone numbers/emails and writes
`public/docs-img/<file>` as WebP.

```json
{
  "file": "getting-started/numbers-connect.webp",
  "as": "demo",              // demo (workspace owner) | admin (super admin) | reseller | guest (logged out)
  "viewport": "desktop",     // desktop (1280x800) | mobile (390x844)
  "path": "/numbers",
  "actions": [                // optional, run in order before the shot
    {"click": {"role": "button", "name": "Connect number"}},
    {"fill": {"label": "Name"}, "value": "Shop counter"},
    {"press": "Escape"},
    {"click": {"text": "Select"}, "dispatch": true},   // click an element covered by another pane
    {"confirmPassword": true},                         // fill the password-confirm page if it shows
    {"wait": 800},
    {"scroll": {"text": "Business hours"}}
  ],
  "highlight": {"role": "button", "name": "Connect number"},   // optional; or a list of locators
  "clip": {"css": "[role=dialog]"},   // optional: screenshot only this element (with padding)
  "full": false,                      // optional: full page
  "notificationPrompt": true,         // optional: show Live Chat's "Turn on notifications" card
  "sidebar": "collapsed",             // optional: app menu collapsed (wide pages such as Live Chat)
  "note": "What the picture must show (for the person fixing the spec)"
}
```

Locators (pick the most robust): `{"role": "button", "name": "Save"}` (role + accessible name, from the
visible label), `{"text": "Business hours"}`, `{"label": "Phone"}` (form field label), `{"placeholder": "Search"}`,
`{"testid": "x"}` (data-test attribute), `{"css": "..."}`. Add `"exact": true` when needed, `"nth": 0` for the first of many.
Never click anything that sends a message, starts a campaign, pays, deletes or logs out.
