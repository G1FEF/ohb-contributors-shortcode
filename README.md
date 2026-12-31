# OHB Contributors Shortcode

Display GitHub contributors from one or more public repositories on a WordPress page. The plugin combines contribution counts by GitHub username and lists the highest totals first.

## Installation

Requires WordPress 7.1 or later and PHP 8.0 or later.

1. Open the [latest release](https://github.com/G1FEF/ohb-contributors-shortcode/releases/latest). Under **Assets**, download the ZIP whose name starts with `contributors-shortcode-`. Leave it zipped.
2. In WordPress, go to **Plugins → Add New Plugin → Upload Plugin**.
3. Choose the ZIP, select **Install Now**, then **Activate Plugin**.

## Updates from GitHub

If you installed a version earlier than 1.3.0, upload the latest release ZIP once and choose **Replace current with uploaded**. Keep the plugin active so it can check GitHub during WordPress update checks.

Go to **Dashboard → Updates → Check again** to request a fresh check. When a newer stable release is available, select **Update now** under **Plugins → Installed Plugins**. To let WordPress install future releases automatically, select **Enable auto-updates** for this plugin.

No GitHub token is required. The server needs outbound HTTPS access to the GitHub API and release downloads. Only the versioned WordPress ZIP attached to a stable release is eligible.

## Create a shortcode

Open **Contributor Shortcodes** in the WordPress dashboard. Under **Add Shortcode**, enter the following example settings.

| Field | Example |
| --- | --- |
| Shortcode | `ohb_contributors` (without brackets) |
| Display Title | OHB plugin contributors |

In **Repository API URLs**, paste one GitHub contributors endpoint per line. This example combines the three OHB plugins.

```text
https://api.github.com/repos/G1FEF/ohb-compatibility-matrix/contributors
https://api.github.com/repos/G1FEF/ohb-contributors-shortcode/contributors
https://api.github.com/repos/G1FEF/ohb-get-hamclock-manual/contributors
```

Select **Add Shortcode** to save. For your own projects, replace the owner and repository names in the URLs. Each URL returns one page of results. The plugin does not fetch additional pages automatically.

## Display the contributors

Add a **Shortcode** block to a page or post, paste the saved name in brackets and publish.

```text
[ohb_contributors]
```

The shortcode name comes from your settings. You can create more shortcodes for different groups of repositories.

## Refresh the list

The plugin caches each shortcode’s results for 30 minutes. To refresh all saved lists immediately, open **Contributor Shortcodes → Saved Shortcodes** and select **Re-Sync**.

## Publishing a release

Update the version in `contributors-shortcode.php` (including the stylesheet version) and the stable tag in `README.txt`. Commit and push the changes to `main`. From that commit, push a new version tag, replacing `vX.Y.Z` with the version you just prepared.

```sh
git tag -a vX.Y.Z -m "Release vX.Y.Z"
git push origin vX.Y.Z
```

The [release workflow](https://github.com/G1FEF/ohb-contributors-shortcode/actions/workflows/release.yml) checks the tag against the plugin header, packages the tagged files under `contributors-shortcode/` and publishes a GitHub release with `contributors-shortcode-X.Y.Z.zip` attached. A version mismatch stops publication.
