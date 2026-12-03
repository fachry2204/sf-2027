# Route Inventory

Sumber: `php artisan route:list --json`. Total 291 route. Kolom middleware menghilangkan `web`.

## API sesi v2 (form React) (47)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /v2/session/admin/profiles | session.v2.admin.profiles | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope |
| POST | /v2/session/admin/publishing | session.v2.admin.publishing.store | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope, can:create-publishing |
| GET | /v2/session/admin/publishing/form | session.v2.admin.publishing.form | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope, can:create-publishing |
| GET | /v2/session/admin/publishing/split-sheets | session.v2.admin.publishing.split_sheet | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope |
| PUT | /v2/session/admin/publishing/split-sheets/{id} | session.v2.admin.publishing.split_sheet.amend | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope, can:edit-publishing |
| POST | /v2/session/admin/publishing/split-sheets/{id}/recipients | session.v2.admin.publishing.split_sheet.recipients | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope, can:edit-publishing |
| GET | /v2/session/admin/publishing/split-sheets/{id}/usage | session.v2.admin.publishing.split_sheet.usage | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope, can:edit-publishing |
| PUT | /v2/session/admin/publishing/{id} | session.v2.admin.publishing.update | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope, can:edit-publishing |
| DELETE | /v2/session/admin/publishing/{id} | session.v2.admin.publishing.destroy | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope, can:delete-publishing |
| GET | /v2/session/admin/publishing/{id}/delete-preview | session.v2.admin.publishing.delete_preview | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope, can:delete-publishing |
| GET | /v2/session/admin/publishing/{id}/form | session.v2.admin.publishing.form.edit | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope, can:edit-publishing |
| POST | /v2/session/admin/releases | session.v2.admin.release.store | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope, can:create-releases |
| GET | /v2/session/admin/releases/form | session.v2.admin.release.form | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope, can:create-releases |
| GET | /v2/session/admin/releases/tracks/available | session.v2.admin.track.available | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope |
| PUT | /v2/session/admin/releases/{id} | session.v2.admin.release.update | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope, can:edit-releases |
| DELETE | /v2/session/admin/releases/{id} | session.v2.admin.release.destroy | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope, can:delete-releases |
| PUT | /v2/session/admin/releases/{id}/accept | - | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:manage-releases-status |
| GET | /v2/session/admin/releases/{id}/delete-preview | session.v2.admin.release.delete_preview | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope, can:delete-releases |
| GET | /v2/session/admin/releases/{id}/form | session.v2.admin.release.form.edit | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope, can:edit-releases |
| PUT | /v2/session/admin/releases/{id}/reject | - | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:manage-releases-status |
| PUT | /v2/session/admin/releases/{id}/review | - | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:manage-releases-status |
| PUT | /v2/session/admin/releases/{id}/uploading | - | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:manage-releases-status |
| PUT | /v2/session/admin/releases/{id}/verify | - | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:manage-releases-status |
| POST | /v2/session/admin/tracks/chunk | session.v2.admin.track.chunk_store | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope |
| POST | /v2/session/admin/tracks/chunk/merge | session.v2.admin.track.chunk_merge | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, can:admin, App\V2\Domains\Common\Middleware\MarkAdminScope |
| POST | /v2/session/common/client-errors | session.v2.common.client_error | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, throttle:30,1 |
| GET | /v2/session/common/contributor-roles | session.v2.common.contributor_roles | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified |
| GET | /v2/session/common/genres | session.v2.common.genre | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified |
| GET | /v2/session/common/genres/{genre}/subgenres | session.v2.common.subgenre | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified |
| GET | /v2/session/common/languages | session.v2.common.languages | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified |
| GET | /v2/session/common/production-roles | session.v2.common.production_roles | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified |
| GET | /v2/session/common/songwriter-roles | session.v2.common.songwriter_roles | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified |
| GET | /v2/session/common/versions | session.v2.common.versions | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified |
| POST | /v2/session/publishing | session.v2.publishing.store | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, CustomerVerified |
| GET | /v2/session/publishing/form | session.v2.publishing.form | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, CustomerVerified |
| GET | /v2/session/publishing/split-sheets | session.v2.publishing.split_sheet | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, CustomerVerified |
| PUT | /v2/session/publishing/{id} | session.v2.publishing.update | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, CustomerVerified |
| GET | /v2/session/publishing/{id}/form | session.v2.publishing.form.edit | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, CustomerVerified |
| POST | /v2/session/releases | session.v2.release.store | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, CustomerVerified |
| GET | /v2/session/releases/form | session.v2.release.form | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, CustomerVerified |
| GET | /v2/session/releases/tracks/available | session.v2.track.available | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, CustomerVerified |
| PUT | /v2/session/releases/{id} | session.v2.release.update | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, CustomerVerified |
| GET | /v2/session/releases/{id} | session.v2.release.show | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, CustomerVerified |
| GET | /v2/session/releases/{id}/form | session.v2.release.form.edit | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, CustomerVerified |
| POST | /v2/session/releases/{id}/submit | session.v2.release.submit | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, CustomerVerified |
| POST | /v2/session/tracks/chunk | session.v2.track.chunk_store | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, CustomerVerified |
| POST | /v2/session/tracks/chunk/merge | session.v2.track.chunk_merge | Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful, auth, verified, CustomerVerified |

