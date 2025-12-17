/**
 * @file
 * Handles automatic phone prefix based on selected country.
 */

(function ($, Drupal, once) {
  'use strict';

  Drupal.behaviors.businessLedgerCountryPhone = {
    attach: function (context, settings) {
      // Find the country and phone fields.
      var countryFields = once('country-phone-prefix', 'select[name="country"]', context);

      if (countryFields.length === 0) {
        return;
      }

      var $countryField = $(countryFields[0]);
      var $phoneField = $('input[name="phone[0][value]"]', context);

      if ($countryField.length && $phoneField.length) {
        // Extract calling code from country value.
        function getCallingCode(countryText) {
          if (!countryText) return '';
          var match = countryText.match(/\(\+([\d-]+)\)/);
          return match ? '+' + match[1] : '';
        }

        // Update phone field with prefix.
        function updatePhonePrefix() {
          var selectedText = $countryField.find('option:selected').text();
          var callingCode = getCallingCode(selectedText);

          if (callingCode) {
            var currentPhone = $phoneField.val();

            // Remove any existing calling code from the current value.
            var phoneWithoutPrefix = currentPhone.replace(/^\+[\d-]+\s*/, '');

            // Set new value with calling code.
            var newValue = callingCode + ' ' + phoneWithoutPrefix.trim();
            $phoneField.val(newValue.trim());

            // Store the prefix length for validation.
            $phoneField.data('prefix-length', callingCode.length + 1); // +1 for space
          }
        }

        // Prevent editing the prefix part.
        $phoneField.on('keydown', function(e) {
          var cursorPos = this.selectionStart;
          var prefixLength = $(this).data('prefix-length') || 0;

          // Prevent editing before the prefix end.
          if (cursorPos < prefixLength &&
              e.keyCode !== 9 && // Allow tab
              e.keyCode !== 37 && // Allow left arrow
              e.keyCode !== 39 && // Allow right arrow
              !e.ctrlKey && !e.metaKey) { // Allow Ctrl/Cmd shortcuts

            // Move cursor to after prefix if trying to edit before it.
            if (e.keyCode === 8 || e.keyCode === 46) { // Backspace or Delete
              e.preventDefault();
              this.setSelectionRange(prefixLength, prefixLength);
            }
          }
        });

        // Prevent pasting over the prefix.
        $phoneField.on('paste', function(e) {
          var cursorPos = this.selectionStart;
          var prefixLength = $(this).data('prefix-length') || 0;

          if (cursorPos < prefixLength) {
            e.preventDefault();
            this.setSelectionRange(prefixLength, prefixLength);
          }
        });

        // Prevent selection of prefix.
        $phoneField.on('mouseup', function() {
          var prefixLength = $(this).data('prefix-length') || 0;
          if (this.selectionStart < prefixLength) {
            this.setSelectionRange(prefixLength, this.selectionEnd);
          }
        });

        // Update prefix when country changes.
        $countryField.on('change', function() {
          updatePhonePrefix();
        });

        // Initialize on page load.
        updatePhonePrefix();
      }
    }
  };

})(jQuery, Drupal, once);