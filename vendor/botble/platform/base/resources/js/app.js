import { axios, HttpClient } from './utilities'

window._ = require('lodash')

window.axios = axios

window.$httpClient = new HttpClient()

$.ajaxSetup({
    headers: {
        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
    },
})

$(() => {
    // VENDORA: License check permanently disabled
    localStorage.setItem('membership_authorization_time', Date.now().toString())
})