## Aggregator (admin) (49)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /admin/releases | admin.releases.index | auth, verified, can:admin, can:view-releases |
| GET | /admin/releases/_ajax/genre/{genreid} | admin.releases.get_subgenre | auth, verified, can:admin, can:view-releases |
| GET | /admin/releases/_ajax/search/{status} | admin.releases.get_data | auth, verified, can:admin, can:view-releases |
| GET | /admin/releases/contract | admin.releases.contract.index | auth, verified, can:admin, can:view-releases |
| GET | /admin/releases/contract/_ajax/search | admin.releases.contract.get_data | auth, verified, can:admin, can:view-releases |
| GET | /admin/releases/contract/_ajax/search-per-user | admin.releases.contract.get_data_per_user | auth, verified, can:admin, can:view-releases |
| POST | /admin/releases/contract/store | admin.releases.contract.store | auth, verified, can:admin, can:view-releases, can:generate-contracts |
| DELETE | /admin/releases/contract/{id} | admin.releases.contract.destroy | auth, verified, can:admin, can:view-releases, can:delete-contracts |
| POST | /admin/releases/contract/{id}/upload | admin.releases.contract.pdf_upload | auth, verified, can:admin, can:view-releases, can:upload-contracts |
| GET | /admin/releases/contract/{id}/view | admin.releases.contract.view_raw | auth, verified, can:admin, can:view-releases |
| GET | /admin/releases/contract/{id}/view-pdf | admin.releases.contract.view_uploaded | auth, verified, can:admin, can:view-releases |
| GET | /admin/releases/create | admin.releases.create | auth, verified, can:admin, can:view-releases, can:create-releases |
| POST | /admin/releases/export/releases | admin.releases.export.releases | auth, verified, can:admin, can:view-releases |
| POST | /admin/releases/export/tracks | admin.releases.export.tracks | auth, verified, can:admin, can:view-releases |
| GET | /admin/releases/reporting | admin.releases.reporting.index | auth, verified, can:admin, can:view-releases, can:view-reporting |
| GET | /admin/releases/reporting/_ajax/data | admin.releases.reporting.get_data | auth, verified, can:admin, can:view-releases, can:view-reporting |
| GET | /admin/releases/reporting/_ajax/profile | admin.releases.reporting.get_profile | auth, verified, can:admin, can:view-releases, can:view-reporting |
| GET | /admin/releases/reporting/_ajax/release | admin.releases.reporting.get_release | auth, verified, can:admin, can:view-releases, can:view-reporting |
| GET | /admin/releases/reporting/_ajax/track | admin.releases.reporting.get_track | auth, verified, can:admin, can:view-releases, can:view-reporting |
| POST | /admin/releases/reporting/export | admin.releases.reporting.export | auth, verified, can:admin, can:view-releases, can:view-reporting |
| POST | /admin/releases/reporting/recheck | admin.releases.reporting.recheck | auth, verified, can:admin, can:view-releases, can:view-reporting, can:upload-reporting |
| POST | /admin/releases/reporting/upload | admin.releases.reporting.upload | auth, verified, can:admin, can:view-releases, can:view-reporting, can:upload-reporting |
| GET | /admin/releases/reporting/{id} | admin.releases.reporting.show | auth, verified, can:admin, can:view-releases, can:view-reporting |
| DELETE | /admin/releases/reporting/{id} | admin.releases.reporting.destroy | auth, verified, can:admin, can:view-releases, can:view-reporting, can:delete-reporting |
| PUT | /admin/releases/reporting/{id}/rate | admin.releases.reporting.rate | auth, verified, can:admin, can:view-releases, can:view-reporting, can:upload-reporting |
| PUT | /admin/releases/reporting/{id}/update | admin.releases.reporting.update | auth, verified, can:admin, can:view-releases, can:view-reporting, can:upload-reporting |
| GET | /admin/releases/statistics/{id} | admin.releases.statistics | auth, verified, can:admin, can:view-releases |
| POST | /admin/releases/store | admin.releases.store | auth, verified, can:admin, can:view-releases, can:create-releases |
| POST | /admin/releases/track/_ajax | admin.releases.track_chunk_store | auth, verified, can:admin, can:view-releases |
| POST | /admin/releases/track/_ajax/merge-chunk | admin.releases.track_chunk_merge | auth, verified, can:admin, can:view-releases |
| GET | /admin/releases/track/{id} | admin.releases.track | auth, verified, can:admin, can:view-releases |
| GET | /admin/releases/transaction | admin.releases.settlement.index | auth, verified, can:admin, can:view-releases |
| GET | /admin/releases/transaction/_ajax/data | admin.releases.settlement.get_data | auth, verified, can:admin, can:view-releases |
| DELETE | /admin/releases/transaction/bulk | admin.releases.settlement.destroy_bulk | auth, verified, can:admin, can:view-releases, can:delete-transactions |
| POST | /admin/releases/transaction/export | admin.releases.settlement.export | auth, verified, can:admin, can:view-releases |
| POST | /admin/releases/transaction/preview | admin.releases.settlement.preview | auth, verified, can:admin, can:view-releases, can:generate-transactions |
| POST | /admin/releases/transaction/store | admin.releases.settlement.store | auth, verified, can:admin, can:view-releases, can:generate-transactions |
| GET | /admin/releases/transaction/{id} | admin.releases.settlement.show | auth, verified, can:admin, can:view-releases |
| DELETE | /admin/releases/transaction/{id} | admin.releases.settlement.destroy | auth, verified, can:admin, can:view-releases, can:delete-transactions |
| PUT | /admin/releases/transaction/{id}/complete | admin.releases.settlement.complete | auth, verified, can:admin, can:view-releases, can:manage-generated-transactions |
| POST | /admin/releases/transaction/{id}/upload | admin.releases.settlement.upload | auth, verified, can:admin, can:view-releases, can:manage-generated-transactions |
| GET | /admin/releases/{id} | admin.releases.show | auth, verified, can:admin, can:view-releases |
| PUT | /admin/releases/{id} | admin.releases.update | auth, verified, can:admin, can:view-releases, can:edit-releases |
| PUT | /admin/releases/{id}/accept | admin.releases.accept | auth, verified, can:admin, can:view-releases, can:manage-releases-status |
| GET | /admin/releases/{id}/edit | admin.releases.edit | auth, verified, can:admin, can:view-releases, can:edit-releases |
| PUT | /admin/releases/{id}/reject | admin.releases.reject | auth, verified, can:admin, can:view-releases, can:manage-releases-status |
| PUT | /admin/releases/{id}/review | admin.releases.review | auth, verified, can:admin, can:view-releases, can:manage-releases-status |
| PUT | /admin/releases/{id}/uploading | admin.releases.uploading | auth, verified, can:admin, can:view-releases, can:manage-releases-status |
| PUT | /admin/releases/{id}/verify | admin.releases.verify | auth, verified, can:admin, can:view-releases, can:manage-releases-status |

