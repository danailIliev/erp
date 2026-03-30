/* ========================================
   DASHBOARD CHARTS
   Chart.js wrapper за ERP Dashboard
   ======================================== */

(function() {
    'use strict';
    
    // Chart.js ще се зарежда от CDN или локално
    // За production трябва да се свали Chart.js локално
    
    window.DashboardCharts = {
        // Sales chart
        createSalesChart: function(canvasId, data) {
            const ctx = document.getElementById(canvasId);
            if (!ctx) return null;
            
            return new Chart(ctx, {
                type: 'line',
                data: {
                    labels: data.labels || [],
                    datasets: [{
                        label: 'Продажби (€)',
                        data: data.values || [],
                        borderColor: '#f59e0b',
                        backgroundColor: 'rgba(245, 158, 11, 0.1)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            mode: 'index',
                            intersect: false,
                            callbacks: {
                                label: function(context) {
                                    return '€' + context.parsed.y.toFixed(2);
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return '€' + value.toLocaleString();
                                }
                            }
                        }
                    }
                }
            });
        },
        
        // Orders status chart
        createOrdersChart: function(canvasId, data) {
            const ctx = document.getElementById(canvasId);
            if (!ctx) return null;
            
            return new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: data.labels || ['Чакащи', 'В процес', 'Готови', 'Доставени'],
                    datasets: [{
                        data: data.values || [0, 0, 0, 0],
                        backgroundColor: [
                            '#f59e0b', // amber
                            '#3b82f6', // blue
                            '#10b981', // green
                            '#6b7280'  // gray
                        ],
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
        },
        
        // Production chart
        createProductionChart: function(canvasId, data) {
            const ctx = document.getElementById(canvasId);
            if (!ctx) return null;
            
            return new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: data.labels || [],
                    datasets: [{
                        label: 'Произведени (хил.)',
                        data: data.values || [],
                        backgroundColor: '#1e3a5f',
                        borderRadius: 4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return value.toLocaleString();
                                }
                            }
                        }
                    }
                }
            });
        },
        
        // Revenue vs Cost chart
        createRevenueChart: function(canvasId, data) {
            const ctx = document.getElementById(canvasId);
            if (!ctx) return null;
            
            return new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: data.labels || [],
                    datasets: [
                        {
                            label: 'Приходи',
                            data: data.revenue || [],
                            backgroundColor: '#10b981',
                            borderRadius: 4
                        },
                        {
                            label: 'Разходи',
                            data: data.cost || [],
                            backgroundColor: '#ef4444',
                            borderRadius: 4
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return '€' + value.toLocaleString();
                                }
                            }
                        }
                    }
                }
            });
        },
        
        // Top clients chart
        createTopClientsChart: function(canvasId, data) {
            const ctx = document.getElementById(canvasId);
            if (!ctx) return null;
            
            return new Chart(ctx, {
                type: 'horizontalBar',
                data: {
                    labels: data.labels || [],
                    datasets: [{
                        label: 'Продажби (€)',
                        data: data.values || [],
                        backgroundColor: '#f59e0b',
                        borderRadius: 4
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        x: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return '€' + value.toLocaleString();
                                }
                            }
                        }
                    }
                }
            });
        }
    };
    
    // Auto-initialize charts if data-chart attribute exists
    function autoInitCharts() {
        const chartElements = document.querySelectorAll('[data-chart]');
        
        chartElements.forEach(canvas => {
            const chartType = canvas.dataset.chart;
            const dataScript = document.getElementById(canvas.dataset.chartData);
            
            if (!dataScript) return;
            
            try {
                const data = JSON.parse(dataScript.textContent);
                
                switch(chartType) {
                    case 'sales':
                        DashboardCharts.createSalesChart(canvas.id, data);
                        break;
                    case 'orders':
                        DashboardCharts.createOrdersChart(canvas.id, data);
                        break;
                    case 'production':
                        DashboardCharts.createProductionChart(canvas.id, data);
                        break;
                    case 'revenue':
                        DashboardCharts.createRevenueChart(canvas.id, data);
                        break;
                    case 'clients':
                        DashboardCharts.createTopClientsChart(canvas.id, data);
                        break;
                }
            } catch (e) {
                console.error('Failed to initialize chart:', e);
            }
        });
    }
    
    // Initialize when Chart.js is loaded
    if (typeof Chart !== 'undefined') {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', autoInitCharts);
        } else {
            autoInitCharts();
        }
    } else {
        console.warn('Chart.js not loaded. Charts will not be displayed.');
    }
})();
