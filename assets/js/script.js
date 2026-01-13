// Global JavaScript Functions

// Auto-hide alerts after 5 seconds
document.addEventListener('DOMContentLoaded', function() {
    // Auto-hide alerts
    setTimeout(function() {
        const alerts = document.querySelectorAll('.alert:not(.alert-permanent)');
        alerts.forEach(alert => {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);

    // Password toggle
    const togglePassword = document.querySelector('.toggle-password');
    if (togglePassword) {
        togglePassword.addEventListener('click', function() {
            const password = document.querySelector('#password');
            const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
            password.setAttribute('type', type);
            this.classList.toggle('bi-eye');
            this.classList.toggle('bi-eye-slash');
        });
    }

    // Form validation
    const forms = document.querySelectorAll('.needs-validation');
    Array.from(forms).forEach(form => {
        form.addEventListener('submit', event => {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add('was-validated');
        }, false);
    });

    // Real-time status updates
    if (window.location.pathname.includes('track.php')) {
        setInterval(updateRequestStatus, 30000); // Update every 30 seconds
    }

    // Print functionality
    window.printRequest = function(requestId) {
        const printContent = document.getElementById('print-content-' + requestId).innerHTML;
        const printWindow = window.open('', '_blank');
        printWindow.document.write(`
            <html>
                <head>
                    <title>Print Request</title>
                    <style>
                        body { font-family: Arial, sans-serif; }
                        .container { max-width: 800px; margin: 0 auto; }
                        .header { text-align: center; border-bottom: 2px solid #000; padding-bottom: 20px; }
                        .details { margin: 20px 0; }
                        .footer { margin-top: 50px; text-align: center; }
                        @media print {
                            .no-print { display: none; }
                        }
                    </style>
                </head>
                <body>
                    <div class="container">
                        ${printContent}
                    </div>
                </body>
            </html>
        `);
        printWindow.document.close();
        printWindow.print();
    };
});

// Update request status
function updateRequestStatus() {
    const requestId = document.getElementById('request-id').value;
    
    fetch(`../api/get_status.php?id=${requestId}`)
        .then(response => response.json())
        .then(data => {
            if (data.status) {
                document.getElementById('current-status').innerHTML = getStatusBadge(data.status);
                document.getElementById('status-text').innerText = data.status;
                
                // Update timeline
                if (data.logs) {
                    updateTimeline(data.logs);
                }
            }
        })
        .catch(error => console.error('Error:', error));
}

// Get status badge HTML
function getStatusBadge(status) {
    const badges = {
        'pending': '<span class="badge bg-warning">Pending</span>',
        'approved': '<span class="badge bg-info">Approved</span>',
        'processing': '<span class="badge bg-primary">Processing</span>',
        'ready': '<span class="badge bg-success">Ready</span>',
        'released': '<span class="badge bg-secondary">Released</span>',
        'rejected': '<span class="badge bg-danger">Rejected</span>'
    };
    return badges[status] || '<span class="badge bg-secondary">Unknown</span>';
}

// Update timeline
function updateTimeline(logs) {
    const timeline = document.getElementById('request-timeline');
    if (timeline) {
        timeline.innerHTML = logs.map(log => `
            <div class="timeline-item">
                <div class="timeline-icon bg-${getStatusColor(log.status)}">
                    <i class="bi ${getStatusIcon(log.status)}"></i>
                </div>
                <div class="timeline-content">
                    <h6 class="mb-1">${log.status.toUpperCase()}</h6>
                    <p class="text-muted mb-1">${log.remarks || 'No remarks'}</p>
                    <small class="text-muted">${formatDate(log.created_at)}</small>
                </div>
            </div>
        `).join('');
    }
}

// Get status color
function getStatusColor(status) {
    const colors = {
        'pending': 'warning',
        'approved': 'info',
        'processing': 'primary',
        'ready': 'success',
        'released': 'secondary',
        'rejected': 'danger'
    };
    return colors[status] || 'secondary';
}

// Get status icon
function getStatusIcon(status) {
    const icons = {
        'pending': 'bi-clock',
        'approved': 'bi-check-circle',
        'processing': 'bi-gear',
        'ready': 'bi-box',
        'released': 'bi-check2-all',
        'rejected': 'bi-x-circle'
    };
    return icons[status] || 'bi-question-circle';
}

// Format date
function formatDate(dateString) {
    const date = new Date(dateString);
    return date.toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });
}

// Calculate fee
function calculateFee() {
    const documentId = document.getElementById('document_id').value;
    const quantity = document.getElementById('quantity').value;
    
    if (documentId && quantity) {
        fetch(`../api/get_document_fee.php?id=${documentId}`)
            .then(response => response.json())
            .then(data => {
                if (data.fee) {
                    const total = data.fee * quantity;
                    document.getElementById('fee-display').innerText = `₱${total.toFixed(2)}`;
                    document.getElementById('total-fee').value = total;
                }
            });
    }
}

// Generate QR Code
function generateQRCode(text, elementId) {
    const qrcode = new QRCode(document.getElementById(elementId), {
        text: text,
        width: 128,
        height: 128,
        colorDark : "#000000",
        colorLight : "#ffffff",
        correctLevel : QRCode.CorrectLevel.H
    });
}

// Export to Excel
function exportToExcel(tableId, filename) {
    const table = document.getElementById(tableId);
    const wb = XLSX.utils.table_to_book(table, {sheet: "Sheet1"});
    XLSX.writeFile(wb, filename + '.xlsx');
}

// Export to PDF
function exportToPDF(elementId, filename) {
    const element = document.getElementById(elementId);
    html2pdf().from(element).save(filename);
}

// Search functionality
function searchTable(tableId) {
    const input = document.getElementById('search-input');
    const filter = input.value.toUpperCase();
    const table = document.getElementById(tableId);
    const tr = table.getElementsByTagName('tr');

    for (let i = 1; i < tr.length; i++) {
        let td = tr[i].getElementsByTagName('td');
        let found = false;
        for (let j = 0; j < td.length; j++) {
            if (td[j].innerHTML.toUpperCase().indexOf(filter) > -1) {
                found = true;
                break;
            }
        }
        tr[i].style.display = found ? '' : 'none';
    }
}

// Confirm delete
function confirmDelete(message) {
    return confirm(message || 'Are you sure you want to delete this item?');
}

// Copy to clipboard
function copyToClipboard(text) {
    navigator.clipboard.writeText(text).then(() => {
        alert('Copied to clipboard!');
    });
}

// Toggle sidebar on mobile
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    sidebar.classList.toggle('show');
}

// Initialize tooltips
document.addEventListener('DOMContentLoaded', function() {
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function(tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });

    // Initialize popovers
    const popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
    popoverTriggerList.map(function(popoverTriggerEl) {
        return new bootstrap.Popover(popoverTriggerEl);
    });
});