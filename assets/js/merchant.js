(function () {
    'use strict';

    var root = document.querySelector('.fresh-affiliate-merchant');
    if (!root) {
        return;
    }

    var storageKey = 'freshAffiliateMerchantCart:' + window.location.origin + ':' + (root.dataset.user || '0');
    var cart = {};
    try {
        cart = JSON.parse(window.localStorage.getItem(storageKey) || '{}') || {};
    } catch (error) {
        cart = {};
    }
    if (root.dataset.clearCart === 'yes') {
        cart = {};
        window.localStorage.removeItem(storageKey);
    }

    var itemsBox = root.querySelector('.fa-merchant-cart-items');
    var totalBox = root.querySelector('.fa-merchant-cart-total');
    var form = root.querySelector('.fa-merchant-order-form');
    var payload = form ? form.querySelector('[name="merchant_cart"]') : null;
    var customer = form ? form.querySelector('[name="lifetime_customer_id"]') : null;
    var submit = form ? form.querySelector('.fa-merchant-submit') : null;
    var address = form ? form.querySelector('.fa-merchant-address') : null;
    var dock = root.querySelector('.fa-merchant-cart-dock');
    var dockText = root.querySelector('.fa-merchant-cart-dock-text');
    var currency = root.dataset.currency || 'CZK';
    var formatter;
    try {
        formatter = new Intl.NumberFormat(document.documentElement.lang || 'cs-CZ', {style: 'currency', currency: currency});
    } catch (error) {
        formatter = {format: function (value) { return value.toFixed(2) + ' ' + currency; }};
    }

    function save() {
        window.localStorage.setItem(storageKey, JSON.stringify(cart));
    }

    function lines() {
        return Object.keys(cart).map(function (key) { return cart[key]; }).filter(function (line) {
            return line && line.id && line.qty > 0;
        });
    }

    function render() {
        if (!itemsBox || !payload) {
            return;
        }
        var selected = lines();
        itemsBox.innerHTML = '';
        var total = 0;
        if (!selected.length) {
            var empty = document.createElement('p');
            empty.className = 'fa-empty';
            empty.textContent = 'Košík je zatím prázdný.';
            itemsBox.appendChild(empty);
        }
        selected.forEach(function (line) {
            total += Number(line.price || 0) * Number(line.qty || 0);
            var row = document.createElement('div');
            row.className = 'fa-merchant-cart-line';
            var text = document.createElement('span');
            text.textContent = line.qty + '× ' + line.name;
            var price = document.createElement('strong');
            price.textContent = formatter.format(Number(line.price || 0) * Number(line.qty || 0));
            var remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'fa-merchant-remove';
            remove.dataset.id = line.id;
            remove.setAttribute('aria-label', 'Odebrat produkt');
            remove.textContent = '×';
            row.appendChild(text);
            row.appendChild(price);
            row.appendChild(remove);
            itemsBox.appendChild(row);
        });
        payload.value = JSON.stringify(selected.map(function (line) { return {id: line.id, qty: line.qty}; }));
        if (totalBox) {
            totalBox.textContent = selected.length ? 'Orientační součet produktů: ' + formatter.format(total) : '';
        }
        if (dock) {
            dock.hidden = !selected.length;
        }
        if (dockText) {
            var quantity = selected.reduce(function (sum, line) { return sum + Number(line.qty || 0); }, 0);
            dockText.textContent = quantity + (quantity === 1 ? ' položka' : (quantity > 1 && quantity < 5 ? ' položky' : ' položek')) + ' · ' + formatter.format(total);
        }
        if (submit) {
            submit.disabled = !selected.length || !customer || !customer.value;
        }
    }

    root.addEventListener('click', function (event) {
        var add = event.target.closest('.fa-merchant-add-button');
        if (add) {
            var card = add.closest('.fa-merchant-product');
            var variation = card.querySelector('.fa-merchant-variation');
            var option = variation ? variation.options[variation.selectedIndex] : null;
            if (variation && !variation.value) {
                window.alert('Nejprve vyberte variantu produktu.');
                return;
            }
            var id = variation ? variation.value : card.dataset.productId;
            var name = variation ? option.dataset.name : card.dataset.name;
            var price = Number(variation ? option.dataset.price : card.dataset.price) || 0;
            var qty = Math.max(1, Math.min(99, parseInt(card.querySelector('.fa-merchant-qty').value, 10) || 1));
            if (cart[id]) {
                qty = Math.min(99, Number(cart[id].qty) + qty);
            }
            cart[id] = {id: Number(id), name: name, price: price, qty: qty};
            save();
            render();
            add.textContent = 'Přidáno';
            window.setTimeout(function () { add.textContent = 'Přidat'; }, 1000);
        }
        var remove = event.target.closest('.fa-merchant-remove');
        if (remove) {
            delete cart[remove.dataset.id];
            save();
            render();
        }
    });

    if (customer) {
        customer.addEventListener('change', function () {
            var option = customer.options[customer.selectedIndex];
            address.textContent = customer.value && option.dataset.address ? 'Fakturační adresa: ' + option.dataset.address + '. Údaje nelze v této objednávce měnit.' : 'Fakturační údaje se načtou z účtu zákazníka a obchodník je nemůže měnit.';
            render();
        });
    }

    if (form) {
        form.addEventListener('submit', function (event) {
            render();
            if (!lines().length || !customer.value) {
                event.preventDefault();
                return;
            }
            if (!window.confirm('Objednávka bude závazně vytvořena pod účtem vybraného zákazníka. Pokračovat?')) {
                event.preventDefault();
            } else {
                submit.disabled = true;
                submit.textContent = 'Vytvářím objednávku…';
            }
        });
    }

    render();
}());
