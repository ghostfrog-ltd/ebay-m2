/**
 * Link column that shows a short "View" label instead of the full URL
 * and opens the eBay listing in a new tab.
 */
define(['Magento_Ui/js/grid/columns/link', 'mage/translate'], function (Link, $t) {
    'use strict';

    return Link.extend({
        defaults: {
            bodyTmpl: 'GhostFrog_Ebay/grid/cells/view-link'
        },

        getLabel: function (record) {
            return this.isLink(record) ? $t('View') : '';
        }
    });
});
