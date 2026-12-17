> 依据项目源码整理（代码级事实）。未实现/规划中的方案不写入。

# 03 · 路由与 REST API 参考

本文整理 Snipe-IT 的 Web 路由、REST API 路由、响应规范、认证与分页约定。所有 URI、`controller@method`、路由名、middleware、breadcrumb 均取自 `routes/` 实际文件与 `app/Http/Controllers/`、`app/Http/Transformers/`。

> 路由来源：`routes/web.php` + `routes/web/*.php`（按实体拆分）+ `routes/api.php` + `routes/scim.php`。Web 与 API 是两套并列控制器树（`app/Http/Controllers/` 与 `app/Http/Controllers/Api/`）。

---

## 一、路由加载与全局中间件

### 1.1 Middleware 组与别名（`app/Http/Kernel.php`）

| 名称 | 组成 / 类 | 说明 |
| :--- | :--- | :--- |
| `web`（组） | `EncryptCookies`、`AddQueuedCookiesToResponse`、`VerifyCsrfToken`、`CheckLocale`、`CheckUserIsActivated`、`CheckForTwoFactor`、`IssueFreshApiTokenIfTwoFactorComplete`、`CheckColorSettings`、`AuthenticateSession`、`SubstituteBindings`、`PureAppUserWebAccess` | UI 默认组（含纯 App 用户 Web 禁入，见 [04](./04-认证授权与权限体系.md)） |
| `api`（组） | `auth:oidc,api`、`CheckUserIsActivated`、`EnforceApiTwoFactorEnrollment`、`EnforceApiUserAgent`、`CheckLocale`、`LogAuthedUserHeader`、`SetPaginationDefaults`、`SubstituteBindings` | REST API 默认组；`auth:oidc,api` 表示优先 OIDC Guard，回退 Passport `api` Guard |
| `auth`（别名） | `Illuminate\Auth\Middleware\Authenticate` | 登录会话校验 |
| `authorize`（别名） | `App\Http\Middleware\CheckPermissions` | 参数即 Gate 能力名，如 `authorize:superuser` |
| `api-throttle`（别名） | `App\Http\Middleware\SetAPIResponseHeaders`（继承 `ThrottleRequests`） | API 限流 + 输出 `X-RateLimit-*` 头 |
| `throttle`（别名） | `ThrottleRequests` | 通用限流 |

- 全局中间件含 `CheckForSetup`（未安装时跳 `/setup`）、`SecurityHeaders`、`PreventBackHistory`、`NoSessionStore`、`CheckForDebug` 等。
- API 路由组：`Route::group(['prefix' => 'v1', 'middleware' => ['api', 'api-throttle:api']], ...)`（`routes/api.php`）。

### 1.2 分页与偏移（`app/Http/Middleware/SetPaginationDefaults.php`）

在每个 `api` 请求上绑定容器实例：

```php
$limit = config('app.max_results');
$intLimit = intval($request->input('limit'));
if (abs($intLimit) > 0 && $intLimit <= config('app.max_results')) {
    $limit = abs($intLimit);
}
app()->instance('api_limit_value', $limit);          // 每页条数
// page 参数优先（无 offset 时）： offset = (page-1) * limit
app()->instance('api_offset_value', $offset ?? ...);
app()->instance('api_current_page', $page);
```

- 列表端点读取 `app('api_limit_value')` / `app('api_offset_value')` / `app('api_current_page')`。
- `Asset::scopeApplyOffsetAndLimit()`（见 [数据模型](./02-数据模型与数据库约定.md)）在查询上执行 `skip/take`。

---

## 二、Web 路由分模块表

> Web 路由均带 `web` 全局中间件；下表"中间件"仅列路由显式声明的额外项（多数为 `auth`）。GET 路由多带 `->breadcrumbs(...)`（tabuna/breadcrumbs），仅列经典路由名/父链。

### 2.1 Assets / Hardware（`routes/web/hardware.php`）

| 方法 | URI | controller@method | 路由名 | 中间件 | Breadcrumb（父链） |
| :--- | :--- | :--- | :--- | :--- | :--- |
| GET/POST/PUT/PATCH/DELETE | `hardware`、`hardware/create`、`hardware/{asset}`、`hardware/{asset}/edit` | `Assets\AssetsController@index/create/show/edit/update/destroy` | `hardware.*` | `auth`，`->withTrashed()` | `hardware.index` 等 |
| GET | `hardware/bulkaudit` | `AssetsController@quickScan` | `assets.bulkaudit` | `auth` | hardware.index |
| GET | `hardware/quickscancheckin` | `AssetsController@quickScanCheckin` | `hardware/quickscancheckin` | `auth` | hardware.index |
| GET | `hardware/audit/due` | `AssetsController@dueForAudit` | `assets.audit.due` | `auth` | hardware.index |
| GET | `hardware/checkins/due` | `AssetsController@dueForCheckin` | `assets.checkins.due` | `auth` | hardware.index |
| GET/POST | `hardware/{asset}/audit` | `AssetsController@audit` / `auditStore` | `asset.audit.create` / `asset.audit.store` | `auth` | hardware.show |
| POST | `hardware/{asset}/forcecheckin` | `AssetCheckinController@forceCheckin` | `asset.checkin.force` | `auth` | — |
| GET | `hardware/bytag/{any?}` | `AssetsController@getAssetByTag` | `findbytag/hardware` | `auth` | — |
| GET | `hardware/byserial/{any?}` | `AssetsController@getAssetBySerial` | `findbyserial/hardware` | `auth` | — |
| GET | `hardware/{asset}/clone` | `AssetsController@getClone` | `clone/hardware` | `auth`，`withTrashed` | — |
| GET | `hardware/{assetId}/label` | `AssetsController@getLabel` | `label/hardware` | `auth` | — |
| GET/POST | `hardware/{asset}/checkout` | `AssetCheckoutController@create/store` | `hardware.checkout.create/store` | `auth` | hardware.show |
| GET/POST | `hardware/{asset}/checkin/{backto?}` | `AssetCheckinController@create/store` | `hardware.checkin.create/store` | `auth`，`withTrashed` | hardware.show |
| GET | `hardware/{asset}/barcode` | `AssetsController@getBarCode` | `barcode/hardware` | `auth`，`withTrashed` | — |
| POST | `hardware/{asset}/restore` | `AssetsController@getRestore` | `restore/hardware` | `auth`，`withTrashed` | — |
| POST | `hardware/bulkedit` / `bulkdelete` / `bulkrestore` / `bulksave` | `BulkAssetsController@edit/destroy/restore/update` | `hardware.bulkedit.show` / `hardware.bulkdelete.store` / `hardware/bulkrestore` / `hardware/bulksave` | `auth` | hardware.index |
| GET/POST | `hardware/bulkcheckout` / `bulkcheckin` / `bulk-audit` | `BulkAssetsController@showCheckout/storeCheckout/showCheckin/storeCheckin/showAudit/storeAudit` | `hardware.bulkcheckout.*` / `hardware.bulkcheckin.*` / `hardware.bulk-audit.*` | `auth` | hardware.index |
| GET | `hardware/requested` | 301 → `/requests` | — | — | 重定向 |
| GET | `ht/{any?}` | `AssetsController@getAssetByTag` | `ht/assetTag` | `auth` | — |

### 2.2 Maintenances（同文件）

| 方法 | URI | controller@method | 路由名 | 中间件 |
| :--- | :--- | :--- | :--- | :--- |
| GET | `maintenances` / `maintenances/create` / `maintenances/{maintenance}` / `maintenances/{maintenance}/edit` | `MaintenancesController@index/create/show/edit` | `maintenances.index/create/show/edit` | `auth` |
| POST/PUT/PATCH/DELETE | `maintenances` / `maintenances/{maintenance}` | `MaintenancesController@store/update/destroy` | `maintenances.store/update/destroy` | `auth` |
| POST | `maintenances/{maintenance}/complete` | `MaintenancesController@complete` | `maintenances.complete` | `auth` |
| POST | `maintenances/bulk` | `BulkMaintenancesController@store` | `maintenances.bulk` | `auth` |

