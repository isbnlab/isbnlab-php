# # BookBatchRequest

## Properties

Name | Type | Description | Notes
------------ | ------------- | ------------- | -------------
**isbns** | **string[]** | ISBN-10s or ISBN-13s, hyphens allowed. Up to 25 on Standard, 100 on Pro and 500 on Business; the API refuses more with a 400. |
**include** | **string[]** | Fields left out by default. Add \&quot;otherEditions\&quot; to get each book&#39;s other editions (Pro and above). | [optional]

[[Back to Model list]](../../README.md#models) [[Back to API list]](../../README.md#endpoints) [[Back to README]](../../README.md)