## Analytics (4)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /analytics | analytics.index | auth, verified, can:customer, CustomerVerified |
| GET | /analytics/artists | analytics.get_artists | auth, verified, can:customer, CustomerVerified |
| GET | /analytics/release/{id} | analytics.release.statistics | auth, verified, can:customer, CustomerVerified |
| GET | /analytics/tracks | analytics.get_tracks | auth, verified, can:customer, CustomerVerified |

## Announcement (7)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /admin/announcement | admin.announcement.index | auth, verified, can:admin, can:broadcast |
| POST | /admin/announcement | admin.announcement.store | auth, verified, can:admin, can:broadcast |
| GET | /admin/announcement/_ajax/data | admin.announcement.get_data | auth, verified, can:admin, can:broadcast |
| GET | /admin/announcement/create | admin.announcement.create | auth, verified, can:admin, can:broadcast |
| PUT | /admin/announcement/{id} | admin.announcement.update | auth, verified, can:admin, can:broadcast |
| DELETE | /admin/announcement/{id} | admin.announcement.destroy | auth, verified, can:admin, can:broadcast |
| GET | /admin/announcement/{id}/edit | admin.announcement.edit | auth, verified, can:admin, can:broadcast |

## Authentication (14)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| POST | /email/resend | verification.resend | NoCacheMiddleware, auth, throttle:6,1 |
| GET | /email/verify | verification.notice | NoCacheMiddleware, auth |
| GET | /email/verify/{id}/{hash} | verification.verify | NoCacheMiddleware, auth, ValidateSignature, throttle:6,1 |
| GET | /login | login | NoCacheMiddleware, RedirectIfauthd |
| POST | /login | - | NoCacheMiddleware, RedirectIfauthd |
| POST | /logout | logout | NoCacheMiddleware, auth |
| GET | /password/confirm | password.confirm | NoCacheMiddleware, auth |
| POST | /password/confirm | - | NoCacheMiddleware, auth |
| POST | /password/email | password.email | NoCacheMiddleware |
| GET | /password/reset | password.request | NoCacheMiddleware |
| POST | /password/reset | password.update | NoCacheMiddleware |
| GET | /password/reset/{token} | password.reset | NoCacheMiddleware |
| GET | /register | register | NoCacheMiddleware, RedirectIfauthd |
| POST | /register | register | throttle:10,1, RedirectIfauthd |