### 2.3 Licenses（`routes/web/licenses.php`）

| 方法 | URI | controller@method | 路由名 | 中间件 |
| :--- | :--- | :--- | :--- | :--- |
| GET/POST/… | `licenses`、`licenses/create`、`licenses/{license}`、`licenses/{license}/edit` | `Licenses\LicensesController@index/create/show/edit/update/destroy` | `licenses.*` | `auth` |
| GET | `licenses/{licenseId}/clone` | `Licenses\LicensesController@getClone` | `clone/license` | `auth` |
| GET | `licenses/{license}/checkout/{seatId?}` | `Licenses\LicenseCheckoutController@create` | `licenses.checkout` | `auth` |
| POST | `licenses/{licenseId}/checkout/{seatId?}` | `Licenses\LicenseCheckoutController@store` | `licenses.checkout.save` | `auth` |
| GET | `licenses/{licenseSeat}/checkin/{backto?}` | `Licenses\LicenseCheckinController@create` | `licenses.checkin` | `auth` |
| POST | `licenses/{licenseId}/checkin/{backto?}` | `Licenses\LicenseCheckinController@store` | `licenses.checkin.save` | `auth` |
| POST | `licenses/{licenseId}/bulkcheckout` / `bulkcheckin` / `bulkcheckin/selected` | `LicenseCheckoutController@bulkCheckout` / `LicenseCheckinController@bulkCheckin/bulkCheckinSelected` | `licenses.bulkcheckout` / `licenses.bulkcheckin` / `licenses.bulkcheckin.selected` | `auth` |
| GET/POST | `licenses/{license}/fulfill-requests` | `LicenseCheckoutController@bulkFulfillCreate/bulkFulfillStore` | `licenses.fulfill-requests.create/store` | `auth` |
| GET | `licenses/export` | `LicensesController@getExportLicensesCsv` | `licenses.export` | `auth` |
| POST | `licenses/bulk/delete` | `Licenses\BulkLicensesController@destroy` | `licenses.bulk.delete` | `auth` |

### 2.4 Accessories（`routes/web/accessories.php`）

| 方法 | URI | controller@method | 路由名 | 中间件 |
| :--- | :--- | :--- | :--- | :--- |
| GET/POST/… | `accessories` 资源 | `Accessories\AccessoriesController@*` | `accessories.*` | `auth` |
| GET/POST | `accessories/{accessory}/checkout` | `AccessoryCheckoutController@create/store` | `accessories.checkout.show/store` | `auth` |
| GET/POST | `accessories/{accessoryID}/checkin/{backto?}` | `AccessoryCheckinController@create/store` | `accessories.checkin.show/store` | `auth` |
| GET/POST | `accessories/{accessory}/clone` | `AccessoriesController@getClone/postCreate` | `clone/accessories` | `auth` |
| POST | `accessories/{accessory}/adjust-quantity` | `AccessoriesController@adjustQuantity` | `accessories.adjust-quantity` | `auth` |
| GET/POST | `accessories/{accessory}/fulfill-requests` | `AccessoryCheckoutController@bulkFulfillCreate/bulkFulfillStore` | `accessories.fulfill-requests.create/store` | `auth` |
| POST | `accessories/bulk/delete` | `BulkAccessoriesController@destroy` | `accessories.bulk.delete` | `auth` |

### 2.5 Consumables（`routes/web/consumables.php`）

| 方法 | URI | controller@method | 路由名 |
| :--- | :--- | :--- | :--- |
| GET/POST/… | `consumables` 资源 | `Consumables\ConsumablesController@*` | `consumables.*` |
| GET/POST | `consumables/{consumablesID}/checkout` | `ConsumableCheckoutController@create/store` | `consumables.checkout.show/store` |
| GET | `consumables/{consumable}/clone` | `ConsumablesController@clone` | `consumables.clone.create` |
| POST | `consumables/{consumable}/adjust-quantity` | `ConsumablesController@adjustQuantity` | `consumables.adjust-quantity` |
| GET/POST | `consumables/{consumable}/fulfill-requests` | `ConsumableCheckoutController@bulkFulfillCreate/bulkFulfillStore` | `consumables.fulfill-requests.create/store` |

### 2.6 Components（`routes/web/components.php`）

| 方法 | URI | controller@method | 路由名 |
| :--- | :--- | :--- | :--- |
| GET/POST/… | `components` 资源（`parameters: component => component_id`） | `Components\ComponentsController@*` | `components.*` |
| GET/POST | `components/{componentID}/checkout` | `ComponentCheckoutController@create/store` | `components.checkout.show/store` |
| GET/POST | `components/{componentID}/checkin/{backto?}` | `ComponentCheckinController@create/store` | `components.checkin.show/store` |
| GET | `components/{component}/clone` | `ComponentsController@getClone` | `components.clone.create` |
| POST | `components/{component}/adjust-quantity` | `ComponentsController@adjustQuantity` | `components.adjust-quantity` |
| GET/POST | `components/{component}/fulfill-requests` | `ComponentCheckoutController@bulkFulfillCreate/bulkFulfillStore` | `components.fulfill-requests.create/store` |

### 2.7 Kits（`routes/web/kits.php`）

| 方法 | URI | controller@method | 路由名 |
| :--- | :--- | :--- | :--- |
| GET/POST/… | `kits` 资源 | `Kits\PredefinedKitsController@*` | `kits.*` |
| PUT/PATCH/DELETE | `kits/{kit}/licenses[/{license_id}]` | `PredefinedKitsController@storeLicense/updateLicense/detachLicense` | `kits.licenses.store/update/detach` |
| GET | `kits/{kit}/licenses/{license_id}/edit` | `PredefinedKitsController@editLicense` | `kits.licenses.edit` |
| PUT/PATCH/DELETE | `kits/{kit}/models[/{model_id}]` | `PredefinedKitsController@updateModel/detachModel` | `kits.models.update/detach` |
| GET | `kits/{kit}/models/{model_id}/edit` | `PredefinedKitsController@editModel` | `kits.models.edit` |
| PUT/PATCH/DELETE | `kits/{kit}/consumables[/{consumable_id}]` | `PredefinedKitsController@updateConsumable/detachConsumable` | `kits.consumables.update/detach` |
| PUT/PATCH/DELETE | `kits/{kit}/accessories[/{accessory_id}]` | `PredefinedKitsController@updateAccessory/detachAccessory` | `kits.accessories.update/detach` |
| GET/POST | `kits/{kit}/checkout` | `Kits\CheckoutKitController@showCheckout/store` | `kits.checkout.show/store` |

> 组内 `where` 约束 `kit/license_id/model_id/consumable_id/accessory_id` 均为 `[0-9]+`。

### 2.8 Users（`routes/web/users.php`）

| 方法 | URI | controller@method | 路由名 | 中间件 |
| :--- | :--- | :--- | :--- | :--- |
| GET/POST/… | `users` 资源（`->withTrashed()`） | `Users\UsersController@*` | `users.*` | `auth` |
| GET/POST | `users/ldap` | `Users\LDAPImportController@create/store` | `ldap/user` | `auth` |
| GET | `users/export` | `UsersController@getExportUserCsv` | `users.export` | `auth` |
| GET/POST | `users/{user}/clone` | `UsersController@getClone/postCreate` | `users.clone.show/store` | `auth` |
| POST | `users/{user}/restore` | `UsersController@getRestore` | `users.restore.store` | `auth` |
| POST | `users/{userId}/password` | `UsersController@sendPasswordReset` | `users.password` | `auth` |
| GET | `users/{userId}/print` | `UsersController@printInventory` | `users.print` | `auth` |
| POST | `users/{userId}/email` | `UsersController@emailAssetList` | `users.email` | `auth` |
| POST | `users/{user}/acceptance-reminder` | `UsersController@resendAcceptanceReminder` | `users.acceptance_reminder` | `auth` |
| POST | `users/{user}/impersonate`、`users/impersonate/stop` | `Users\ImpersonateController@start/stop` | `users.impersonate.start/stop` | `auth` |
| POST | `users/{user}/two-factor-reset` | `UsersController@twoFactorReset` | `users.two_factor_reset` | `auth` |
| POST | `users/bulkedit` / `merge` / `bulksave` / `bulkeditsave` | `Users\BulkUsersController@edit/merge/destroy/update` | `users/bulkedit` / `users.merge.save` / `users/bulksave` / `users/bulkeditsave` | `auth` |
| GET/POST | `users/{user}/transfer` | `Users\UserItemTransferController@show/store` | `users.transfer.show/store` | `auth` |

