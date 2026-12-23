[← README](../README.md)

# Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| Elements show nothing on the website | API error, token missing/invalid, or video not found. Visitors never see error details. | Log into the backend (or use the Development context) and reload: the element then shows the reason. Check `var/log/` (classic mode: `typo3temp/var/log/`) for `VideoOptimizer` warnings. |
| Element shows "No VideoOptimizer API token configured." (to backend users) | No token in the extension configuration or `VO_API_TOKEN` | Set the token (see [Configuration](configuration.md)). |
| Content elements render nothing at all / no styling | The site set is not added to the site | Add **VideoOptimizer content elements** to the site's sets. |
| Library tiles or the video picker show a warning | The API was unreachable or rejected the token when the form loaded | Check the token and its `library:view` permission; the stored selection is kept. |
| Editors can open the module but can't upload or delete | Missing custom module options | Grant the VideoOptimizer options in the editor group (see [Permissions](configuration.md#permissions)). |
| Browser upload fails right at the start ("network error") or the progress never moves | The browser cannot reach the object storage: the backend CSP does not allow it (`storageOrigin` differs from the storage host of your platform), or a proxy/ad blocker blocks it | Check the browser console for a CSP or CORS message; set `storageOrigin` to the storage host (`cache:flush` afterwards) or use **Upload via server instead**. |
| Browser upload fails with "The storage did not return an ETag" | The storage's CORS settings do not expose the `ETag` header | Platform side: expose `ETag` in the bucket CORS configuration (the platform's storage does). |
| Upload via server fails for large files | PHP or web-server upload limits | Raise `upload_max_filesize` / `post_max_size` (and e.g. nginx `client_max_body_size`); the module accepts up to 5 GiB. |
| Webhook answers **503** | No `webhookSecret` configured | Set the secret. |
| Webhook answers **401** | Wrong secret, or the delivery is older than 5 minutes (clock skew) | Copy the secret again; check the server time. |
| Classic mode: *Upload Extension* reports "Extension videooptimizer is not available" | A TYPO3 14.3 Extension Manager issue: in an installation without any other extension in `typo3conf/ext/`, the uploaded extension is not found right after unpacking and the upload is rolled back | Unpack the ZIP into `typo3conf/ext/videooptimizer/` and activate the extension in **System → Extensions** (or `typo3/sysext/core/bin/typo3 extension:activate videooptimizer`). Uploads work once another local extension, e.g. your site package, exists. |
| A changed video shows up late | No webhook and no refresh command | Set up the webhook or `videooptimizer:cache:refresh`; or flush the caches. |
