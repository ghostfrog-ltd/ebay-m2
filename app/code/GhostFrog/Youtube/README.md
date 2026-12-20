# GhostFrog_Youtube: which niche, which topics

Follows YouTube channels in a few candidate niches and shows which topics do far better than usual, so the choice
of what to make rests on demand. **GhostFrog → YouTube**: Niches, Outliers, Rising, Channels, Ideas.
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
4. Give it seven days before comparing niches. Remove the demo data with the button on any page.

## How it works

| Job | When | What |
|---|---|---|
| stats | hourly | Refreshes videos that are due: every 6 hours in their first 14 days, daily to 90 days, weekly after. Keeps a snapshot each time. |
| uploads | every 6 hours | Reads each channel's uploads playlist for new videos. |
| daily | 03:40 UTC | Removes stale data, refreshes channels, searches for new ones, scores everything again. |
| weekly_ideas | Monday 06:00 UTC | Asks Claude for five ideas per active niche. |

All run in the `ghostfrog_youtube` cron group and take one lock, so they never overlap. Without a key they do nothing.

- **Usual views**: the median of a channel's last 30 videos of the same format, at least 7 days old. Needs 5.
- **Times usual** (outlier score): a video's views over that, once it is 7 days old. 3 or more is an outlier.
- **Views an hour**: at the last reading in a video's first 48 hours. Needs one at least 3 hours in.
- **Open score**: adds up a niche's outliers from small channels (up to 50,000 subscribers) over 90 days. Each is worth
  1 ÷ (1 + decent recent videos from other channels on the same topic). Topics match on two shared title words, so it
  is a rough guide, not a measurement.
- **Shorts** are told from long videos by length (up to 3 minutes) and upright shape.

Discovery finds channels through videos that are already popular, so every niche looks a little better than it is. That
does not matter for comparing them, but add ordinary channels by hand (Channels page) for a fairer picture.

## Limits it keeps to

- The [privacy policy](docs/PRIVACY.md) and [terms](docs/TERMS.md) that YouTube asks for are linked from every page. Keep
  them true: change them with the code whenever what is collected, shared or kept changes.
- YouTube gives 10,000 units and 100 searches a day, reset at midnight Pacific time. Our own lower limits are in
  Configuration.
- Anything from the API that has not been refreshed for 28 days is deleted. Idea reports keep video IDs, never titles.
- Claude uses Shadow Trading's key unless it has its own, and stops at the monthly budget in Configuration, because
  Shadow cannot bid once the shared credit runs out.

`bin/magento ghostfrog:youtube:demo` loads made-up channels to try the pages with; `--remove` takes them out again.