### 2.9 Models（`routes/web/models.php`）

| 方法 | URI | controller@method | 路由名 |
| :--- | :--- | :--- | :--- |
| GET/POST/… | `models` 资源（`->withTrashed()`） | `AssetModelsController@*` | `models.*` |
| GET/POST | `models/{model}/clone` | `AssetModelsController@getClone/postCreate` | `models.clone.create/store` |
| GET | `models/{model}/view` | `AssetModelsController@show` | `view/model`（legacy） |
| POST | `models/{modelID}/restore` | `AssetModelsController@getRestore` | `models.restore.store` |
| GET | `models/{modelId}/custom_fields` | `AssetModelsController@getCustomFields` | `custom_fields/model` |
| POST | `models/bulkedit` / `bulksave` / `bulkdelete` / `merge` | `BulkAssetModelsController@edit/update/destroy/merge` | `models.bulkedit.index/store`、`models.bulkdelete.store`、`models.merge.save` |
| GET/POST | `models/{model}/fulfill-requests` | `AssetModelsController@bulkFulfillRequests/bulkFulfillStoreRequests` | `models.fulfill-requests.create/store` |

### 2.10 目录类实体（`routes/web.php`）

| 实体 | URI | controller | 路由名 | 中间件 |
| :--- | :--- | :--- | :--- | :--- |
| Companies | `companies` 资源（`parameters: company => company_id`） | `CompaniesController` | `companies.*` | `auth` |
| Companies 批量 | `companies/bulk/delete` (POST) | `BulkCompaniesController@destroy` | `companies.bulk.delete` | `auth` |
| Categories | `categories` 资源（`parameters: category => category_id`） | `CategoriesController` | `categories.*` | `auth` |
| Categories 批量 | `categories/bulk/delete`、`categories/bulk/edit`、`categories/bulk/save` | `BulkCategoriesController@destroy/edit/update` | `categories.bulk.delete/edit/save` | `auth` |
| Manufacturers | `manufacturers` 资源；`manufacturers/{id}/restore`、`manufacturers/seed` | `ManufacturersController@*` / `restore` / `seed` | `manufacturers.*`、`restore/manufacturer`、`manufacturers.seed` | `auth` |
| Suppliers | `suppliers` 资源 | `SuppliersController` | `suppliers.*` | `auth` |
| Depreciations | `depreciations` 资源 | `DepreciationsController` | `depreciations.*` | `auth` |
| Statuslabels | `statuslabels` 资源 | `StatuslabelsController` | `statuslabels.*` | `auth` |
| Departments | `departments` 资源 | `DepartmentsController` | `departments.*` | `auth` |
| Maintenance Types | `maintenance-types`（手写展开） | `MaintenanceTypesController` | `maintenance-types.index/create/store/show/edit/update/destroy` | `auth` |
| Groups | `admin/groups` 资源 | `GroupsController` | `groups.*` | `auth`、`authorize:superuser` |

> 因要逐路由挂 breadcrumb，`maintenance-types` 从 `Route::resource` 展开为显式 GET/POST/PUT/PATCH/DELETE（见 `routes/web.php` 注释），路由名与 `Route::resource` 生成的保持一致。

### 2.11 Custom Fields / Fieldsets（`routes/web/fields.php`）

| 方法 | URI | controller@method | 路由名 | 中间件 |
| :--- | :--- | :--- | :--- | :--- |
| GET | `fields` | `CustomFieldsController@index` | `fields.index` | `auth` |
| DELETE | `fields/{field}` | `CustomFieldsController@destroy` | `fields.destroy` | `auth` |
| GET | `fields/create`、`fields/{field}/edit` | `Livewire\CustomFieldEditor`（全页 Livewire 路由） | `fields.create` / `fields.edit` | `auth` |
| POST | `fields/required/{fieldset_id}/{field_id}`、`fields/optional/...` | `CustomFieldsetsController@makeFieldRequired/makeFieldOptional` | `fields.required/optional` | `auth` |
| POST | `fields/{field_id}/fieldset/{fieldset_id}/disassociate` | `CustomFieldsController@deleteFieldFromFieldset` | `fields.disassociate` | `auth` |
| POST | `fields/fieldsets/{id}/associate` | `CustomFieldsetsController@associate` | `fieldsets.associate` | `auth` |
| GET/POST/… | `fields/fieldsets` 资源（`except: show,view`） | `CustomFieldsetsController@*` | `fieldsets.*` | `auth` |
| GET | `fields/fieldsets/{fieldset}/edit`、`fields/fieldsets/{fieldset}` | `CustomFieldsetsController@show` | `fieldsets.edit.show`、`fieldsets.show` | `auth` |

### 2.12 Locations（`routes/web/locations.php`）

| 方法 | URI | controller@method | 路由名 |
| :--- | :--- | :--- | :--- |
| GET/POST/… | `locations` 资源（`->withTrashed()`） | `LocationsController@*` | `locations.*` |
| POST | `locations/bulkdelete` / `bulkedit` / `bulkeditsave` | `BulkLocationsController@edit/destroy/update` | `locations.bulkdelete.show` / `locations.bulkdelete.store` / `locations.bulkedit.store` |
| POST | `locations/{location}/restore` | `LocationsController@postRestore` | `locations.restore` |
| GET | `locations/{locationId}/clone` | `LocationsController@getClone` | `clone/location` |
| GET | `locations/{locationId}/printassigned`、`printallassigned` | `LocationsController@print_assigned/print_all_assigned` | `locations.print_assigned` / `locations.print_all_assigned` |

### 2.13 Reports（`routes/web.php`，`prefix: reports`，`auth`）

| 方法 | URI | controller@method | 路由名 |
| :--- | :--- | :--- | :--- |
| GET | `reports/` | `ReportsController@index` | `reports.index` |
| GET | `reports/audit` | `ReportsController@audit` | `reports.audit` |
| GET | `reports/depreciation`、`reports/export/depreciation` | `ReportsController@getDeprecationReport/exportDeprecationReport` | `reports/depreciation`、`reports/export/depreciation` |
| GET | `reports/maintenances`、`reports/export/maintenances` | `ReportsController@getMaintenancesReport/exportMaintenancesReport` | `ui.reports.maintenances`、`reports/export/maintenances` |
| GET | `reports/licenses`、`reports/export/licenses` | `ReportsController@getLicenseReport/exportLicenseReport` | `reports/licenses`、`reports/export/licenses` |
| GET | `reports/accessories`、`reports/export/accessories` | `ReportsController@getAccessoryReport/exportAccessoryReport` | `reports/accessories`、`reports/export/accessories` |
| GET/POST | `reports/custom` | `ReportsController@getCustomReport/postCustom` | `reports/custom`、`reports.post-custom` |
| GET/POST | `reports/custom/component`、`reports/custom/consumable` | `CustomComponentReportController@show/run`、`CustomConsumableReportController@show/run` | `reports.custom.component(.run)`、`reports.custom.consumable(.run)` |
| POST/PUT/DELETE | `reports/templates[/{reportTemplate}]` | `ReportTemplatesController@store/update/destroy` | `report-templates.store/update/destroy` |
| GET | `reports/templates/{reportTemplate}[/edit]` | `ReportTemplatesController@show/edit` | `report-templates.show/edit` |
| GET/POST | `reports/activity` | `ReportsController@getActivityReport/postActivityReport` | `reports.activity`、`reports.activity.post` |
| GET/POST | `reports/unaccepted_assets/{deleted?}` | `ReportsController@getAssetAcceptanceReport/postAssetAcceptanceReport` | `reports/unaccepted_assets`、`reports/export/unaccepted_assets` |
| POST | `reports/unaccepted_assets/sent_reminder` | `ReportsController@sentAssetAcceptanceReminder` | `reports/unaccepted_assets_sent_reminder` |
| DELETE | `reports/unaccepted_assets/{acceptanceId}/delete` | `ReportsController@deleteAssetAcceptance` | `reports/unaccepted_assets_delete` |

