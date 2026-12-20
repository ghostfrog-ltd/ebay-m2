# GhostFrog_Youtube: which topics

Shows what people are watching on YouTube now and which topics do far better than usual, so the choice of what to
make rests on demand. **GhostFrog → YouTube**: Popular Now, Outliers, Rising, Channels, Ideas.
`GhostFrog_YoutubeStudio` turns an idea into a video.

## Setting up

1. **API key.** In [Google Cloud](https://console.cloud.google.com) make one project, enable *YouTube Data API v3*,
   then Credentials → Create credentials → API key, and restrict the key to that API. Paste it into
   GhostFrog → YouTube → Configuration → YouTube API.
2. **Analytics amendment.** YouTube does not allow scores worked out from its data, or counts kept for more than 30
   days, unless you accept its [analytics amendment](https://developers.google.com/youtube/terms/derived-metrics-policy)
   through [this form](https://support.google.com/youtube/contact/yt_api_form) (Analytics & Reporting). Set
   *Analytics Amendment Accepted* to Yes once that is done. Until then counts are collected but nothing is scored.
3. **First run.** Cron does everything from here. To start at once: `bin/magento ghostfrog:youtube:collect`.
4. Popular Now fills on the first run. Outliers, Rising and Ideas need the amendment.

## How it works

| Job | When | What |
|---|---|---|
| stats | hourly | Refreshes videos that are due: every 6 hours in their first 14 days, daily to 90 days, weekly after. Keeps a snapshot each time. |
| uploads | every 6 hours | Reads each channel's uploads playlist for new videos, and makes any popular searches still owed. |
| daily | 03:40 UTC | Removes stale data, refreshes channels, makes the day's popular searches, scores everything again. |
| weekly_ideas | Monday 06:00 UTC | Asks Claude for five ideas per area. |

All run in the `ghostfrog_youtube` cron group and take one lock, so they never overlap. Without a key they do nothing.

- **Usual views**: the median of a channel's last 30 videos of the same format, at least 7 days old. Needs 5.
- **Times usual** (outlier score): a video's views over that, once it is 7 days old. 3 or more is an outlier.
- **Views an hour**: at the last reading in a video's first 48 hours. Needs one at least 3 hours in.
- **Shorts** are told from long videos by length (up to 3 minutes) and upright shape.

**Popular Now** needs no amendment, because it only shows YouTube's own counts. Six broad areas (`AddAreas`; the code
and tables call them niches) are each searched once a day, over the last 7 and the last 30 days: 12 searches. A search
asks one YouTube category for "why|how" by most views, 4 to 20 minutes long. History has no category, so it is searched
by name. Without those limits the results are adverts, famous channels and Shorts. A video is kept when its maker says
it is in English, its title is in Latin letters and its channel has at most 100,000 subscribers (Configuration), until
it is 30 days old. Hindi videos marked as English get through. Excluding a channel on the Channels page takes its videos
off Popular Now too.

The channels behind popular videos are followed, up to 40 an area, so their other videos can be scored. Once an area is
full, channels found this way with nothing popular for 30 days make way for new ones. Ones added by hand stay.

## Limits it keeps to

- The [privacy policy](docs/PRIVACY.md) and [terms](docs/TERMS.md) that YouTube asks for are linked from every page. Keep
  them true: change them with the code whenever what is collected, shared or kept changes.
- YouTube gives 10,000 units and 100 searches a day, reset at midnight Pacific time. Our own lower limits are in
  Configuration.
- Anything from the API that has not been refreshed for 28 days is deleted. Idea reports keep video IDs, never titles.
- Claude uses Shadow Trading's key unless it has its own, and stops at the monthly budget in Configuration, because
  Shadow cannot bid once the shared credit runs out.

`bin/magento ghostfrog:youtube:demo` loads made-up channels to try the pages with; `--remove` takes them out again.
