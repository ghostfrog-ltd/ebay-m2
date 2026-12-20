# GhostFrog_EbayInsights: Repeat Demand

**GhostFrog → Insights → Repeat Demand** answers "what do people keep buying?": items that sell again and
again at a steady price, rather than one-off spikes. The Opportunities ranking answers "what can I buy right
now?"; this report does not list live listings.

The module only reads GhostFrog_Ebay's tables. It never writes to them and makes no eBay API calls.

## What goes in

- **Verified sales only.** Rows come from core's `ghostfrog_ebay_comp_sales`: one per eBay item (deduped by
  item ID), with a confirmed final price. Best offers, unconfirmed prices, job lots, accessories-for and
  locked devices are already left out by core's `Eligibility` rules.
- **Working items only.** Grades A, B and C. Faulty and for-parts sales (grade F) are excluded so they never
  pull a working price down.
- **The last 90 days** (`Builder::WINDOW_DAYS`). Seller names, listing dates and unsold outcomes were only
  recorded from 28 Aug 2026, so a longer window would mix good and thin data.

One row per model key (model and variant, such as `apple-iphone-13-128gb`) and condition grade.

## Columns

| Column | Meaning |
|---|---|
| Category | The GhostFrog source the sales came from (ebay-apple, ebay-consoles…). We don't store eBay's own category for most listings. |
| Model / Variant | Core's model key. |
| Grade | Effective condition grade, A–C. |
| Score | "Keeps coming back" score, 0–100. See below. |
| Verified Sales | Verified sales in the window. |
| Weeks With a Sale | ISO weeks with at least one sale. 13 is every week. |
| Distinct Sellers | Different sellers among the sales. Blank when no sale has a seller recorded. |
| Sell-Through % | **Auctions only.** Ended auctions that sold (verified, or at an unverified price) ÷ all ended auctions. Buy It Now is left out: most Buy It Now listings that drop out of search are never checked, so their unsold side is missing and the figure would read far too high. Zero-bid auctions from the older checker (`ended_without_confirmed_sale`) count as unsold. Blank below 10 ended auctions (`Calculator::SELL_THROUGH_MIN_ENDINGS`): with a handful of endings it read 100% on two thirds of thin rows. |
| Median Days to Sell | Days from listing to sale, **Buy It Now sales only** (for an auction it only measures how long the auction ran). A relisted item restarts the clock, so this can read short. Graphics cards and CPUs have none: every sale we hold there is an auction. |
| Median Price | Median verified sale price, GBP. |
| Price Low / High | Lower and upper quartile from 8 sales; min and max below that (see the hidden Spread Basis column). |
| Spread % | (High − Low) ÷ Median. |
| Trend % | Median of the later half of the sales against the earlier half, in sale order. Blank below 6 sales. |
| Max Buy | The most you can pay and still meet the source's profit and ROI targets, worked out **exactly as the Opportunities ranking does**: core's 365-day comps median (honouring the Resale Basis setting), the source's selling fee, postage and targets, and the £5 packaging reserve. It is the price eBay shows, which already includes Buyer Protection. Blank when the ranking wouldn't value it (fewer 365-day comps than the source's minimum), or when this report's window has fewer than 5 verified sales (`Builder::MAX_BUY_MIN_SALES`), so one recent sale never gets a buy price. **0 when there is no real margin:** no price meets the targets, or Max Buy is under 25% of the resale median (`Builder::MAX_BUY_MIN_SHARE`): fees, postage and the fixed profit target eat most of the sale, and ROI would just be the target over a tiny price. |
| Profit / ROI % at Max Buy | Profit and ROI if bought at Max Buy. By construction these sit at the source's target, so they mostly confirm Max Buy. Blank when Max Buy is 0 or blank. |
| Days Covered | Days from the first to the last sale in the window. A low number means the row rests on a short stretch of data. |
| Last Rebuilt At | When the row was built. Also shown above the grid. |

Hidden by default (Columns menu): sales with a seller, ended sold/unsold counts, days-to-sell sample size,
spread basis, first and last sale.

## The score

```
score = 100 × volume^0.30 × regularity^0.25 × sellers^0.15 × sell-through^0.15 × stability^0.15

volume       = 1 − e^(−sales / 10)                         many sales
regularity   = min(1, weeks with a sale ÷ weeks in window)  spread over time, not a spike
sellers      = 1 − e^(−distinct sellers / 5)                many sellers, not one shop
sell-through = sell-through % ÷ 100                         listings actually sell
stability    = 1 ÷ (1 + spread % ÷ 100 + |trend %| ÷ 100)   steady price
```

Each part is 0–1. A weighted geometric mean means a weak part pulls the score down and a strong one can't
make up for it. When sellers or sell-through aren't known, that part counts as 0.5, so thin data lowers the
score without zeroing it. The code is `Model/Demand/Score.php` and its tests are `Test/Unit/Model/Demand`.
The same text is the Score column's tooltip and is shown above the grid.

Rough guide: a single sale scores about 20; 20+ sales across most weeks from many sellers with a steady price
score 85+.

## Refresh

- **Nightly:** cron job `ghostfrog_insights_demand_rebuild` at 03:15 in its own cron group
  (`ghostfrog_insights`, separate process).
- **Rebuild now:** the button above the grid (ACL `GhostFrog_EbayInsights::demand_rebuild`) publishes a
  message to the `ghostfrog.insights.demand.rebuild` topic (MySQL queue). Magento's cron starts the
  `ghostfrogInsightsDemandRebuild` consumer, which runs the rebuild. Nothing runs in the page request.
  Clicking again while one is waiting does nothing, and a request already covered by a rebuild that
  started after it is skipped.
- **CLI:** `bin/magento ghostfrog:insights:rebuild-demand`.

A rebuild takes a few seconds. It writes every row into `ghostfrog_ebay_insights_demand_build` (a copy of
the table), then swaps it in with a single atomic `RENAME TABLE`, so the grid is never empty or half built.
A database lock stops two rebuilds overlapping. A failure leaves the previous report in place and shows the
error above the grid.

### Becoming an indexer later

`Builder::rows()` and every `Source` query take an optional list of model keys. If full rebuilds get slow,
an `indexer.xml`/`mview.xml` indexer can subscribe to `ghostfrog_ebay_comp_sales`, collect the changed
model keys, and call `Builder::rows($now, $keys)` to replace just those rows (delete and insert by
`model_key`, which has a unique key with `condition_grade`).

## Grid

Only sources that are **enabled** in GhostFrog_Ebay's Sources show, in the rows, the Category filter and
the export. This is checked when the grid reads, so enabling or pausing a source shows at once without a
rebuild; the rebuild still covers every source.

Sortable on every column, default sort Score descending. Filters: category, grade, and ranges on every
number (use "from" for minimum sales, score, sell-through %, weeks…). The keyword search matches every
word in the model key ("iphone 13 128" finds `apple-iphone-13-128gb`); it uses LIKE rather than MySQL
full-text, which drops words under three letters such as "13". Note that keys spell out models, so search
"playstation 5", not "ps5" (which finds PS5 games). Export (CSV and Excel XML), column controls and saved
views (bookmarks) are the standard Magento ones. Access is under ACL **GhostFrog Insights → View Repeat
Demand**.

## Known data limits

- Before 28 Aug 2026 we have sale prices but no seller, listing date or unsold outcomes.
- Most model/grade pairs are thin: about two thirds have a single sale in the window. Filter on Verified Sales or Days Covered.
- Buy It Now outcomes: ~187k Buy It Now listings in the window dropped out of search and were never checked,
  so Buy It Now sell-through can't be measured.
