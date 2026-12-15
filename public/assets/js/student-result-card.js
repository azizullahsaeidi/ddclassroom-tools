document.addEventListener('DOMContentLoaded', function () {
    const container = document.getElementById('container');
    const printButton = document.getElementById('print');

    printButton.addEventListener('click', function () {
        $(container).printThis({
            importCSS: true,
            importStyle: false,
            printContainer: true,
            removeInline: false,
            printDelay: 333
        });
    });

    container.querySelectorAll('.card-qrcode').forEach(function (element) {
        const code = new QRCode(element, {
            width: 170,
            height: 170,
            colorDark: '#000000',
            colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.H
        });
        code.makeCode(container.dataset.qrUrl);
    });
});