## Automation (3)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /admin/automation | admin.automation.index | auth, verified, can:admin, can:manage-automation |
| POST | /admin/automation/{id}/retry | admin.automation.retry | auth, verified, can:admin, can:manage-automation |
| POST | /admin/automation/{id}/retry_batch | admin.automation.retry_batch | auth, verified, can:admin, can:manage-automation |

## Broadcast (9)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /admin/broadcast | admin.broadcast.index | auth, verified, can:admin, can:broadcast |
| POST | /admin/broadcast | admin.broadcast.store | auth, verified, can:admin, can:broadcast |
| GET | /admin/broadcast/_ajax/data | admin.broadcast.get_data | auth, verified, can:admin, can:broadcast |
| GET | /admin/broadcast/create | admin.broadcast.create | auth, verified, can:admin, can:broadcast |
| GET | /admin/broadcast/{id} | admin.broadcast.show | auth, verified, can:admin, can:broadcast |
| PUT | /admin/broadcast/{id} | admin.broadcast.update | auth, verified, can:admin, can:broadcast |
| DELETE | /admin/broadcast/{id} | admin.broadcast.destroy | auth, verified, can:admin, can:broadcast |
| GET | /admin/broadcast/{id}/edit | admin.broadcast.edit | auth, verified, can:admin, can:broadcast |
| POST | /admin/broadcast/{id}/send | admin.broadcast.send | auth, verified, can:admin, can:broadcast |

## Dashboard admin (1)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /admin | admin.home | auth, verified, can:admin |

## Dashboard artis (1)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /overview | home | auth, verified, can:customer, CustomerVerified |

## Data wilayah (3)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /regions/children | regions.children | - |
| GET | /regions/postcode | regions.postcode | - |
| GET | /regions/provinces | regions.provinces | - |

## Kontrak artis (1)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /contracts | profile.contracts | auth, verified, can:customer, CustomerVerified |

## Lain-lain (15)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | / | - | - |
| GET | /contract/{id} | profile.contract.retrieve | auth, verified, can:customer, CustomerVerified |
| GET | /file/access/{file} | file.access | auth, verified |
| POST | /locale | locale.update | throttle:30,1 |
| GET | /pending | pending | auth, verified, can:customer |
| GET | /sanctum/csrf-cookie | sanctum.csrf-cookie | - |
| GET | /terms-and-conditions | register.tnc | RedirectIfauthd |
| POST | /track/_ajax | releases.track_chunk_store | auth, verified, can:customer, CustomerVerified |
| POST | /track/_ajax/merge-chunk | releases.track_chunk_merge | auth, verified, can:customer, CustomerVerified |
| GET | /up | - | - |
| GET | /v2/admin/contracts/{contract}/pdf | v2.admin.contract.pdf | auth, verified, can:admin, can:generate-contracts |
| GET | /v2/sign/publishing/{token} | v2.sign.publishing.show | throttle:30,1 |
| POST | /v2/sign/publishing/{token}/approve | v2.sign.publishing.approve | throttle:30,1 |
| POST | /v2/sign/publishing/{token}/reject | v2.sign.publishing.reject | throttle:30,1 |
| GET | /v2/sign/publishing/{token}/signature | v2.sign.publishing.signature | throttle:30,1 |

## Logging (3)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /admin/logactivity | admin.logactivity.index | auth, verified, can:admin, can:view-logging |
| GET | /admin/logactivity/search | admin.logactivity.get_data | auth, verified, can:admin, can:view-logging |
| GET | /admin/logactivity/{id} | admin.logactivity.show | auth, verified, can:admin, can:view-logging |

## MCN (admin) (1)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /admin/mcn | admin.mcn.index | auth, verified, can:admin, can:view-releases |

## MCN (artis) (2)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /mcn | mcn.index | auth, verified, can:customer, CustomerVerified |
| GET | /mcn/create | mcn.create | auth, verified, can:customer, CustomerVerified |

