# ModuleManager

A client for the CMS Made Simple Module Repository. Browse, install, upgrade, and manage modules directly from the CMSMS admin panel.

## Find and install a module

Open **Site Admin > Module Manager** with the **Modify Modules** permission.

1. Use **Featured** for recently updated modules, **Search** for keywords or **Available Modules** to browse alphabetically.
2. Open the module details and review compatibility and dependencies. The default listing hides modules incompatible with your CMSMS or PHP version.
3. Review the proposed dependencies before starting the installation. Check **Installed** for the result.
4. Use **Upgrades Available** to find newer versions of installed modules.

Changing preferences on the **Settings** tab also requires **Modify Site Preferences**.

## Features

- Featured modules tab with card layout
- Browse modules alphabetically
- Search the repository
- Upgrade available tab with one-click upgrades
- Installed modules management (install, upgrade, uninstall, export)
- Dependency resolution and batch install
- Module compatibility checking (CMSMS version, PHP version)
- Local file-based HTTP caching

## Requirements

- CMS Made Simple 2.2.3+
- PHP 7.4+

## Third-Party Services

This module connects to the following external services:

### CMSMS CDN (https://cdn.cmsmadesimple.org)

- **Purpose:** Serves module listings (letter caches, recent modules), module XML packages, version checks, and module icons.
- **Data sent:** Standard HTTP GET requests. No user data is transmitted.
- **Endpoints used:**
  - `repository/version.json`. connection/version check
  - `repository/cache/moduledetailsgetall_{letter}.json`. module browse by letter
  - `repository/cache/moduledetailsgetall_recent.json`. recently updated modules
  - `repository/cache/module_{filename}.json`. per-module download metadata
  - `modules/{name}/icon.png`. module icons

### CMSMS API (https://api.cmsmadesimple.org)

- **Purpose:** Handles exact module lookups, dependency resolution, search, help, and about content.
- **Data sent:** Module name, version, CMS version, and search terms.
- **Endpoint:** `ModuleRepository/request/v2/`

### CMSMS Events API (https://api.cmsmadesimple.org/v1/modules/)

- **Purpose:** Tracks module install, upgrade, and uninstall events for repository statistics.
- **Data sent:** Module name, event type (install/upgrade/uninstall), module version, CMS version.
- **Behaviour:** Fire-and-forget POST with 3-second timeout. Does not block module operations on failure.

## License

GPL v2 or later.
