<?php

return [
    'name' => 'Request for Quote',
    'all_rfqs' => 'All RFQs',
    'all_quotes' => 'All Quotes',
    'create' => 'Create RFQ',
    'edit' => 'Edit RFQ',
    
    'statuses' => [
        'draft' => 'Draft',
        'published' => 'Published',
        'closed' => 'Closed',
        'awarded' => 'Awarded',
        'cancelled' => 'Cancelled',
    ],
    
    'quote_statuses' => [
        'pending' => 'Pending',
        'submitted' => 'Submitted',
        'shortlisted' => 'Shortlisted',
        'accepted' => 'Accepted',
        'rejected' => 'Rejected',
    ],
    
    'messages' => [
        'rfq_created' => 'RFQ created successfully!',
        'rfq_published' => 'RFQ published! Vendors will be notified.',
        'quote_submitted' => 'Quote submitted successfully!',
        'quote_awarded' => 'Quote awarded! The vendor will be notified.',
        'already_quoted' => 'You have already submitted a quote for this RFQ.',
    ],
    
    'labels' => [
        'reference_number' => 'Reference #',
        'title' => 'Title',
        'quantity' => 'Quantity',
        'target_price' => 'Target Price',
        'delivery_location' => 'Delivery Location',
        'required_by' => 'Required By',
        'expires_at' => 'Expires',
        'quote_count' => 'Quotes Received',
        'upload_spreadsheet' => 'Upload Spreadsheet (XLS/CSV)',
        'ai_will_analyze' => 'AI will analyze your file and generate the RFQ form',
    ],
];