### 2.14 Imports（`routes/web.php`）

| 方法 | URI | controller@method | 路由名 | 中间件 |
| :--- | :--- | :--- | :--- | :--- |
| GET | `import/download/{import}` | `UploadedFilesController@downloadImport` | `imports.download` | `auth` |
| GET | `import/` | `Livewire\Importer`（全页 Livewire 路由） | `imports.index` | `auth` |

### 2.15 Settings / Admin（`routes/web.php`，`prefix: admin`，`middleware: ['auth','authorize:superuser']`）

覆盖：`settings.general.index/save`、`settings.branding.*`、`settings.security.*`、`settings.localization.*`、`settings.alerts.*`、`settings.integrations.*`、`settings.adapters.*`（含 `create/save/sync/push/refresh_groups/refresh_custom_fields/clone/destroy`）、`settings.asset_tags.*`、`settings.labels.*`、`settings.ldap.*`（含 `settings.ldap.wizard`）、`settings.phpinfo.index`、`settings.oauth.*`（含 `tokens.revoke/unrevoke`、`clients.revoke/unrevoke`、`request_filters.save`）、`settings.google.*`、`settings.purge.*`、`settings.logins.index`、`settings.saml.*`、`settings.backups.*`（`index/create/restore/download/destroy/upload`，组内另挂 `auth`）、`settings.index`、`settings.navigation.*`（导航可见性，`GET/POST /admin/navigation`，见 [05](./05-前端与视图体系.md)）、以及 `admin/groups` 资源。

其它顶层（`routes/web.php`）：

| 方法 | URI | controller@method | 路由名 | 中间件 |
| :--- | :--- | :--- | :--- | :--- |
| GET | `calendar` | `CalendarEventsController@index` | `calendar.index` | `auth` |
| GET | `modals/{type}/{itemId?}` | `ModalController@show` | `modal.show` | `auth` |
| GET | `display-sig/{filename}` | `ActionlogController@displaySig` | `log.signature.view` | `auth` |
| GET | `stored-eula-file/{filename}` | `ActionlogController@getStoredEula` | `log.storedeula.download` | `auth` |
| GET | `requests`、`requests/bulk-cancel`(POST) | `Assets\AssetsController@getRequestedIndex/bulkCancelRequests` | `requests.index` / `requests.bulk-cancel` | `auth` |
| POST | `notes` | `NotesController@store` | `notes.store` | `auth` |
| GET | `labels/{labelName}`（`where: .*`） | `LabelsController@show` | `labels.show` | `auth` |
| GET | `/test-email` | 闭包（渲染 `CheckoutComponentMail`） | — | `web` |
| GET | `/oauth/personal-access-tokens` 等（覆写 Passport） | `Laravel\Passport\...\PersonalAccessTokenController` | `passport.personal.tokens.*` | `['web','auth','can:self.api']` |
| GET | `/oauth/clients` 等（覆写 Passport） | `Laravel\Passport\...\ClientController` | `passport.clients.*` | `['web','auth','authorize:superuser']` |

### 2.16 Account / Self（`routes/web.php`，`prefix: account`，`auth`）

| 方法 | URI | controller@method | 路由名 |
| :--- | :--- | :--- | :--- |
| GET/POST | `account/profile` | `ProfileController@getIndex/postIndex` | `profile` / `profile.update` |
| GET | `account/menu` | `ProfileController@getMenuState` | `account.menuprefs` |
| GET/POST | `account/password` | `ProfileController@password/passwordSave` | `account.password.index/update` |
| GET | `account/api` | `ProfileController@api` | `user.api` |
| GET | `account/view-assets` | `ViewAssetsController@getIndex` | `view-assets` |
| GET | `account/requested` | `ViewAssetsController@getRequestedAssets` | `account.requested` |
| GET | `account/requestable`（旧 URL `account/requestable-assets` 301） | `ViewAssetsController@getRequestableIndex` | `account.requestable` |
| POST | `account/request-asset/{asset}`、`.../cancel` | `ViewAssetsController@store/destroy` | `account.request-asset` / `account.request-asset.cancel` |
| POST/DELETE | `account/request/{itemType}/{itemId}/{requestingUser?}`（`where: asset\|asset_model\|accessory\|consumable\|component\|license`） | `ViewAssetsController@getRequestItem` | `account/request-item` |
| GET | `account/display-sig/{filename}`、`account/stored-eula-file/{filename}` | `ProfileController@displaySig/getStoredEula` | `profile.signature.view` / `profile.storedeula.download` |
| GET | `account/` | `ViewAssetsController@getIndex` | `account` |
| GET/POST | `account/accept`、`account/accept/{acceptance}` | `Account\AcceptanceController@index/create/store` | `account.accept` / `account.accept.item` / `account.store-acceptance` |
| GET | `account/print`、`account/email`(POST) | `ProfileController@printInventory/emailAssetList` | `profile.print` / `profile.email_assets` |

### 2.17 Auth / 2FA / Setup / 其它顶层（`routes/web.php`）

| 方法 | URI | controller@method | 路由名 | 中间件 |
| :--- | :--- | :--- | :--- | :--- |
| GET | `login` | `Auth\LoginController@showLoginForm` | `login` | `web` |
| POST | `login` | `Auth\LoginController@login` | — | `web` |
| GET | `two-factor-enroll` | `LoginController@getTwoFactorEnroll` | `two-factor-enroll` | `web` |
| GET/POST | `two-factor` | `LoginController@getTwoFactorAuth/postTwoFactorAuth` | `two-factor` | `web`；POST 加 `throttle:two_factor` |
| POST/GET | `password/email`、`password/reset`、`password/reset/{token}` | `ForgotPasswordController` / `ResetPasswordController` | `password.email` / `password.request` / `password.update` / `password.reset` | `throttle:forgotten_password` |
| GET | `google`、`google/callback` | `GoogleAuthController@redirectToGoogle/handleGoogleCallback` | `google.redirect` / `google.callback` | `web` |
| GET/POST | `logout` | `LoginController@logout` | `logout.get` / `logout.post` | `web` |
| GET | `auth/signin` | `LoginController@legacyAuthRedirect` | — | — |
| GET | `{object_type}/{id}/qr_code` | `QrCodeController@show` | `qr_code/common` | `auth`；`where: accessories\|assets\|hardware\|licenses\|locations\|models\|companies\|components\|consumables\|users` |
| GET | `{object_type}/{id}/files/{file_id}` | `UploadedFilesController@show` | `ui.files.show` | — |
| POST | `{object_type}/{id}/files` | `UploadedFilesController@store` | `ui.files.store` | — |
| DELETE | `{object_type}/{id}/files/{file_id}/delete` | `UploadedFilesController@destroy` | `ui.files.destroy` | — |
| GET | `storage-proxy/{path}`（`where: .*`） | `StorageProxyController@show` | `storage-proxy` | — |
| GET | `apk/{channel}`（`where: internal\|external`） | `Auth\ApkController@download` | `apk.download` | 无（公开下载，Android 双通道 APK 分发入口） |
| GET | `/health` | `HealthController@get` | `health` | `->withoutMiddleware(['web'])` |
| GET | `/` | `DashboardController@index` | `home` | `auth`，breadcrumb 根 |
| GET/POST | `setup/`、`setup/user`、`setup/migrate`、`setup/done`、`setup/mailtest` | `SetupController@getSetupIndex/getSetupUser/postSaveFirstAdmin/SetupMigrate/getSetupDone`、`SettingsController@ajaxTestEmail` | `setup` / `setup.user` / `setup.user.save` / `setup.migrate` / `setup.done` / `setup.mailtest` | `web` |

---

### 2.18 审批中心与资产记录（`routes/web.php`，`auth`）