## Notifikasi (2)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /notification | notifications.index | auth, verified |
| GET | /notification/_ajax/{id}/read | notifications.mark_read | auth, verified |

## Profil (4)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /profile | profile | auth, verified, can:customer |
| PUT | /profile/identity | profile.identity.update | auth, verified, can:customer |
| POST | /profile/resubmit | profile.resubmit | auth, verified, throttle:6,1, can:customer |
| PUT | /profile/{id} | profile.update | auth, verified, can:customer |

## Publishing (admin) (28)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /admin/publishing | admin.publishing.index | auth, verified, can:admin, can:view-publishing |
| GET | /admin/publishing/_ajax/search/{status} | admin.publishing.get_data | auth, verified, can:admin, can:view-publishing |
| GET | /admin/publishing/contract | admin.publishing.contract.index | auth, verified, can:admin, can:view-publishing |
| GET | /admin/publishing/contract/_ajax/search | admin.publishing.contract.get_data | auth, verified, can:admin, can:view-publishing |
| GET | /admin/publishing/contract/_ajax/search-per-user | admin.publishing.contract.get_data_per_user | auth, verified, can:admin, can:view-publishing |
| POST | /admin/publishing/contract/store | admin.publishing.contract.store | auth, verified, can:admin, can:view-publishing, can:generate-contracts |
| DELETE | /admin/publishing/contract/{id} | admin.publishing.contract.destroy | auth, verified, can:admin, can:view-publishing, can:delete-contracts |
| DELETE | /admin/publishing/contract/{id}/pdf | admin.publishing.contract.delete_pdf | auth, verified, can:admin, can:view-publishing |
| PUT | /admin/publishing/contract/{id}/upload | admin.publishing.contract.upload | auth, verified, can:admin, can:view-publishing, can:upload-contracts |
| GET | /admin/publishing/contract/{id}/view | admin.publishing.contract.view | auth, verified, can:admin, can:view-publishing |
| GET | /admin/publishing/contract/{id}/view-pdf | admin.publishing.contract.view_uploaded | auth, verified, can:admin, can:view-publishing |
| GET | /admin/publishing/create | admin.publishing.create | auth, verified, can:admin, can:view-publishing, can:create-publishing |
| GET | /admin/publishing/reporting | admin.publishing.reporting.index | auth, verified, can:admin, can:view-publishing |
| GET | /admin/publishing/signee/{id}/resend | admin.publishing.signee.resend | auth, verified, can:admin, can:view-publishing |
| POST | /admin/publishing/store | admin.publishing.store | auth, verified, can:admin, can:view-publishing, can:create-publishing |
| GET | /admin/publishing/transaction | admin.publishing.settlement.index | auth, verified, can:admin, can:view-publishing |
| GET | /admin/publishing/{id} | admin.publishing.show | auth, verified, can:admin, can:view-publishing |
| PUT | /admin/publishing/{id} | admin.publishing.update | auth, verified, can:admin, can:view-publishing, can:edit-publishing, App\V2\Domains\Common\Middleware\MarkAdminScope |
| PUT | /admin/publishing/{id}/approve | admin.publishing.approve | auth, verified, can:admin, can:view-publishing, can:manage-publishing-status |
| GET | /admin/publishing/{id}/edit | admin.publishing.edit | auth, verified, can:admin, can:view-publishing, can:edit-publishing |
| PUT | /admin/publishing/{id}/reject | admin.publishing.reject | auth, verified, can:admin, can:view-publishing, can:manage-publishing-status |
| PUT | /admin/publishing/{id}/sync-license | admin.publishing.sync_license | auth, verified, can:admin, can:view-publishing, can:manage-publishing-status |
| PUT | /admin/publishing/{id}/upload/{type} | admin.publishing.upload | auth, verified, can:admin, can:view-publishing, can:upload-contracts |
| GET | /admin/publishing/{id}/view/nuon | admin.publishing.view_nuon | auth, verified, can:admin, can:view-publishing |
| GET | /admin/publishing/{id}/view/nuon_pdf | admin.publishing.view_nuon_pdf | auth, verified, can:admin, can:view-publishing |
| GET | /admin/publishing/{id}/view/statement | admin.publishing.view_statement | auth, verified, can:admin, can:view-publishing |
| GET | /admin/publishing/{id}/view/statement_pdf | admin.publishing.view_statement_pdf | auth, verified, can:admin, can:view-publishing |
| DELETE | /admin/publishing/{id}/{type} | admin.publishing.delete_pdf | auth, verified, can:admin, can:view-publishing |

