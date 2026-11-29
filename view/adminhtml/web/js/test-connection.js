/**
 * Admin "Test connection" button: asks the shop's server to open a widget session and shows the answer.
 */
define(['jquery', 'mage/translate'], function ($, $t) {
    'use strict';

    return function (config, element) {
        var button = $(element),
            result = button.siblings('.mily-ooh-test-result');

        button.on('click', function () {
            button.prop('disabled', true);
            result.text($t('Testing…'));

            $.ajax({
                url: config.url,
                type: 'POST',
                dataType: 'json',
                data: {'form_key': window.FORM_KEY}
            }).done(function (data) {
                result.text(data && data.message ? data.message : $t('No answer.'));
            }).fail(function () {
                result.text($t('The test could not run. Reload the page and try again.'));
            }).always(function () {
                button.prop('disabled', false);
            });
        });
    };
});
