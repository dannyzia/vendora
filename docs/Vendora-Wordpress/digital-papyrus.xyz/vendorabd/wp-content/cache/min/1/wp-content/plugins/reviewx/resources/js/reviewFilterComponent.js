function __rvxReviewFilterComponent__(){return{openFilterOptions:!1,openSortOptions:!1,selectFilterByRating:'all',selectFilterByAttachment:'both',selectFilterCount:0,selectSortBy:'newest_first',applyFilterHandler(){const newQuery={}
this.selectFilterCount=0
if(this.selectFilterByAttachment){newQuery.attachment=this.selectFilterByAttachment
if(this.selectFilterByAttachment!=='both'){this.selectFilterCount+=1}}
if(this.selectFilterByRating){newQuery.rating=this.selectFilterByRating
if(this.selectFilterByRating!=='all'){this.selectFilterCount+=1}}
this.storeFrontReviewQuery={...this.storeFrontReviewQuery,cursor:'',...newQuery}
this.isFiltering=!0
this.fetchReviews({query:this.storeFrontReviewQuery,productId:this.rvxAttributes?.product?.id})
this.openFilterOptions=!1},filterResetHandler(){this.selectFilterByRating='all';this.selectFilterByAttachment='both';this.selectSortBy='newest_first';const newQuery={attachment:this.selectFilterByAttachment,rating:this.selectFilterByRating,sortBy:this.selectSortBy};this.storeFrontReviewQuery={...this.storeFrontReviewQuery,cursor:'',...newQuery};this.selectFilterCount=0
this.isFiltering=!1
this.fetchReviews({query:this.storeFrontReviewQuery,productId:this.rvxAttributes?.product?.id});this.openFilterOptions=!1},init(){this.$watch('selectSortBy',(newValue,oldValue)=>{if(newValue!==oldValue){if(this.fetchReviewsIsLoading)return;this.storeFrontReviewQuery={...this.storeFrontReviewQuery,cursor:'',sortBy:newValue}
this.fetchReviews({query:this.storeFrontReviewQuery,productId:this.rvxAttributes?.product?.id})
this.openSortOptions=!1}})},}}