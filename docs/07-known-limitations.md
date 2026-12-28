# Folders4Gravity Compatibility And Known Limitations

Folders4Gravity works only in the WordPress admin. It changes nothing on the pages your visitors see, so page caches, CDNs, themes, and page builders have no effect on it.

## Requirements

- WordPress 6.5 or newer
- PHP 8.0 or newer
- Gravity Forms

## GravityView

View Folders appear only while GravityView is active. Form Folders work without it.

## Gravity Perks And Other Add-Ons

- The **Live Preview** link needs Gravity Perks Live Preview or Gravity Forms Dev Tools. Without them you get the normal **Preview** link.
- The **Import Entries** link needs GravityView Importer.

## Multisite

Each site has its own folders. Folders are not shared between sites.

If the plugin is active for the whole network, only a network administrator can uninstall it. That deletes the folders of one site and turns the plugin off on all sites. See the [FAQ](06-frequently-asked-questions.md).

## Limits

- A form or View can be in one folder only. Remove it from its folder before you add it to another one.
- Only an empty folder can be deleted. Move or remove its items first.
- Everyone who may edit forms sees the same folders. There are no private folders.

## Related

- [Frequently Asked Questions](06-frequently-asked-questions.md)
- [Folder Management](03-folder-management.md)
- [Requirements by plugin](https://brightleafdigital.io/docs/go/gravityops/requirements)