## Publishing (artis, lama) (10)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /publishing | publishing.index | auth, verified, can:customer, CustomerVerified |
| GET | /publishing/contract/{id} | publishing.contract.retrieve | auth, verified, can:customer, CustomerVerified |
| GET | /publishing/create | publishing.create | auth, verified, can:customer, CustomerVerified |
| GET | /publishing/signee/{id}/resend | publishing.signee.resend | auth, verified, can:customer, CustomerVerified |
| POST | /publishing/store | publishing.store | auth, verified, can:customer, CustomerVerified |
| GET | /publishing/{id} | publishing.show | auth, verified, can:customer, CustomerVerified |
| PUT | /publishing/{id} | publishing.update | auth, verified, can:customer, CustomerVerified |
| DELETE | /publishing/{id} | publishing.destroy | auth, verified, can:customer, CustomerVerified |
| PUT | /publishing/{id}/cancel | publishing.cancel | auth, verified, can:customer, CustomerVerified |
| GET | /publishing/{id}/edit | publishing.edit | auth, verified, can:customer, CustomerVerified |

## Publishing v2 (admin) (13)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /v2/admin/publishing | v2.admin.publishing.index | auth, verified, can:admin, can:view-publishing, App\V2\Domains\Common\Middleware\MarkAdminScope |
| GET | /v2/admin/publishing/create | v2.admin.publishing.create | auth, verified, can:admin, can:view-publishing, App\V2\Domains\Common\Middleware\MarkAdminScope, can:create-publishing |
| POST | /v2/admin/publishing/signee/{id}/resend | v2.admin.publishing.signee.resend | auth, verified, can:admin, can:view-publishing, App\V2\Domains\Common\Middleware\MarkAdminScope, can:manage-publishing-status |
| POST | /v2/admin/publishing/signee/{id}/sign | v2.admin.publishing.signee.sign | auth, verified, can:admin, can:view-publishing, App\V2\Domains\Common\Middleware\MarkAdminScope, can:sign-publishing-on-behalf |
| GET | /v2/admin/publishing/{id} | v2.admin.publishing.show | auth, verified, can:admin, can:view-publishing, App\V2\Domains\Common\Middleware\MarkAdminScope |
| DELETE | /v2/admin/publishing/{id} | v2.admin.publishing.destroy | auth, verified, can:admin, can:view-publishing, App\V2\Domains\Common\Middleware\MarkAdminScope, can:delete-publishing |
| PUT | /v2/admin/publishing/{id}/back-to-process-upload | v2.admin.publishing.back_to_process_upload | auth, verified, can:admin, can:view-publishing, App\V2\Domains\Common\Middleware\MarkAdminScope, can:manage-publishing-status |
| PUT | /v2/admin/publishing/{id}/complete | v2.admin.publishing.complete | auth, verified, can:admin, can:view-publishing, App\V2\Domains\Common\Middleware\MarkAdminScope, can:manage-publishing-status |
| GET | /v2/admin/publishing/{id}/edit | v2.admin.publishing.edit | auth, verified, can:admin, can:view-publishing, App\V2\Domains\Common\Middleware\MarkAdminScope, can:edit-publishing |
| PUT | /v2/admin/publishing/{id}/process-upload | v2.admin.publishing.process_upload | auth, verified, can:admin, can:view-publishing, App\V2\Domains\Common\Middleware\MarkAdminScope, can:manage-publishing-status |
| PUT | /v2/admin/publishing/{id}/reject | v2.admin.publishing.reject | auth, verified, can:admin, can:view-publishing, App\V2\Domains\Common\Middleware\MarkAdminScope, can:manage-publishing-status |
| PUT | /v2/admin/publishing/{id}/start-signing | v2.admin.publishing.start_signing | auth, verified, can:admin, can:view-publishing, App\V2\Domains\Common\Middleware\MarkAdminScope, can:manage-publishing-status |
| PUT | /v2/admin/publishing/{id}/start-uploading | v2.admin.publishing.start_uploading | auth, verified, can:admin, can:view-publishing, App\V2\Domains\Common\Middleware\MarkAdminScope, can:manage-publishing-status |

## Publishing v2 (artis) (7)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /v2/publishing | v2.publishing.index | auth, verified, CustomerVerified |
| GET | /v2/publishing/create | v2.publishing.create | auth, verified, CustomerVerified |
| POST | /v2/publishing/signee/{id}/resend | v2.publishing.signee.resend | auth, verified, CustomerVerified |
| GET | /v2/publishing/{id} | v2.publishing.show | auth, verified, CustomerVerified |
| DELETE | /v2/publishing/{id} | v2.publishing.destroy | auth, verified, CustomerVerified |
| PUT | /v2/publishing/{id}/cancel | v2.publishing.cancel | auth, verified, CustomerVerified |
| GET | /v2/publishing/{id}/edit | v2.publishing.edit | auth, verified, CustomerVerified |

