# Реестр проверенных навыков (`skills/`)
Перед написанием кода в `tmp/run_task.php` сверься со списком — не пиши заново то, что уже есть:

- **Ядро и диагностика:** `_boot.php` (помощники `sk_run_processor`, `sk_log_manager`, `sk_element_save`), `siteInfo.php`, `readElements.php`, `inspectEvents.php`, `readManagerLog.php`, `enableFriendlyUrls.php`, `systemSettings.php`, `cacheClear.php`, `context.php`, `mediaSource.php`, `browser.php`, `search.php`, `errorLog.php`.
- **Сущности и права:** `modResource.php` (при отсутствии привязки TV уходит в `direct` + `setTVValue`), `modTemplate.php`, `modChunk.php` (пакетом `chunks`), `modSnippet.php`, `modPlugin.php` (точная синхронизация `events`), `modTemplateVar.php` (`templates:"*"`), `modUser.php`, `role.php`, `resourceGroup.php`.
- **Пакеты и провайдеры:** `modTransportProvider.php`, `modTransportPackage.php`, `modTransportPackageLocal.php`, `inspect_encrypted_package.php`, `test_package_decode.php`, `install_encrypted_package.php`, `cleanup_package_attempt.php`.
- **miniShop2:** `inspectMinishop2.php`, `msCategory.php`, `msProduct.php`, `msOrder.php`, `msProductImages.php`, `msProductPrice.php` (передает полный набор полей, чтобы не сбросить чекбоксы), `msOption.php`, `msProductLink.php`, `msDelivery.php`, `msPayment.php`, `msVendor.php`, `msField.php`, `msPre.php`, `msync.php`.
- **Компоненты (данные):** `formitForm.php` (`decrypt=1`), `migxConfig.php`, `ticket.php`, `phpthumbon.php`, `versionX.php`, `yandexMarketFeed.php`, `modalConsole.php`, `officeAuth.php`, `ajaxForm.php`, `jevix.php`.
