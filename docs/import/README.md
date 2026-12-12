# Adding many products at once (CSV import)

This uses WooCommerce's own importer (wp-admin → **Products → Import**). It needs no extra plugin.
Tested with WooCommerce 11.3.1: 650 rows (450 products, 200 bag sizes) imported in 45 seconds with
every column recognised automatically.

Files in this folder:

| File | What it is |
|---|---|
| `products-template.csv` | Start here. Correct column headings plus 4 example rows (delete them). |
| `allowed-values.md` | Exact category names, brands, bird stages and feed forms to copy from. |

## The steps

1. **Fill in a copy of the template** in Excel or Google Sheets. One row per product. For products sold in
   sizes (feeds), add one row for the product and one row for each size (see "Sizes" below).
2. **Save as CSV UTF-8.** In Excel choose *CSV UTF-8 (comma delimited)*. In Google Sheets use
   *File → Download → Comma-separated values*.
3. **Send the file to Claude to check.** The checker lists any problems with their row numbers, for
   example a misspelt category (which would otherwise create a new, empty category in the shop), a
   price written as "₱1,250", a repeated SKU, or a size row whose main product is missing.
   Fix them and check again until it says **READY**.
4. **Import:** wp-admin → Products → **Import** → choose the file → **Continue** → leave the column
   matching as it is → **Run the importer**. When it finishes, read the summary. Any rows that failed
   are listed with the reason. Fix those rows and import only them again.
5. **Review the drafts.** New products always come in as **drafts**, so shoppers can't see them yet.
   In Products, use the **"All import batches"** dropdown and choose this file's batch to see only
   these products. Check a few, then select them and choose **Edit → Status: Published**.

**Undo a batch:** Products → choose the batch in the dropdown → **Filter** → tick the box at the top to
select all → **Bulk actions: Move to Trash** → Apply. Their sizes go to the Trash too, and
**Trash → Restore** brings everything back.

## Columns

| Column | Fill in | Example |
|---|---|---|
| Type | `simple` (one version), `variable` (comes in sizes), `variation` (one size) | `simple` |
| SKU | Your unique code for the item. Letters, numbers, `-` `_` `.` only. Every row, including each size, needs a different SKU. Later price updates find products by SKU. | `BMEG-INT2000-25KG` |
| Name | Product name as shoppers see it. Leave it empty on `variation` rows. | `B-MEG Integra 2000` |
| Published | Always `-1` (draft). | `-1` |
| Short description | One or two short lines shown next to the price. | `Grower feed. Pellet.` |
| Description | Longer text. Simple formatting is allowed (`<strong>`, `<ul><li>`). | |
| Categories | Copy exactly from `allowed-values.md`, as `Department > Subcategory`. | `Poultry & Farm Supplies > Gamefowl Feeds` |
| Brands | Brand name. A new brand is created automatically, and the checker reminds you to check its spelling. | `B-MEG` |
| Regular price | Pesos, number only: no ₱, no commas. Leave it empty on `variable` rows. | `1250` or `1250.50` |
| Sale price | Optional, lower than the regular price. | `1150` |
| In stock? | `1` in stock, `0` out of stock. | `1` |
| Stock | Quantity, if you want stock tracked. Empty means not tracked. | `40` |
| Weight (kg) | Shipping weight in kilograms, number only. | `25` |
| Images | Photo links, separated by commas; the first is the main photo. See "Photos". | |
| Parent | Only on `variation` rows: the SKU of the main product. | `BMEG-INT2000` |
| Attribute 1–3 name / value(s) / visible / global | Product details used by the shop filters. See "Sizes" and `allowed-values.md`. Set **global** to `1` and **visible** to `1`. | `Bird Stage` / `Grower` / `1` / `1` |
| Supplier | The supplier's **username** (Dokan → Vendors), on simple and main (`variable`) rows only; sizes follow their main product. Leave empty to keep the product with the store. A username that is not a supplier stops that row with a message. Every change is in WooCommerce → Supplier review → Change log. | `test-supplier-alpha` |
| Supplier cost | What the supplier is paid per item, pesos as a number only. On simple and **size** (`variation`) rows, not on main rows of products with sizes. Optional. It replaces the approved cost and is logged as "Cost set by admin" (note "import"); it applies to new orders only. | `700` or `700.50` |
| Meta: _sm_import_batch | The same tag on every row of a file: lower-case letters, numbers and dashes. It lets you find or undo this import later. | `2026-12-feeds-1` |

Hidden fields for prices, costs or suppliers (for example `Meta: _price`, `Meta: _supermall_cost`,
`Meta: _dokan_vendor_id`) are refused by the checker: use the columns above, so changes are checked and logged.
The same two columns appear in **Products → Export**, so an exported file can be edited and imported back.

### Sizes (bag sizes, and later colours etc.)

- The **main row** (`variable`) has the name, category, brand and descriptions, and lists every size in
  Attribute 1: name `Bag Size`, value(s) `1 kg, 25 kg`.
- Below it, **one `variation` row per size**: its own SKU, Parent = the main row's SKU, its own price, stock
  and weight, and Attribute 1 = `Bag Size` with just that one size, e.g. `25 kg`.
- Write sizes in **kilograms** the same way every time (`0.5 kg`, `1 kg`, `25 kg`). The shop sorts them
  by number.
- Bird Stage and Feed Form go on the main row as Attribute 2 and 3 (see the template).

### Photos

The most reliable way:

1. Upload the photos first in wp-admin → **Media → Add New**. You can drag many at once.
2. Copy each photo's link (click the photo → **Copy URL to clipboard**) into the Images column.

The importer then uses the photo already on the site. Links to photos on other websites also work, but if
one can't be downloaded, **that product is skipped**, not half-imported. Only use photos you have the
right to use, such as your own or the brand's or supplier's official photos with their permission.

### Commas inside a value

A comma separates values (several categories, several photos). If a name itself contains a comma, write
it as `\,`. `allowed-values.md` already shows those names this way, e.g.
`Books\, Office & School > Books`.

## Changing prices or stock later (update file)

1. Make a file with just the **SKU** column and the columns you want to change, e.g. `SKU, Regular price,
   Stock`. Leave out Published and anything you are not changing.
2. Send it to Claude to check ("update" check).
3. Products → Import → choose the file → tick **"Update existing products"** → Continue → Run.

**An empty cell erases that value.** For example, an empty Sale price ends the sale, and an empty Stock
turns stock tracking off. The checker warns about every empty cell. It refuses empty prices, names and
categories, because those would break the products.

## The 5 Integra products already on the site

B-MEG Integra 1000–4000 already exist (IDs 29–33) as single products without prices. To give them bag
sizes, they must be converted, not imported again, or they would be duplicated. Once you have the
sizes and prices, send them to Claude, who will prepare that file (it uses the product IDs) and check it
with you before anything changes.

## For developers

- Checker: `php scripts/check-import.php FILE.csv [--mode=new|update]` (exit code 1 when there are
  errors). Code: `plugins/supermall-core/src/Import/`; tests: `tests/unit/ImportCheckerTest.php`.
- `allowed-values.md` is generated by `php scripts/import-reference.php` from `CategoryTree` and migration
  0006. A unit test fails if it is out of date.
- Local test data: `docker/seed/make-import-test-csv.php`, `verify-import.php`, `delete-import-batch.php`.
- The checker validates against the names in code; migrations never rename existing categories. Live was
  read on 2026-12-09: 133 categories, the same count as the code, including the names that differed on the
  local copy. If categories are renamed in wp-admin, update `CategoryTree` too, or imports will create
  duplicates (seen locally).