## Release (artis, lama) (10)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /releases | releases.index | auth, verified, can:customer, CustomerVerified |
| GET | /releases/_ajax/genre/{genreid} | releases.get_subgenre | auth, verified, can:customer, CustomerVerified |
| POST | /releases/_ajax/store | releases.store | auth, verified, can:customer, CustomerVerified |
| POST | /releases/_ajax/{id}/submit | releases.submit | auth, verified, can:customer, CustomerVerified |
| GET | /releases/_ajax/{id}/tracks | releases.get_tracks | auth, verified, can:customer, CustomerVerified |
| PUT | /releases/_ajax/{id}/update | releases.update | auth, verified, can:customer, CustomerVerified |
| GET | /releases/create/{type?} | releases.create | auth, verified, can:customer, CustomerVerified |
| GET | /releases/{id} | releases.show | auth, verified, can:customer, CustomerVerified |
| DELETE | /releases/{id} | releases.destroy | auth, verified, can:customer, CustomerVerified |
| GET | /releases/{id}/edit | releases.edit | auth, verified, can:customer, CustomerVerified |

## Release v2 (admin) (9)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /v2/admin/releases | v2.admin.release.index | auth, verified, can:admin, can:view-releases, App\V2\Domains\Common\Middleware\MarkAdminScope |
| GET | /v2/admin/releases/create | v2.admin.release.create | auth, verified, can:admin, can:view-releases, App\V2\Domains\Common\Middleware\MarkAdminScope, can:create-releases |
| GET | /v2/admin/releases/{id} | v2.admin.release.show | auth, verified, can:admin, can:view-releases, App\V2\Domains\Common\Middleware\MarkAdminScope, can:view-releases-all |
| PUT | /v2/admin/releases/{id}/accept | v2.admin.release.accept | auth, verified, can:admin, can:view-releases, App\V2\Domains\Common\Middleware\MarkAdminScope, can:manage-releases-status |
| GET | /v2/admin/releases/{id}/edit | v2.admin.release.edit | auth, verified, can:admin, can:view-releases, App\V2\Domains\Common\Middleware\MarkAdminScope, can:edit-releases |
| PUT | /v2/admin/releases/{id}/reject | v2.admin.release.reject | auth, verified, can:admin, can:view-releases, App\V2\Domains\Common\Middleware\MarkAdminScope, can:manage-releases-status |
| PUT | /v2/admin/releases/{id}/review | v2.admin.release.review | auth, verified, can:admin, can:view-releases, App\V2\Domains\Common\Middleware\MarkAdminScope, can:manage-releases-status |
| PUT | /v2/admin/releases/{id}/uploading | v2.admin.release.uploading | auth, verified, can:admin, can:view-releases, App\V2\Domains\Common\Middleware\MarkAdminScope, can:manage-releases-status |
| PUT | /v2/admin/releases/{id}/verify | v2.admin.release.verify | auth, verified, can:admin, can:view-releases, App\V2\Domains\Common\Middleware\MarkAdminScope, can:manage-releases-status |

## Release v2 (artis) (4)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /v2/releases | v2.release.index | auth, verified, CustomerVerified |
| GET | /v2/releases/create | v2.release.create | auth, verified, CustomerVerified |
| GET | /v2/releases/{id} | v2.release.show | auth, verified, CustomerVerified |
| GET | /v2/releases/{id}/edit | v2.release.edit | auth, verified, CustomerVerified |

## Role dan permission (8)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /admin/user-roles | admin.user-roles.index | auth, verified, can:admin, can:view-roles |
| POST | /admin/user-roles | admin.user-roles.store | auth, verified, can:admin, can:view-roles, can:manage-roles |
| POST | /admin/user-roles/admin/store | admin.user-admin.store | auth, verified, can:admin, can:view-roles |
| DELETE | /admin/user-roles/admin/{id}/revoke | admin.user-admin.revoke | auth, verified, can:admin, can:view-roles |
| GET | /admin/user-roles/create | admin.user-roles.create | auth, verified, can:admin, can:view-roles, can:manage-roles |
| PUT | /admin/user-roles/{id} | admin.user-roles.update | auth, verified, can:admin, can:view-roles, can:manage-roles |
| DELETE | /admin/user-roles/{id} | admin.user-roles.destroy | auth, verified, can:admin, can:view-roles, can:manage-roles |
| GET | /admin/user-roles/{id}/edit | admin.user-roles.edit | auth, verified, can:admin, can:view-roles, can:manage-roles |

