document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('add-rule-button').addEventListener('click', function(e) {
        e.preventDefault();
        var container = document.getElementById('transform-redirect-rules-container');
        var ruleNumber = container.querySelectorAll('tr').length + 1;
        var newRow = document.createElement('tr');
        newRow.innerHTML = `
            <th scope="row">Rule ${ruleNumber}</th>
            <td>
                <input type="text" name="gr_redirect_rules[country_code][]" placeholder="Country Codes (e.g., SA, AE)">
                <input type="text" name="gr_redirect_rules[url][]" placeholder="URL">
                <button class="remove-rule-button button button-link-delete" type="button">Remove</button>
            </td>
        `;
        container.appendChild(newRow);
    });

    document.getElementById('transform-redirect-rules-container').addEventListener('click', function(e) {
        if (e.target && e.target.classList.contains('remove-rule-button')) {
            e.target.closest('tr').remove();
        }
    });
});
