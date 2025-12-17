(function ($, Drupal, once) {
  'use strict';

  Drupal.behaviors.invoiceLineItems = {
    attach: function (context, settings) {
      var tables = once('invoice-line-items', 'table', context);

      tables.forEach(function (table) {
        var $table = $(table);

        // Function to calculate line item total
        function calculateLineTotal(row) {
          var $row = $(row);
          var quantity = parseFloat($row.find('input[name*="[quantity]"]').val()) || 0;
          var unitPrice = parseFloat($row.find('input[name*="[unit_price]"]').val()) || 0;
          var total = quantity * unitPrice;

          $row.find('.line-item-total').text(total.toFixed(2));

          return total;
        }

        // Function to calculate invoice subtotal
        function calculateSubtotal() {
          var subtotal = 0;
          $table.find('tbody tr').each(function () {
            subtotal += calculateLineTotal(this);
          });

          // Update subtotal display if exists
          $('.invoice-subtotal').text(subtotal.toFixed(2));

          // Calculate VAT if checkbox is checked
          var vatCheckbox = $('input[name="apply_vat[value]"]');
          if (vatCheckbox.length && vatCheckbox.is(':checked')) {
            var vatRate = 20; // Default VAT rate, could be made configurable
            var vatAmount = (subtotal * vatRate) / 100;
            var total = subtotal + vatAmount;

            $('.invoice-vat').text(vatAmount.toFixed(2));
            $('.invoice-total').text(total.toFixed(2));
          } else {
            $('.invoice-vat').text('0.00');
            $('.invoice-total').text(subtotal.toFixed(2));
          }
        }

        // Attach event listeners
        $table.on('input', 'input[name*="[quantity]"], input[name*="[unit_price]"]', function () {
          calculateSubtotal();
        });

        // Listen for VAT checkbox changes
        $('input[name="apply_vat[value]"]').on('change', function () {
          calculateSubtotal();
        });

        // Initial calculation
        calculateSubtotal();
      });
    }
  };

})(jQuery, Drupal, once);
