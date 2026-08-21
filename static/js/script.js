// assets/js/script.js
// Custom JavaScript for EGRADEPRO

$(document).ready(function() {
    // Auto-dismiss alerts
    setTimeout(function() {
        $('.alert').alert('close');
    }, 5000);
    
    // Initialize tooltips
    $('[data-bs-toggle="tooltip"]').tooltip();
    
    // Initialize popovers
    $('[data-bs-toggle="popover"]').popover();
});

// AJAX helper functions
function ajaxRequest(url, method, data, successCallback, errorCallback) {
    $.ajax({
        url: url,
        method: method,
        data: data,
        dataType: 'json',
        success: function(response) {
            if (successCallback) successCallback(response);
        },
        error: function(xhr, status, error) {
            if (errorCallback) {
                errorCallback(xhr, status, error);
            } else {
                console.error('AJAX Error:', error);
                showToast('An error occurred. Please try again.', 'danger');
            }
        }
    });
}

// Form submission with AJAX
function submitFormAjax(formId, url, successCallback) {
    $(formId).on('submit', function(e) {
        e.preventDefault();
        
        var form = $(this);
        var formData = new FormData(this);
        var submitBtn = form.find('button[type="submit"]');
        
        // Disable button and show loading
        submitBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-2"></i>Processing...');
        
        $.ajax({
            url: url,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(response) {
                submitBtn.prop('disabled', false).html('Submit');
                
                if (response.success) {
                    showToast(response.message || 'Operation completed successfully.', 'success');
                    if (successCallback) successCallback(response);
                } else {
                    showToast(response.message || 'Operation failed.', 'danger');
                }
            },
            error: function() {
                submitBtn.prop('disabled', false).html('Submit');
                showToast('An error occurred. Please try again.', 'danger');
            }
        });
    });
}

// Load data with pagination
function loadTableData(url, containerId, page = 1, filters = {}) {
    var data = $.extend({ page: page }, filters);
    
    $.ajax({
        url: url,
        method: 'GET',
        data: data,
        success: function(response) {
            $(containerId).html(response);
        },
        error: function() {
            showToast('Failed to load data.', 'danger');
        }
    });
}

// Search with debounce
function debounceSearch(inputSelector, callback, delay = 500) {
    var timer;
    $(inputSelector).on('keyup', function() {
        clearTimeout(timer);
        timer = setTimeout(function() {
            callback();
        }, delay);
    });
}

// Export table to CSV
function exportTableToCSV(tableId, filename = 'export.csv') {
    var csv = [];
    var rows = $(tableId).find('tr');
    
    rows.each(function() {
        var row = [];
        $(this).find('th, td').each(function() {
            var text = $(this).text().trim().replace(/,/g, '');
            row.push('"' + text + '"');
        });
        csv.push(row.join(','));
    });
    
    downloadCSV(csv.join('\n'), filename);
}

function downloadCSV(csv, filename) {
    var blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' });
    var link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = filename;
    link.click();
}

// Print report
function printReport(elementId) {
    var content = document.getElementById(elementId);
    var win = window.open('', '', 'height=600,width=800');
    win.document.write('<html><head><title>Print Report</title>');
    win.document.write('<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">');
    win.document.write('</head><body>');
    win.document.write(content.innerHTML);
    win.document.write('</body></html>');
    win.document.close();
    win.print();
}

// Format number
function formatNumber(num) {
    return num.toString().replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1,');
}

// Get URL parameters
function getUrlParams() {
    var params = {};
    window.location.search.replace(/[?&]+([^=&]+)=([^&]*)/gi, function(str, key, value) {
        params[key] = decodeURIComponent(value);
    });
    return params;
}

// Show loading overlay
function showLoading() {
    var overlay = $('#loading-overlay');
    if (overlay.length === 0) {
        $('body').append('<div id="loading-overlay" class="position-fixed top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center" style="background: rgba(255,255,255,0.8); z-index: 9999;"><div class="spinner-border text-primary" style="width: 3rem; height: 3rem;" role="status"><span class="visually-hidden">Loading...</span></div></div>');
    } else {
        overlay.show();
    }
}

function hideLoading() {
    $('#loading-overlay').hide();
}

// Validate email
function isValidEmail(email) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
}

// Validate phone number
function isValidPhone(phone) {
    return /^[0-9+\-\s()]+$/.test(phone);
}

// Generate random ID
function generateId(prefix = '') {
    return prefix + Math.random().toString(36).substring(2, 11);
}

// Confirm delete
function confirmDelete(url, message = 'Are you sure you want to delete this item?') {
    if (confirm(message)) {
        $.ajax({
            url: url,
            method: 'DELETE',
            success: function(response) {
                if (response.success) {
                    showToast('Deleted successfully.', 'success');
                    location.reload();
                } else {
                    showToast(response.message || 'Delete failed.', 'danger');
                }
            },
            error: function() {
                showToast('An error occurred.', 'danger');
            }
        });
    }
}