/** Grid column whose header shows an explanation on hover. */
define(['Magento_Ui/js/grid/columns/column'], function (Column) {
    'use strict';

    return Column.extend({
        defaults: {
            headerTmpl: 'GhostFrog_EbayInsights/grid/columns/tooltip-header',
            tooltip: ''
        }
    });
});
