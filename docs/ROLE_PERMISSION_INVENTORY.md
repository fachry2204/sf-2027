# Role dan Permission Inventory

Sumber: tabel `access_roles`, `access_permissions` (dibaca saja) dan `app/Providers/AppServiceProvider.php`.

## Gate di kode

- `Gate::before`: jika `User::hasPermission($ability)` (cocok `permissions.slug` lewat role) maka diizinkan.
- `admin`: punya minimal satu role.
- `customer`: punya profile.
- `customer.verified`: profile berstatus `verified`.
- Flag per profile: `feature_aggregator`, `feature_publishing`, `feature_mcn`.

## Role

| Role | Jumlah user | Jumlah permission |
|---|---|---|
| Super Admin | 2 | 42 |
| Operator | 3 | 28 |
| Partner | 4 | 2 |
| Finance | 0 | 8 |

Role "QC", "Label", dan "Admin" tidak ada.

## Matriks

| Permission (slug) | Route yang memakai `can:` | Super Admin | Operator | Partner | Finance |
|---|---|---|---|---|---|
| broadcast | 16 | ✓ | ✓ | - | - |
| create-mcn | 0 | ✓ | - | - | - |
| create-publishing | 5 | ✓ | ✓ | - | - |
| create-releases | 5 | ✓ | ✓ | - | - |
| create-users | 0 | ✓ | ✓ | - | - |
| delete-contracts | 2 | ✓ | ✓ | - | - |
| delete-mcn | 0 | ✓ | - | - | - |
| delete-publishing | 3 | ✓ | - | - | - |
| delete-releases | 2 | ✓ | - | - | - |
| delete-reporting | 1 | ✓ | - | - | ✓ |
| delete-transactions | 2 | ✓ | - | - | ✓ |
| delete-users | 1 | ✓ | ✓ | - | - |
| download-release-files | 0 | ✓ | ✓ | - | - |
| edit-mcn | 0 | ✓ | - | - | - |
| edit-publishing | 8 | ✓ | ✓ | - | - |
| edit-releases | 5 | ✓ | ✓ | - | - |
| edit-users | 5 | ✓ | ✓ | - | - |
| generate-contracts | 3 | ✓ | ✓ | - | - |
| generate-transactions | 2 | ✓ | ✓ | - | ✓ |
| impersonate-users | 2 | ✓ | ✓ | - | - |
| manage-admins | 0 | ✓ | - | - | - |
| manage-automation | 3 | ✓ | - | - | - |
| manage-generated-transactions | 2 | ✓ | ✓ | - | ✓ |
| manage-mcn-status | 0 | ✓ | - | - | - |
| manage-publishing-status | 10 | ✓ | ✓ | - | - |
| manage-releases-status | 15 | ✓ | ✓ | - | - |
| manage-roles | 5 | ✓ | - | - | - |
| manage-user-features | 6 | ✓ | ✓ | - | - |
| manage-user-status | 6 | ✓ | ✓ | - | - |
| sign-publishing-on-behalf | 1 | ✓ | ✓ | - | - |
| upload-contracts | 3 | ✓ | ✓ | - | - |
| upload-reporting | 4 | ✓ | ✓ | - | ✓ |
| view-contracts | 0 | ✓ | ✓ | - | - |
| view-finance | 0 | - | - | - | ✓ |
| view-logging | 3 | ✓ | - | - | - |
| view-mcn | 0 | ✓ | - | - | - |
| view-publishing | 41 | ✓ | ✓ | ✓ | - |
| view-releases | 59 | ✓ | ✓ | ✓ | - |
| view-releases-all | 1 | ✓ | ✓ | - | - |
| view-reporting | 12 | ✓ | ✓ | - | ✓ |
| view-roles | 8 | ✓ | - | - | - |
| view-transactions | 0 | ✓ | ✓ | - | ✓ |
| view-users | 25 | ✓ | ✓ | - | - |

Ability di route yang bukan slug permission atau gate di atas: tidak ada.

Belum diverifikasi: pengecekan permission di dalam controller, Form Request, dan policy v2 tidak ditelusuri satu per satu. Detail middleware per route ada di `ROUTE_INVENTORY.md`.
