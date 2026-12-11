(function () {
    function initialize() {
        document.querySelectorAll('form[data-crmfund-stripe-key]').forEach(function (form) {
            var stripe = Stripe(form.getAttribute('data-crmfund-stripe-key'));
            var card = stripe.elements().create('card', { hidePostalCode: false });
            card.mount(form.querySelector('.crmfund-card-element'));

            var errBox = form.querySelector('.crmfund-card-errors');
            var submitBtn = form.querySelector('button[type="submit"]');
            var tokenField = form.elements.payment_method_token;

            form.addEventListener('submit', function (e) {
                if (tokenField.value !== '') { return; }
                e.preventDefault();
                errBox.textContent = '';
                submitBtn.disabled = true;

                var name = (form.elements.first_name.value + ' ' + form.elements.last_name.value).trim();
                stripe.createPaymentMethod({
                    type: 'card',
                    card: card,
                    billing_details: { name: name, email: form.elements.email.value.trim() }
                }).then(function (result) {
                    if (result.error) {
                        errBox.textContent = result.error.message;
                        submitBtn.disabled = false;
                    } else {
                        tokenField.value = result.paymentMethod.id;
                        form.submit();
                    }
                });
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }
})();
