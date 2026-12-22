document.addEventListener('DOMContentLoaded', function () {

    // Chart Global Configuration

    Chart.defaults.color = '#8491a7';
    Chart.defaults.borderColor = '#253044';


    // Response Time Chart

    const responseCanvas = document.getElementById('responseChart');

    if (responseCanvas) {

        new Chart(responseCanvas, {

            type: 'line',

            data: {

                labels: [
                    '00:00',
                    '02:00',
                    '04:00',
                    '06:00',
                    '08:00',
                    '10:00',
                    '12:00',
                    '14:00',
                    '16:00',
                    '18:00',
                    '20:00',
                    '22:00'
                ],

                datasets: [{

                    label: 'Response Time (ms)',

                    data: [
                        180,
                        210,
                        195,
                        230,
                        175,
                        260,
                        220,
                        245,
                        190,
                        215,
                        185,
                        245
                    ],

                    borderColor: '#4d8dff',

                    backgroundColor: 'rgba(77,141,255,0.12)',

                    fill: true,

                    tension: 0.4,

                    pointRadius: 3,

                    pointBackgroundColor: '#4d8dff'

                }]

            },

            options: {

                maintainAspectRatio: false,

                responsive: true,

                plugins: {

                    legend: {
                        display: false
                    }

                },

                scales: {

                    y: {

                        beginAtZero: true,

                        grid: {
                            color: '#253044'
                        }

                    },

                    x: {

                        grid: {
                            display: false
                        }

                    }

                }

            }

        });

    }


    // Website Status Chart

    const statusCanvas = document.getElementById('statusChart');

    if (statusCanvas) {

        new Chart(statusCanvas, {

            type: 'doughnut',

            data: {

                labels: [
                    'Online',
                    'Offline'
                ],

                datasets: [{

                    data: [10, 2],

                    backgroundColor: [
                        '#20c997',
                        '#f06565'
                    ],

                    borderWidth: 0,

                    hoverOffset: 5

                }]

            },

            options: {

                maintainAspectRatio: false,

                responsive: true,

                cutout: '75%',

                plugins: {

                    legend: {
                        display: false
                    }

                }

            }

        });

    }

});