## Royalti artis (3)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /earnings | home.earnings | auth, verified, can:customer, CustomerVerified |
| GET | /earnings/_ajax/data | home.get_earnings_data | auth, verified, can:customer, CustomerVerified |
| POST | /earnings/export | home.export_earnings | auth, verified, can:customer, CustomerVerified |

## Tanda tangan publik (6)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /sign/invalid | sign.invalid | - |
| GET | /sign/publishing/{token} | sign.publishing.show | Publishing\SigneeToken |
| POST | /sign/publishing/{token}/approve | sign.publishing.approve | Publishing\SigneeToken |
| GET | /sign/publishing/{token}/file/{file} | sign.publishing.songwriter.documents.show | Publishing\SigneeToken |
| PUT | /sign/publishing/{token}/publisher | sign.publishing.publisher.update | Publishing\SigneeToken |
| POST | /sign/publishing/{token}/reject | sign.publishing.reject | Publishing\SigneeToken |

## Transaksi artis (2)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /transactions | settlements.index | auth, verified, can:customer, CustomerVerified |
| GET | /transactions/{id} | settlements.show | auth, verified, can:customer, CustomerVerified |

## User management (25)

| Method | URL | Name | Middleware / permission |
|---|---|---|---|
| GET | /admin/users | admin.users.index | auth, verified, can:admin, can:view-users |
| GET | /admin/users/create | admin.users.create | auth, verified, can:admin, can:view-users |
| GET | /admin/users/data/{status} | admin.users.get_data | auth, verified, can:admin, can:view-users |
| POST | /admin/users/export | admin.users.export | auth, verified, can:admin, can:view-users |
| PUT | /admin/users/identity | admin.users.identity.update | auth, verified, can:admin, can:view-users, can:edit-users |
| DELETE | /admin/users/identity | admin.users.identity.delete | auth, verified, can:admin, can:view-users, can:edit-users |
| POST | /admin/users/impersonate/stop | admin.impersonate.stop | auth, verified, can:admin, can:view-users, can:impersonate-users |
| POST | /admin/users/impersonate/{id} | admin.impersonate | auth, verified, can:admin, can:view-users, can:impersonate-users |
| GET | /admin/users/{id} | admin.users.show | auth, verified, can:admin, can:view-users |
| PUT | /admin/users/{id} | admin.users.update | auth, verified, can:admin, can:view-users, can:edit-users |
| DELETE | /admin/users/{id} | admin.users.destroy | auth, verified, can:admin, can:view-users, can:delete-users |
| GET | /admin/users/{id}/edit | admin.users.edit | auth, verified, can:admin, can:view-users, can:edit-users |
| PUT | /admin/users/{id}/feature/aggregator/disable | admin.users.aggregator.disable | auth, verified, can:admin, can:view-users, can:manage-user-features |
| PUT | /admin/users/{id}/feature/aggregator/enable | admin.users.aggregator.enable | auth, verified, can:admin, can:view-users, can:manage-user-features |
| PUT | /admin/users/{id}/feature/mcn/disable | admin.users.mcn.disable | auth, verified, can:admin, can:view-users, can:manage-user-features |
| PUT | /admin/users/{id}/feature/mcn/enable | admin.users.mcn.enable | auth, verified, can:admin, can:view-users, can:manage-user-features |
| PUT | /admin/users/{id}/feature/publishing/disable | admin.users.publishing.disable | auth, verified, can:admin, can:view-users, can:manage-user-features |
| PUT | /admin/users/{id}/feature/publishing/enable | admin.users.publishing.enable | auth, verified, can:admin, can:view-users, can:manage-user-features |
| PUT | /admin/users/{id}/rate | admin.users.update_rate | auth, verified, can:admin, can:view-users, can:edit-users |
| PUT | /admin/users/{id}/status/block | admin.users.block | auth, verified, can:admin, can:view-users, can:manage-user-status |
| PUT | /admin/users/{id}/status/notify | admin.users.notify | auth, verified, can:admin, can:view-users, can:manage-user-status |
| PUT | /admin/users/{id}/status/revision | admin.users.revision | auth, verified, can:admin, can:view-users, can:manage-user-status |
| PUT | /admin/users/{id}/status/unblock | admin.users.unblock | auth, verified, can:admin, can:view-users, can:manage-user-status |
| PUT | /admin/users/{id}/status/verify | admin.users.verify | auth, verified, can:admin, can:view-users, can:manage-user-status |
| PUT | /admin/users/{id}/status/verify_email | admin.users.verify_email | auth, verified, can:admin, can:view-users, can:manage-user-status |
