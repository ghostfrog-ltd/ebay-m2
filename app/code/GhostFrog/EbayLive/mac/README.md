# Texts for Live Trading's picks

Magento runs in a container, which cannot reach Messages. `texts.py` runs on the Mac, takes each text from Magento
and sends it as an iMessage, which is free. It never sends an SMS.

- It listens on this Mac only (`127.0.0.1:47810`).
- It only ever texts the one recipient it was installed with, at most 20 times an hour.
- The recipient is kept in `~/Library/Application Support/ghostfrog-ebay-live/config.json`, not in this repository.

## Install or update

Messages must be signed in to iMessage.

    sh app/code/GhostFrog/EbayLive/mac/install.sh you@example.com

The first text makes macOS ask whether Python may control Messages: click Allow. Then switch on **Stores →
Configuration → GhostFrog → Live Trading → Messages → Text for Each Pick**.

When texts stop getting through, Live's dashboard and hourly email say so. The log is
`~/Library/Logs/ghostfrog-ebay-live-texts.log`.

## Remove

    launchctl bootout gui/$(id -u)/com.ghostfrog.ebay-live.texts
    rm ~/Library/LaunchAgents/com.ghostfrog.ebay-live.texts.plist
    rm -r ~/Library/Application\ Support/ghostfrog-ebay-live
