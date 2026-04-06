/**
 * assets/js/purchase.js
 * FINAL FIX: All three functions (addRow, attachAutocomplete, calculateTotals) are
 * now in the global scope to ensure they are accessible from anywhere.
 * NEW: Added event listener for .copy-mrp-btn and updated addRow to leave cost_price blank.
 */

// This function adds a new row to the items table
function addRow(item = null) {
    let newRow = $($('#item_row_template').html());
    let newIndex = $('#purchase_items_body tr').length;

    newRow.find('input, select').each(function() {
        if (this.name) {
            this.name = this.name.replace(/\[\d+\]/, '[' + newIndex + ']');
        }
    });

    if (item) {
        newRow.find('.item_id').val(item.id);
        newRow.find('.product_search').val(item.item_name);
        newRow.find('.mrp').val(item.mrp || '0.00');
        // MODIFIED: Cost price is now blank by default, even when an item is selected.
        newRow.find('.cost_price').val(''); 
    }

    $('#purchase_items_body').append(newRow);
    attachAutocomplete(newRow.find('.product_search'));
}

 const purchaseTableBody = document.getElementById('purchase_items_body');
    if (purchaseTableBody && purchaseTableBody.children.length === 0) {
        addRow(); // This function already exists in purchase.js
    }
// This function attaches the autocomplete feature to a search input
function attachAutocomplete(element) {
    element.autocomplete({
        source: 'ajax_search_items.php',
        minLength: 2,
        select: function(event, ui) {
            let row = $(this).closest('tr');
            row.find('.item_id').val(ui.item.id);
            row.find('.mrp').val(ui.item.mrp);
            // MODIFIED: Cost price is not set on autocomplete select, remains blank.
            row.find('.cost_price').val(''); 
            row.find('.qty').trigger('change');
        }
    });
}

// This function calculates all totals for the form
function calculateTotals() {
    let subTotal = 0;
    let totalDiscount = 0;
    let totalGst = 0;

    $('#purchase_items_body tr').each(function() {
        let row = $(this);
        let qty = parseFloat(row.find('.qty').val()) || 0;
        let costPrice = parseFloat(row.find('.cost_price').val()) || 0;
        let discountPerc = parseFloat(row.find('.discount_percentage').val()) || 0;
        let gstPerc = parseFloat(row.find('.gst_percentage').val()) || 0;
        let mrp = parseFloat(row.find('.mrp').val()) || 0;
        let freeQty = parseFloat(row.find('.free_qty').val()) || 0;

        let totalQtyForPtr = qty + freeQty;
        let ptr = (totalQtyForPtr > 0) ? ((qty * mrp) / totalQtyForPtr) : 0;
        row.find('.ptr').val(ptr.toFixed(2));

        let baseAmount = costPrice * qty;
        let discountAmount = baseAmount * (discountPerc / 100);
        let taxableAmount = baseAmount - discountAmount;
        let gstAmount = taxableAmount * (gstPerc / 100);
        let rowAmount = taxableAmount + gstAmount;

        row.find('.row_amount').val(rowAmount.toFixed(2));

        subTotal += baseAmount;
        totalDiscount += discountAmount;
        totalGst += gstAmount;
    });

    // Calculate the total before rounding
    const calculatedTotal = subTotal - totalDiscount + totalGst;

    // Use Math.ceil to round UP to the nearest 10th
    const roundedGrandTotal = Math.ceil(calculatedTotal * 10) / 10;
    const roundOff = roundedGrandTotal - calculatedTotal;

    $('#sub_total').text(subTotal.toFixed(2));
    $('#total_discount').text(totalDiscount.toFixed(2));
    $('#total_gst').text(totalGst.toFixed(2));
    $('#total').text(calculatedTotal.toFixed(2));
    $('#round_off').text(roundOff.toFixed(2)); // This value will now always be >= 0
    $('#grand_total').text(roundedGrandTotal.toFixed(2));
}

// All event listeners and initializations must remain inside $(document).ready()
$(document).ready(function() {
    
    // --- Event Listeners ---

    $('#addRowBtn').on('click', function() {
        addRow();
    });

    $('#purchase_items_body').on('click', '.removeRowBtn', function() {
        $(this).closest('tr').remove();
        calculateTotals();
    });
    
    // NEW: Event listener for the "=" button to copy MRP to Cost Price
    $('#purchase_items_body').on('click', '.copy-mrp-btn', function() {
        let row = $(this).closest('tr');
        let mrp = row.find('.mrp').val();
        row.find('.cost_price').val(mrp).trigger('change'); // trigger change to recalculate totals
    });

    $('#purchase_items_body').on('change keyup', '.qty, .cost_price, .discount_percentage, .gst_percentage, .mrp, .free_qty', function() {
        calculateTotals();
    });
    
    $('#purchase_items_body').on('click', '.qty-btn', function() {
        const op = parseInt($(this).data('op'));
        const qtyInput = $(this).siblings('.qty');
        let currentVal = parseInt(qtyInput.val()) || 0;
        currentVal += op;
        if (currentVal < 0) {
            currentVal = 0;
        }
        qtyInput.val(currentVal).trigger('change');
    });

    // Initial calculation on page load for pre-filled forms (edit mode)
    calculateTotals();

    // Attach autocomplete to any existing product search fields on page load
    $('.product_search').each(function() {
        attachAutocomplete($(this));
    });
});