> 「资产申领/退还记录」已于 2026-12-12 改名为「资产记录」，并扩展为 4 个页签。

> 2026-12-09 新增。审批与记录页面均挂在登录态下，权限在控制器内二次校验。

| 方法 | 路径 | 名称 | 控制器方法 | 说明 |
| :--- | :--- | :--- | :--- | :--- |
| GET | approvals | `approvals.index` | `ApprovalController@index` | 重定向到资产审批 |
| GET | approvals/assets | `approvals.assets` | `@assets` | 待处理申请单 + 退还单列表 |
| GET | approvals/accessories | `approvals.accessories` | `@accessories` | 占位页（配件表单未上线） |
| GET | approvals/consumables | `approvals.consumables` | `@consumables` | 占位页 |
| GET | approvals/components | `approvals.components` | `@components` | 占位页 |
| GET | approvals/request-forms/{asset_request_form} | `approvals.request-forms.show` | `@showRequestForm` | 申请单详情：整表 + 签名 + 审批操作；打开自动置 viewed（仅审批人） |
| GET | approvals/return-forms/{asset_return_form} | `approvals.return-forms.show` | `@showReturnForm` | 退还单详情，同上 |
| POST | approvals/request-forms/{form}/{action} | `approvals.request-forms.action` | `@requestFormAction` | `action` ∈ `view\|assign\|approve\|return\|reject` |
| POST | approvals/return-forms/{form}/{action} | `approvals.return-forms.action` | `@returnFormAction` | `action` ∈ `view\|approve\|return\|reject` |
| GET | asset-records | `assets.records` | `AssetFormRecordsController@index` | 资产记录总表；`?tab=requests\|returns\|stockins\|audits`，默认 requests（入库为占位，盘点取 `action_logs` 的 audit） |
| GET | asset-records/{asset} | `assets.records.asset` | `AssetFormRecordsController@asset` | 单资产记录；`?tab=returns` 切退还记录（仅领用/退还两页签） |
| GET | asset-stockin | `assets.stockin` | `Assets\PlaceholderController@stockin` | 占位页（资产入库功能开发中） |
| GET | asset-report | `assets.report` | `Assets\PlaceholderController@report` | 占位页（非真实资产报表；真实导出走自定义报表 `type=asset`） |

**权限**

- 审批动作与审批列表：`auth()->user()->can('create', Asset::class)`，无权限 `abort(403)`
- 详情页：被退还员工本人 / 代填人（`created_by`）可**只读**访问；审批人可见操作区（`$isApprover`）
- 记录总表 / 单资产记录：有审批权限看全部，否则仅本人（退还单含 `created_by`）
- 详情页「返回列表」优先读 `return_to`（仅接受同站 URL），否则回记录总表

### 2.19 访客扫码表单（`routes/web.php`，`prefix: m`，`throttle:30,1`，无登录）

无需登录，凭二维码令牌 `k` 进入；`guest.form` 中间件依次校验 **签名/有效期 → 表单类型 → 通道开关**。

| 方法 | URI | 名称 | 说明 |
| :--- | :--- | :--- | :--- |
| GET | `/m/request-form?k=` | `guest.request-form` | 资产申请 H5（类型 `asset_request`） |
| POST | `/m/request-form?k=` | `guest.request-form.submit` | 提交申请单 |
| GET | `/m/return-form?k=` | `guest.return-form` | 资产退还 H5（类型 `asset_return`） |
| POST | `/m/return-form?k=` | `guest.return-form.submit` | 提交退还单 |
| GET | `/m/form-options?k=` | `guest.form-options` | 设备类型与型号（两类令牌均可） |
| GET | `/m/lookup-user?k=&keyword=` | `guest.lookup-user` | 姓名/工号查员工（最多 20 条） |
| GET | `/m/user-assets?k=&user_id=` | `guest.user-assets` | 员工名下已领用资产 |
| GET | `/m/find-record?k=&employee_number=&form_no=` | `guest.find-record` | 工号查单据（`form_no` 可空，返回最近 20 条） |
| GET | `/m/request-form/{id}/status?t=` | `guest.request-form.status` | 申请单进度（凭 `form_token`，不经 `guest.form`） |
| POST | `/m/request-form/{id}/sign?t=` | `guest.request-form.sign` | 分配后补签字（凭 `form_token`） |
| GET | `/m/return-form/{id}/status?t=` | `guest.return-form.status` | 退还单进度（凭 `form_token`） |

关键约定：

1. `k` = 二维码令牌（`base64url(payload).hmac_sha256`，批次 id 落 `guest_form_tokens`）；`t` = 提交后返回的 `form_token`，仅用于该单进度与签字，**不受二维码作废与通道关闭影响**。
2. 通道开关关闭时，`guest.form` 渲染 `guest.closed`（403）；在途单据仍可刷新/签字。
3. 中间件别名 `guest.form` 在 `app/Http/Kernel.php` 注册；一个路由允许多种类型时写成 `guest.form:asset_request,asset_return`，Laravel 会按逗号拆成多个实参，**中间件必须用 `string ...$expectedTypes` 接收**。
4. 提交写入溯源字段：`source='qr'`、`token_batch`、`client_ip`、`form_token`、`match_status`（`matched`/`unmatched`）。

管理端（`prefix: admin`，`middleware: ['auth','authorize:admin']`）：

| 方法 | URI | 名称 |
| :--- | :--- | :--- |
| GET | `/admin/guest-forms` | `settings.guest_forms.index` |
| POST | `/admin/guest-forms` | `settings.guest_forms.save`（4 个通道开关） |
| POST | `/admin/guest-forms/tokens` | `settings.guest_forms.store` |
| POST | `/admin/guest-forms/tokens/{token}/revoke` | `settings.guest_forms.revoke` |
| GET | `/admin/guest-forms/tokens/{token}/qr.svg` | `settings.guest_forms.qr`（服务端渲染 SVG） |

## 三、REST API 路由表（`routes/api.php`）

