# 1.7.4

- Fixed: after an uninstall the plugin could not be installed again ("Duplicate column name"). Shops that are already stuck can install this version; existing bars and defaults are kept.
- Uninstalling without "keep data" now removes all bars, texts and plugin settings. Until now they stayed in the database.
- Fixed on Shopware 6.7.0: the color fields were missing on the defaults page and, for the countdown, on saved bars. The hint shown when no bar exists was missing too.

# 1.7.3

- Service and route definitions moved from XML to PHP, because Shopware 6.8 no longer loads XML configuration. Nothing changes in behaviour.
- The README lists the supported Shopware and PHP versions directly below the introduction.
- Tested with Shopware 6.7.17.0.

# 1.7.2

- Tested with Shopware 6.7.16.0.
- Added a changelog in English and German.

Earlier versions: see the [tags on GitHub](https://github.com/actualizer/ActInformationBar/tags).
