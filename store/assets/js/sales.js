// /cloudrx/store_admin/assets/js/sales.js

document.addEventListener('DOMContentLoaded', function () {
    const itemsBody = document.getElementById('sales_items_body');
    const outOfStockModal = new bootstrap.Modal(document.getElementById('outOfStockModal'));
    const expiredWarningModal = new bootstrap.Modal(document.getElementById('expiredWarningModal'));

    function initializeAutocomplete(element) {
        $(element).autocomplete({
            source: function (request, response) {
                $.ajax({
                    url: "ajax_search_sales_items.php",
                    dataType: "json",
                    data: { term: request.term },
                    success: function (data) {
                        if (data.length === 0) {
                            response([{ label: 'No items found', value: request.term, disabled: true }]);
                        } else {
                            response(data);
                        }
                    }
                });
            },
            minLength: 2,
            select: function (event, ui) {
                if (ui.item.disabled) {
                    return false;
                }
                const row = $(this).closest('tr');
                const stock = ui.item.stock;

                if (stock.quantity <= 0) {
                    outOfStockModal.show();
                    $(this).val('');
                    return false;
                }

                const expiryDate = new Date(stock.expiry_date);
                const today = new Date();
                today.setHours(0, 0, 0, 0);

                if (expiryDate < today) {
                    expiredWarningModal.show();
                    $(this).val('');
                    return false;
                }

                row.find('.item_id').val(ui.item.item.id);
                row.find('.item_stock_id').val(stock.id);
                row.find('.batch_no').val(stock.batch_no);
                row.find('.expiry_date').val(stock.expiry_date);
                row.find('.mrp').val(stock.mrp);
                row.find('.qty').attr('max', stock.quantity);
                row.find('.discount_percentage').val(ui.item.item.default_discount_percentage || '0');
                row.find('.tax_percentage').val(ui.item.item.tax_percentage || '0');

                $(this).data('item', ui.item.item);

                toggleRestrictionIcons(row, ui.item.item);
                showItemRestrictions(ui.item.item);
                checkScheduleProductPresence();

                calculateTotals();
                return false;
            },
            focus: function(event, ui) {
                if (ui.item.disabled) {
                    return false;
                }
                event.preventDefault();
                $(this).val(ui.item.label);
            }
        }).autocomplete("instance")._renderItem = function (ul, item) {
            if (item.disabled) {
                return $("<li class='ui-state-disabled'>")
                    .append("<div>" + item.label + "</div>")
                    .appendTo(ul);
            }
            return $("<li>")
                .append("<div>" + item.label + "</div>")
                .appendTo(ul);
        };
    }

     const salesTableBody = document.getElementById('sales_items_body');
    if (salesTableBody && salesTableBody.children.length === 0) {
        addSalesRow(); // This function already exists in sales.js
    }
    
    function addRow() {
        if (document.querySelector('#sales_items_body tr:first-child td[colspan="9"]')) {
            itemsBody.innerHTML = '';
        }
        const template = document.getElementById('sales_row_template');
        const newRow = template.content.cloneNode(true);
        const newIndex = itemsBody.rows.length;
        
        newRow.querySelectorAll('[name]').forEach(el => {
            el.name = el.name.replace('[0]', `[${newIndex}]`);
        });

        itemsBody.appendChild(newRow);
        initializeAutocomplete(itemsBody.lastElementChild.querySelector('.product_search'));
    }

    function toggleRestrictionIcons(row, itemData) {
        row.find('.restriction-discount').toggle(itemData.is_discount_not_allowed == 1);
        row.find('.restriction-schedule').toggle(itemData.is_schedule_product == 1);
        row.find('.restriction-high-risk').toggle(itemData.is_high_risk_medicine == 1);
        row.find('.restriction-break-sale').toggle(itemData.is_break_sale_not_allowed == 1);
        row.find('.restriction-non-mediclaim').toggle(itemData.is_non_mediclaim_product == 1);
        row.find('.restriction-dpco').toggle(itemData.is_dpco_product == 1);
        row.find('.restriction-hazardous').toggle(itemData.is_hazardous_product == 1);
    }
    
    window.calculateTotals = function () {
        let subTotal = 0;
        let totalDiscount = 0;
        let totalTax = 0;

        itemsBody.querySelectorAll('tr').forEach(row => {
            const qty = parseFloat(row.querySelector('.qty').value) || 0;
            const mrp = parseFloat(row.querySelector('.mrp').value) || 0;
            const discountPerc = parseFloat(row.querySelector('.discount_percentage').value) || 0;
            const taxPerc = parseFloat(row.querySelector('.tax_percentage').value) || 0;
            const itemData = $(row).find('.product_search').data('item');

            if (itemData && itemData.is_discount_not_allowed == 1) {
                row.querySelector('.discount_percentage').value = 0;
            }

            const baseAmount = qty * mrp;
            const discountAmount = baseAmount * (discountPerc / 100);
            const taxableAmount = baseAmount - discountAmount;
            const taxAmount = taxableAmount * (taxPerc / 100);
            const rowAmount = taxableAmount + taxAmount;

            row.querySelector('.row_amount').value = rowAmount.toFixed(2);
            subTotal += baseAmount;
            totalDiscount += discountAmount;
            totalTax += taxAmount;
        });

        const calculatedTotal = subTotal - totalDiscount + totalTax;
        const grandTotal = Math.round(calculatedTotal);
        const roundOff = grandTotal - calculatedTotal;
        const amountPaid = parseFloat(document.getElementById('amount_paid').value) || 0;
        const balanceDue = grandTotal - amountPaid;

        document.getElementById('sub_total').textContent = subTotal.toFixed(2);
        document.getElementById('total_discount').textContent = totalDiscount.toFixed(2);
        document.getElementById('total_tax').textContent = totalTax.toFixed(2);
        document.getElementById('total').textContent = calculatedTotal.toFixed(2);
        document.getElementById('round_off').textContent = roundOff.toFixed(2);
        document.getElementById('grand_total').textContent = grandTotal.toFixed(2);
        document.getElementById('balance_due').textContent = balanceDue.toFixed(2);
    }

    document.getElementById('addSalesRowBtn').addEventListener('click', addRow);

    $(itemsBody).on('click', '.removeRowBtn', function () {
        $(this).closest('tr').remove();
        calculateTotals();
        checkScheduleProductPresence();
    });

    $(itemsBody).on('input change', '.qty, .discount_percentage, .tax_percentage', calculateTotals);
    $('#amount_paid').on('input change', calculateTotals);

    $(itemsBody).on('click', '.qty-btn', function() {
        const op = parseInt($(this).data('op'));
        const qtyInput = $(this).siblings('.qty');
        let currentQty = parseInt(qtyInput.val()) || 0;
        currentQty += op;
        if (currentQty < 1) currentQty = 1;
        
        const maxQty = parseInt(qtyInput.attr('max'));
        if (!isNaN(maxQty) && currentQty > maxQty) {
            currentQty = maxQty;
        }
        
        qtyInput.val(currentQty).trigger('change');
    });

    $('.product_search').each(function () {
        initializeAutocomplete(this);
    });

    // START: NEW/MODIFIED CODE
    const paymentMethodSelect = document.getElementById('payment_method');
    const cardDetailsSection = document.getElementById('card_transaction_details_section');
    const chargeAppliedInput = document.getElementById('card_transaction_charge_applied');
    const chargeAmountInput = document.getElementById('card_transaction_charge_amount');
    const amountPaidInput = document.getElementById('amount_paid');

    paymentMethodSelect.addEventListener('change', function() {
        const grandTotal = parseFloat(document.getElementById('grand_total').textContent) || 0;

        if (this.value === 'Card') {
            cardDetailsSection.classList.remove('d-none');
            
            if (confirm("Do you want to take 2% transaction charges?")) {
                const chargeAmount = grandTotal * 0.02;
                chargeAppliedInput.value = '1';
                chargeAmountInput.value = chargeAmount.toFixed(2);
            } else {
                chargeAppliedInput.value = '0';
                chargeAmountInput.value = '0.00';
            }
        } else {
            cardDetailsSection.classList.add('d-none');
            chargeAppliedInput.value = '0';
            chargeAmountInput.value = '0.00';
        }
    });

    amountPaidInput.addEventListener('input', function() {
        const grandTotal = parseFloat(document.getElementById('grand_total').textContent) || 0;
        let amountPaid = parseFloat(this.value);

        if (isNaN(amountPaid)) {
            return;
        }

        if (amountPaid > grandTotal) {
            this.value = grandTotal;
        }
        
        calculateTotals();
    });
    // END: NEW/MODIFIED CODE

    calculateTotals();
});