> 全部端点位于 `prefix: v1` + 组中间件 `['api','api-throttle:api']`。Controller 均在 `App\Http\Controllers\Api\` 命名空间（下表简写为类名）。`->withTrashed()` 表示支持已删除资源。

### 3.1 通用 / 账户 / 请求

| 方法 | URI | controller@method | Transformer | 备注 |
| :--- | :--- | :--- | :--- | :--- |
| GET | `/api/v1/` | 闭包 | — | 返回 404 提示 |
| GET | `/api/v1/client` | 闭包（`withoutMiddleware(['api'])`） | — | 移动端 OAuth client |
| GET | `/api/v1/version` | 闭包 | — | 读 `config('version.*')` |
| GET | `/api/v1/order-items` | `OrderItemsController@index` | `OrderItemsTransformer` | 按 `item_type/item_id/asset_model_id` 过滤 |
| POST | `/api/v1/logout` | `ProfileController@logout` | — | 撤销当前 token |
| GET | `/api/v1/requests` | `CheckoutRequest@index` | `CheckoutRequestsTransformer` | 待批请求队列 |
| GET | `/api/v1/account/requests` | `ProfileController@requestedAssets` | `AssetsTransformer` | `api.assets.requested` |
| GET | `/api/v1/account/eulas` | `ProfileController@eulas` | 内联 | `api.self.eulas` |
| POST | `/api/v1/account/request/{asset}`、`.../cancel` | `CheckoutRequest@store/destroy` | — | 请求签出/取消 |
| POST | `/api/v1/account/request/{consumable|component|license}/...` | `CheckoutRequest@storeConsumable/storeComponent/storeLicense`（及 `destroy*`） | — | 类型化请求端点 |
| GET | `/api/v1/account/requestable/hardware` | `AssetsController@requestable` | `AssetsTransformer` | |
| GET | `/api/v1/account/requestable/{models|accessories|consumables|components|licenses}` | 各控制器 `@requestable` | 各 `*Transformer` | |
| POST/GET/DELETE | `/api/v1/account/personal-access-tokens[/{tokenId}]` | `ProfileController@createApiToken/showApiTokens/deleteApiToken` | — | |

### 3.2 资源型端点（`Route::resource(... 'except' => ['create','edit']`，名称统一 `api.<resource>.*`）

| 资源 | URI 前缀 | Controller | 主要 Transformer | 额外自定义端点 |
| :--- | :--- | :--- | :--- | :--- |
| accessories | `accessories`（`parameters: accessory => accessory_id`） | `AccessoriesController` | `AccessoriesTransformer`、`SelectlistTransformer` | `{accessory}/history|checkedout|checkout|checkin|adjust-quantity`、`selectlist` |
| categories | `categories`（`category_id`） | `CategoriesController` | `CategoriesTransformer`、`SelectlistTransformer` | `{item_type}/selectlist` |
| companies | `companies`（`company_id`） | `CompaniesController` | `CompaniesTransformer`、`SelectlistTransformer` | `selectlist` |
| departments | `departments`（`department_id`） | `DepartmentsController` | `DepartmentsTransformer`、`SelectlistTransformer` | `selectlist` |
| components | `components`（`component_id`） | `ComponentsController` | `ComponentsTransformer`、`SelectlistTransformer` | `{component}/history|assets`、`{id}/checkin|checkout`、`{component}/adjust-quantity` |
| consumables | `consumables`（`consumable_id`） | `ConsumablesController` | `ConsumablesTransformer`、`SelectlistTransformer` | `{consumable}/history|checkout|adjust-quantity`、`{id}/users`、`selectlist` |
| depreciations | `depreciations`（`depreciation_id`） | `DepreciationsController` | `DepreciationsTransformer` | — |
| fields | `fields`（`field_id`） | `CustomFieldsController` | `CustomFieldsTransformer` | `fieldsets/{id}/order`、`{field}/associate|disassociate` |
| fieldsets | `fieldsets`（`fieldset_id`） | `CustomFieldsetsController` | `CustomFieldsetsTransformer`、`CustomFieldsTransformer` | `{fieldset}/fields`、`{fieldset}/fields/{model}` |
| groups | `groups`（`group_id`） | `GroupsController` | `GroupsTransformer` | — |
| hardware | `hardware`（`asset_id`，`except: create,edit,update`） | `AssetsController` | `AssetsTransformer`、`ActionlogsTransformer`、`SelectlistTransformer` | 见 3.3 |
| maintenances | `maintenances`（`maintenance_id`） | `MaintenancesController` | `MaintenancesTransformer`、`ActionlogsTransformer` | `{maintenance}/history|notes|complete` |
| maintenance-types | `maintenance-types`（`maintenanceType`） | `MaintenanceTypesController` | `MaintenanceTypesTransformer` | — |
| imports | `imports`（`import_id`） | `ImportController` | `ImportsTransformer` | `imports/process/{import}` |
| licenses | `licenses`（`license_id`） | `LicensesController` | `LicensesTransformer`、`LicenseSeatsTransformer`、`SelectlistTransformer` | `{license}/history`、`{license_id}/checkout|checkin`、`selectlist` |
| licenses.seats | `licenses/{license_id}/seats/{licenseseat_id}`（`except: create,edit,destroy,store`） | `LicenseSeatsController` | `LicenseSeatsTransformer` | — |
| locations | `locations`（`location_id`） | `LocationsController` | `LocationsTransformer`、`AssetsTransformer`、`ActionlogsTransformer`、`SelectlistTransformer` | `{location}/assets`、`{location}/assigned/assets|accessories`、`{location}/history`、`selectlist` |
| manufacturers | `manufacturers`（`manufacturer_id`） | `ManufacturersController` | （`ManufacturersTransformer`） | `selectlist`、`{id}/restore` |
| models | `models`（`model_id`） | `AssetModelsController` | `AssetModelsTransformer`、`AssetsTransformer`、`SelectlistTransformer` | `{model}/history`、`{id}/assets|restore`、`selectlist` |
| statuslabels | `statuslabels`（`statuslabel_id`） | `StatuslabelsController` | `StatuslabelsTransformer`、`AssetsTransformer`、`PieChartTransformer`、`SelectlistTransformer` | `assets/name|type`、`{id}/assetlist`、`{statuslabel}/deployable` |
| suppliers | `suppliers`（`supplier_id`） | `SuppliersController` | `SuppliersTransformer`、`SelectlistTransformer` | `selectlist` |
| users | `users`（`user_id`） | `UsersController` | `UsersTransformer`、`AssetsTransformer`、`ActionlogsTransformer` | 见 3.4 |
| kits | `kits`（`kit_id`） | `PredefinedKitsController` | `PredefinedKitsTransformer`、`SelectlistTransformer` | 见 3.5 |
| settings | `settings`（`except: create,edit,index,destroy,show`） | `SettingsController` | — | `ldaptest`、`purge_barcodes`、`login-attempts`、`ldaptestlogin`、`mailtest`、`backups*`（中间件 `['auth','authorize:superuser']`） |

### 3.3 Hardware 专属端点（`AssetsController`）

| 方法 | URI | method |
| :--- | :--- | :--- |
| GET | `/api/v1/hardware/selectlist` | `selectlist`（路由名 `assets.selectlist`，注意无 `api.` 前缀） |
| GET | `/api/v1/hardware/{asset}/licenses` | `licenses` |
| GET | `/api/v1/hardware/{asset}/history` | `history`（`withTrashed`） |
| GET | `/api/v1/hardware/bytag/{tag}`、`bytag/{any}` | `showByTag` |
| POST | `/api/v1/hardware/bytag/{any}/checkout`、`.../checkin` | `checkoutByTag` / `checkinbytag` |
| POST | `/api/v1/hardware/checkinbytag` | `checkinbytag` |
| GET | `/api/v1/hardware/byserial/{any}` | `showBySerial` |
| GET | `/api/v1/hardware/{audit\|audits\|checkins}/{due\|overdue\|due-or-overdue}` | `index`（`api.assets.list-upcoming`） |
| POST | `/api/v1/hardware/audit` | `audit`（legacy，body 查询） |
| POST | `/api/v1/hardware/audit/bulk` | `bulkAudit` |
| POST | `/api/v1/hardware/{asset}/audit` | `audit`（模型绑定） |
| POST | `/api/v1/hardware/{id}/checkin`、`{id}/checkout` | `checkin/checkout` |
| POST | `/api/v1/hardware/{asset_id}/restore` | `restore` |
| GET | `/api/v1/hardware/{asset}/assigned/assets\|accessories\|components` | `assignedAssets/assignedAccessories/assignedComponents` |
| PATCH | `/api/v1/hardware/bulk` | `bulkUpdate`（声明在 `{asset}` 之前，避免 `bulk` 被绑定） |
| PATCH/PUT | `/api/v1/hardware/{asset}` | `update` |
| POST | `/api/v1/hardware/labels` | `getLabels` |
| GET | `/api/v1/reports/depreciation` | `AssetsController@index`（`api.depreciation-report.index`） |

### 3.4 Users 专属端点（`UsersController`）

`{user}/history`（`withTrashed`）、`selectlist`、`ldapsync`(POST)、`me`(GET)、`{user}/eulas`、`{user}/assets`、`{user}/email`(POST)、`{user}/accessories`、`{user}/consumables`、`{user}/licenses`、`{user}/restore`(POST)。

### 3.5 Kits 专属端点（`PredefinedKitsController`）

`kits/{kit_id}/licenses`、`models`、`consumables`、`accessories` 各自的 `index/store`(GET/POST) 与 `{id}` 的 `update/detach`(PUT/DELETE)；均返回 `PredefinedKitsTransformer::transformElements(...)`。

### 3.6 其它顶层 API

| 方法 | URI | controller@method | Transformer |
| :--- | :--- | :--- | :--- |
| GET | `/api/v1/calendar/events` | `CalendarEventsController@index` | `CalendarEventsTransformer` |
| GET | `/api/v1/low-stock` | `LowStockController@index` | `LowStockTransformer`（委托 `Helper::checkLowInventory`） |
| GET | `/api/v1/reports/activity`、`reports/activity/chart` | `ReportsController@index/activityChart` | `ActionlogsTransformer` |
| GET | `/api/v1/dashboard/{activity\|categories\|companies\|locations}` | `DashboardController@activity/categories/companies/locations` | `ActionlogsTransformer` 等 |
| GET | `/api/v1/labels[/{name}]` | `LabelsController@index/show` | `LabelsTransformer` |
| GET | `/api/v1/notes/{asset}/index`、POST `{asset}/store` | `NotesController@index/store` | — |
| GET | `/api/v1/{object_type}/{id}/files[/{file_id}]`、POST、DELETE `.../delete` | `UploadedFilesController@index/show/store/destroy`（`where` 限定 object_type 白名单） | `UploadedFilesTransformer` |
| GET | `/api/v1/{object_type}/{id}/assets` 等 | 见各控制器 | — |
| — | 兜底 | `Route::fallback` → 404 JSON | — |

---

### 3.7 本迭代新增端点（移动端 / Android 用户端）

以下端点随"导航管理与 Android 用户端"迭代新增（`routes/api.php`，均在 `v1` 前缀 + `api`/`api-throttle:api` 组内），供 Android App 调用。详细设计见 [08 落地进度](./08-落地进度与迭代衔接.md) 与 [QUICK_SPEC](../导航管理与Android用户端/QUICK_SPEC.md)。

| 方法 | URI | 名称 | 控制器@方法 | 准入 / 说明 |
| :--- | :--- | :--- | :--- | :--- |
| POST | `/api/v1/account/request/accessory/{accessory}` | `api.accessories.requests.store` | `Api\CheckoutRequest@storeAccessory` | `StoreAccessoryRequest` 挂 `app.login` 门禁；403 走 JSON 信封 |
| POST | `/api/v1/account/request/component/{component}`（+`/cancel`） | `api.components.requests.store/.destroy` | `Api\CheckoutRequest@storeComponent` / `destroyComponent` | `StoreComponentRequest` 校验 `target_asset_id`/`quantity`/`notes`；不挂 `app.login` 以保持存量兼容 |
| POST | `/api/v1/requests/{checkout_request}/fulfill` | `api.requests.fulfill` | `Api\RequestDecisionController@fulfill` | 按申请 ID 整单发放；`->missing()` 返回 404 JSON；异常映射 403/409/422 |
| POST | `/api/v1/requests/{checkout_request}/reject` | `api.requests.reject` | `Api\RequestDecisionController@reject` | 按申请 ID 拒绝；同上 404 信封 |
| GET | `/api/v1/mobile/capabilities` | `api.mobile.capabilities` | `Api\MobileCapabilitiesController@show` | 准入 `app.login` ∨ 任一管理能力；返回 `request` / `approve{assets,consumables,accessories,components}` / `audit` / `asset_edit` / `asset_creation_review` 布尔（纯 UI 提示，不授权） |
| POST | `/api/v1/asset-creation-submissions` | `api.asset-creation-submissions.store` | `Api\AssetCreationSubmissionsController@store` | 扫码未命中提交建档草稿；`assets.audit` 门禁 |
| GET | `/api/v1/asset-creation-submissions` | `api.asset-creation-submissions.index` | `Api\AssetCreationSubmissionsController@index` | 草稿列表（默认 `pending`，支持 `?status=pending\|approved\|rejected`）；`assets.create` 门禁 |
| POST | `/api/v1/asset-creation-submissions/{asset_creation_submission}/review` | `api.asset-creation-submissions.review` | `Api\AssetCreationSubmissionsController@review` | 审核通过建档 / 拒绝留痕；`assets.create` 门禁；重复 Asset Tag → 409 |

> 注：`storeAsset`/`storeConsumable`/`storeLicense` 等既有申请端点见 3.1；`createRequestFor` 成功响应已增量附带 `payload{request_id,state}`；`CheckoutRequestsTransformer` 列表与单条已补 `target_asset` 安全子集 `{id,name,asset_tag,url}`（index 预载防 N+1）。

---

### 3.8 ARF 资产申领/退还表单端点（`routes/api.php` 第 103–152 行）

> 2026-12-09 新增。供 Android 端与后续访客 H5 复用；控制器 `Api\AssetRequestFormController` / `Api\AssetReturnFormController`，响应统一走 `Helper::formatStandardApiResponse`，数据经 `AssetRequestFormsTransformer` / `AssetReturnFormsTransformer`。

#### 申请单（`asset-request-forms`）

| 方法 | 路径 | 名称 | 说明 |
| :--- | :--- | :--- | :--- |
| GET | asset-request-forms/form-options | `...form-options` | 设备类型（`categories.category_type=asset`）+ 型号列表（含 `category_id`） |
| GET | asset-request-forms/my-profile | `...my-profile` | 当前账号部门/姓名/工号/手机/办公地点 + `can_approve` / `is_superuser` |
| GET | asset-request-forms/lookup-user | `...lookup-user` | 按姓名或工号查询用户（员工号前缀 + 姓名模糊，最多 20 条） |
| GET | asset-request-forms/pending-count | `...pending-count` | 待审批数量（App 角标） |
| GET | asset-request-forms/pending | `...pending` | 待审批列表（审批人；含 `returned`，便于拒绝关闭） |
| GET | asset-request-forms/assignable-models | `...assignable-models` | 按 `category_id` 仅返回申请分类型号 + 该分类内可领用数量（含不可用型号供提示，无跨分类回退） |
| GET | asset-request-forms/assignable-assets | `...assignable-assets-by-model` | 按 `model_id` 返回未分配且可领用的资产 |
| GET | asset-request-forms | `...index` | 我的申请单（分页） |
| POST | asset-request-forms | `...store` | 新建；校验必填五项 + 手机号 11 位 + `requested_category_id` |
| GET | asset-request-forms/{id} | `...show` | 详情（含 `signature_data`；申请人本人或有公司访问权的审批员） |
| PATCH | asset-request-forms/{id} | `...update` | 仅 `draft/submitted/returned` 可改；`viewed` 后锁定 |
| POST | asset-request-forms/{id}/submit | `...submit` | 提交（`draft/returned → submitted`；`submitted` 允许幂等重试） |
| POST | asset-request-forms/{id}/sign | `...sign` | 申请人签字（`assigned` 状态，base64 PNG） |
| POST | asset-request-forms/{id}/review | `...review` | `action` ∈ `view\|assign\|approve\|return\|reject`；`assign` 需 `asset_id` |
| GET | asset-request-forms/{id}/assignable-assets | `...assignable-assets` | 单张单据可分配的资产 |

#### 退还单（`asset-return-forms`）

| 方法 | 路径 | 名称 | 说明 |
| :--- | :--- | :--- | :--- |
| GET | asset-return-forms/returnable-assets | `...returnable-assets` | 当前账号名下已领用资产 |
| GET | asset-return-forms/user-assets | `...user-assets` | 指定 `user_id` 的已领用资产（代填用） |
| GET | asset-return-forms/pending | `...pending` | 待处理退还单（审批人） |
| GET | asset-return-forms | `...index` | 我的退还单（`user_id` 或 `created_by`） |
| POST | asset-return-forms | `...store` | 新建；支持 `target_user_id` 代填 |
| GET | asset-return-forms/{id} | `...show` | 详情；本人/代填人/**有 `assets.create` 的管理员**均可读 |
| PATCH | asset-return-forms/{id} | `...update` | 可编辑窗口内修改 |
| POST | asset-return-forms/{id}/submit | `...submit` | 提交 |
| POST | asset-return-forms/{id}/review | `...review` | `action` ∈ `view\|approve\|return\|reject`；`approve` 自动回收资产 |

#### 约定与错误码

- 认证：位于 `api.php` 认证组内（OAuth Bearer Token）；审批类动作额外要求 `assets.create`
- 单据归属：退还单 `user_id` = 被退还员工，`created_by` = 实际提交账号（代填留痕）
- 错误映射：非法状态迁移 → 409；业务校验失败 → 422（`messages` 为中文原因字符串）；无权限 → 403；其它 → 500
- 列表返回 `has_signature`，详情返回 `signature_data`（base64 PNG，≤200KB）

## 四、API 响应规范

### 4.1 标准信封（`Helper::formatStandardApiResponse`，`app/Helpers/Helper.php`）

```php
public static function formatStandardApiResponse($status, $payload = null, $messages = null)
{
    $array['status'] = $status;                   // 'success' | 'error'
    $array['messages'] = $messages;
    if (($messages) && (is_array($messages)) && (count($messages) > 0)) {
        $array['messages'] = $messages;
    }
    ($payload) ? $array['payload'] = $payload : $array['payload'] = null;

    return $array;
}
```

调用示例（`app/Http/Controllers/Api/AccessoriesController.php`）：

```php
// 成功
return response()->json(Helper::formatStandardApiResponse('success', $accessory, trans('admin/accessories/message.create.success')));

// 校验失败（$model->getErrors() 来自 Watson Validating）
return response()->json(Helper::formatStandardApiResponse('error', null, $accessory->getErrors()), 422);
```

- `status`：字符串枚举 `success` / `error`。
- `messages`：字符串或字符串数组（校验错误为数组）。
- `payload`：对象或 `null`。**单一资源**端点通常直接把 `*Transformer` 输出作为 payload；**列表**端点则把 `transformDatatables` 结果直接 `return`（不再包 `formatStandardApiResponse`，见 4.2）。

### 4.2 列表结构（`DatatablesTransformer::transformDatatables`）

```php
public function transformDatatables($objects, $total = null)
{
    $objects_array = [
        'total' => $total ?? count($objects),
        'rows'  => $objects,
    ];
    $current_page = app('api_current_page');
    $limit = (int) app('api_limit_value');
    $total_pages = $limit > 0 ? (int) ceil($objects_array['total'] / $limit) : 1;

    $objects_array['current_page'] = $current_page;
    $objects_array['per_page'] = $limit;
    $objects_array['total_pages'] = $total_pages;
    // prev_page_url / next_page_url 由 request()->fullUrlWithQuery(['page' => ...]) 生成
    return $objects_array;
}
```

- 列表返回形如 `{ total, rows, current_page, per_page, total_pages, prev_page_url, next_page_url }`。
- 批量动作状态返回用 `transformBulkResponseWithStatusAndObjects`（仅 `{ total, rows }`）。
- 各实体 Transformer 的列表方法名各异：如 `transformAssets`、`transformAccessories($x, $total)`、`transformUsers($x, $total)`；历史日志统一使用 `ActionlogsTransformer::transformActionlogs($history, $total)`，并以 `JSON_UNESCAPED_UNICODE` 输出。

### 4.3 Select2 端点（`SelectlistTransformer::transformSelectlist`）

```php
$row = [
    'id'         => (int) $select_item->id,
    'text'       => $select_item->use_text ?: $select_item->name,
    'image'      => $select_item->use_image ?: null,
    'tag_color'  => $select_item->tag_color ?: null,
];
if (! empty($select_item->use_disabled)) {
    $row['disabled'] = true;   // select2 渲染为不可选
}
// 顶层返回：results / pagination{more,per_page} / total_count / page / page_count
```

- select2 端点统一 `->name('api.<resource>.selectlist')`（`hardware` 例外：`assets.selectlist`）。
- 控制器先 `$this->authorize('view.selectlists')`，再 `paginate(50)` 后交给 `SelectlistTransformer`（见 `AccessoriesController@selectlist`）。
- 前端由 `snipeit.js` 自动初始化 `class="js-data-ajax"`（`data-endpoint` 指向这些 selectlist 端点），并转发 `data-company-id`（→ `companyId`）与 `data-asset-status-type`（→ `statusType`）。

---

## 五、认证、限流与 FMCS

### 5.1 认证

- **API**：`api` 组首中间件为 `auth:oidc,api`——先尝试 OIDC Guard，回退 Passport 的 `api` Guard（Bearer Token）。另有 `EnforceApiTwoFactorEnrollment`、`EnforceApiUserAgent`（`api` 组）。
- **SCIM**（`routes/scim.php`）：`SCIMRouteProvider::publicRoutes()` 公开路由先行；私有路由组中间件 `['auth:api', EnforceApiUserAgent::class.':allow_blank_user_agent', 'api-throttle:api', 'authorize:superadmin']`，并注册 `SCIMRouteProvider::routes(['public_routes' => false])` 与 `meRoutes()`。
- **Web**：`auth` 别名（`Authenticate`）；管理页额外 `authorize:superuser`（`CheckPermissions`，`Gate::allows($section)` 不通过则返回 403 视图 `layouts/basic`）。
- **限流**：`api-throttle:api` = `SetAPIResponseHeaders`（继承 `ThrottleRequests`），输出 `X-RateLimit-Limit/Remaining/Reset`、`Retry-After`。单点常量见 `.env` `API_THROTTLE_PER_MINUTE`（默认 120）；`ldaptest`/`ldaptestlogin` 用 `throttle:5,1`；登录相关用 `throttle:two_factor`、`throttle:forgotten_password`。

### 5.2 分页约定

- `limit` 参数（`intval`，绝对值，且 ≤ `config('app.max_results')`，默认 500）设 `api_limit_value`。
- 偏移优先取 `page`（`offset = (page-1) * limit`），否则取 `offset`；`api_current_page` 由二者推算。见 1.2。

### 5.3 FMCS 与列表

- `CompanyableTrait` 全局作用域对列表查询生效，普通用户只能看到授权公司的数据（见 [数据模型](./02-数据模型与数据库约定.md)）。
- selectlist 端点在 FMCS 下接受 `companyId` 查询参数做二次过滤（`AGENTS.md` 约定：`if (Setting::getSettings()->full_multiple_companies_support == '1') && $request->filled('companyId')`）。**具体实现以各控制器的 `selectlist()` 为准，部分控制器当前仅按 `search` 过滤（源码未逐一确认 companyId 分支，待确认）。**

---

## 六、路由命名特殊之处

1. **斜杠而非点**：`reports/unaccepted_assets`、`reports/unaccepted_assets_delete`、`reports/export/unaccepted_assets`、`reports/depreciation`、`reports/export/depreciation`、`reports/licenses`、`reports/accessories`、`reports/activity`、`reports/export/licenses`、`reports/export/accessories`、`reports/export/maintenances` 均为斜杠（须用 `route('reports/unaccepted_assets')`）。
2. **无 `api.` 前缀的 API 路由名**：仅 `assets.selectlist`（`/api/v1/hardware/selectlist`）。
3. **带斜杠的 Web 名**：`findbytag/hardware`、`findbyserial/hardware`、`clone/hardware`、`clone/license`、`clone/location`、`clone/accessories`、`restore/hardware`、`label/hardware`、`barcode/hardware`、`view/model`、`ldap/user`、`ht/assetTag`、`hardware/quickscancheckin`、`users/bulkedit`、`users/bulksave`、`users/bulkeditsave`、`account/request-item`。
4. **同 URI 多动词**：`account/request/{itemType}/{itemId}` 同时支持 POST 与 DELETE（`Route::match(['post','delete'], ...)`）。
5. **`Route::resource` 参数改名**：如 `companies`→`company_id`、`components`→`component_id`、`depreciations`→`depreciation_id`、`licenses`→`license_id`、`models`→`model_id`、`licenses.seats`→`licenseseat_id`；`hardware` 资源 `->parameters(['hardware' => 'asset'])` 且 `->withTrashed()`。
6. **301 重定向**：`hardware/requested` → `/requests`；`account/requestable-assets` → `/account/requestable`。
7. **`->withTrashed()`** 广泛用于历史/恢复类端点（`{resource}/history`、`restore`、`clone` 等），用于访问软删除记录。
8. **Passport 覆写**：`oauth/personal-access-tokens`、`oauth/clients` 由 `routes/web.php` 先行注册以提升权限门禁（FIFO 优先于 Passport 包自带路由）。

---

## 相关文档

- [技术栈与部署运行](./01-技术栈与部署运行.md)
- [数据模型与数据库约定](./02-数据模型与数据库约定.md)
- 仓库既有文档：`docs/系统架构说明.md`
- 规则文件：`.ai/rules/api.md`、`.ai/rules/boost/http-routes.md`
