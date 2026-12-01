var config = {
    config: {
        mixins: {
            'Magento_Checkout/js/view/shipping': {
                'Mily_OohWidget/js/view/shipping-mixin': true
            },
            'Magento_Checkout/js/model/shipping-save-processor/payload-extender': {
                'Mily_OohWidget/js/model/payload-extender-mixin': true
            },
            'Magento_Checkout/js/model/place-order': {
                'Mily_OohWidget/js/model/place-order-mixin': true
            }
        }
    }
};
