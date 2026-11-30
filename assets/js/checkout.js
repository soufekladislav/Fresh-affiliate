(function ($) {
    'use strict';
    function classicUpdate(remove, button) {
        var panel = button.closest('.fresh-affiliate-checkout');
        var input = panel && panel.querySelector('.fa-credit-amount');
        var status = panel && panel.querySelector('.fa-credit-feedback');
        var amount = input ? input.value : 0;
        var buttons = panel ? panel.querySelectorAll('.fa-credit-apply, .fa-credit-remove') : [];
        if (!remove && (!amount || parseFloat(amount) <= 0)) {
            if (status) { status.textContent = 'Zadejte částku provize, kterou chcete uplatnit.'; status.style.display = 'block'; }
            return;
        }
        $(buttons).prop('disabled', true);
        if (status) { status.textContent = 'Aktualizuji slevu…'; status.style.display = 'block'; }
        $.ajax({
            url: FreshAffiliateWallet.ajaxUrl,
            method: 'POST',
            dataType: 'json',
            data: {
                action: 'fresh_affiliate_wallet',
                nonce: FreshAffiliateWallet.nonce,
                amount: amount,
                remove: remove ? 1 : 0
            }
        }).done(function (response) {
            if (!response || !response.success) {
                if (status) { status.textContent = response && response.data && response.data.message || 'Uplatnění provizí se nezdařilo.'; }
                return;
            }
            if (input) { input.value = remove ? '0' : String(response.data.amount); }
            if (status) { status.textContent = response.data.message; }
            $(document.body).trigger('update_checkout');
        }).fail(function (xhr) {
            var message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
            if (status) { status.textContent = message || 'Nepodařilo se aktualizovat slevu. Zkuste to znovu.'; }
        }).always(function () { $(buttons).prop('disabled', false); });
    }
    $(document.body).on('click', '.fa-credit-apply', function () { classicUpdate(false, this); });
    $(document.body).on('click', '.fa-credit-remove', function () { classicUpdate(true, this); });

    if (!window.wc || !window.wc.blocksCheckout || !window.wp || !window.wp.element) {
        return;
    }
    var el = window.wp.element.createElement;
    var useState = window.wp.element.useState;
    var registerCheckoutBlock = window.wc.blocksCheckout.registerCheckoutBlock;
    var extensionCartUpdate = window.wc.blocksCheckout.extensionCartUpdate;
    if (!registerCheckoutBlock || !extensionCartUpdate) {
        return;
    }
    function WalletBlock() {
        var state = useState(String(FreshAffiliateWallet.current || ''));
        var amount = state[0];
        var setAmount = state[1];
        var update = function (remove) {
            return extensionCartUpdate({ namespace: 'fresh-affiliate', data: { amount: amount, remove: !!remove } });
        };
        return el('div', { className: 'fresh-affiliate-checkout is-block' },
            el('h3', null, 'Použít provize jako slevu'),
            el('p', null, 'Dostupný zůstatek: ' + FreshAffiliateWallet.balance + ' ' + FreshAffiliateWallet.currency + '. Minimální vlastní úhrada: ' + FreshAffiliateWallet.minimumText + '.'),
            el('details', { className: 'fa-credit-info' },
                el('summary', null, 'Proč je vyžadován minimální doplatek?'),
                el('p', null, FreshAffiliateWallet.minimumInfoText)
            ),
            el('div', null,
                el('input', { type: 'number', min: '0', step: '0.01', value: amount, onChange: function (event) { setAmount(event.target.value); } }),
                el('button', { type: 'button', className: 'button elementor-button', onClick: function () { update(false); } }, 'Použít'),
                el('button', { type: 'button', className: 'button elementor-button', onClick: function () { setAmount(''); update(true); } }, 'Odebrat')
            )
        );
    }
    registerCheckoutBlock({
        metadata: { name: 'fresh-affiliate/wallet', parent: ['woocommerce/checkout-totals-block'] },
        component: WalletBlock
    });
}(jQuery));
