
jQuery( function($) {
    $( '.yith-wcact-datetimepicker' ).each( function( i ) {
        $( this ).datetimepicker( {
            minDate: yith_wcact_data.min_date,
            dateFormat: 'yy-mm-dd',
            timeFormat: 'HH:mm:ss',
            showSecond: false,
            showMillisec: false,
            showMicrosec: false,
            controlType: 'select',
            beforeShow: function ( input, instance ) {
              instance.dpDiv.addClass( 'yith-plugin-fw-datepicker-div yith-wcact-date-time-picker-div' );
            },
            onClose: function ( selectedDate, instance ) {
              instance.dpDiv.removeClass( 'yith-plugin-fw-datepicker-div yith-wcact-date-time-picker-div' );
            }
        } );
    } );
});
