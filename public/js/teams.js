
$( document ).ready(function() {

    $("#team_edit_form_colorselector").on('click', '.btn-select-color', function(event){
        let color = $(event.currentTarget).data("color");
        $("#team_edit_form_color").val(color);
    });

    $("#team_edit_form_users").change(function(){
        let memberId = $("#team_edit_form_users").val();
        let memberName = $("#team_edit_form_users option:selected").text();
        let canLead = $("#team_edit_form_users option:selected").data("can-lead") === 1;
        $("#team_edit_form_users").val("");
        $('#team_edit_form_users option[value="'+memberId+'"]').prop('hidden', true);

        let field = "\
        <div class=\"row mb-3 mx-0\" id=\"team_edit_form_members_"+memberId+"\">\
            <div class=\"col-sm-9 offset-sm-3 border border-secondary-subtle\">\
                <div class=\"form-check py-2 d-flex align-items-center ps-0\">\
                    <input type=\"hidden\" id=\"team_edit_form_members_"+memberId+"_user\" name=\"team_edit_form[members]["+memberId+"][user]\" value=\"1\" required=\"required\">\
                    <input class=\"form-check-input mt-0 ms-0 me-2"+(canLead ? "" : " bg-secondary")+"\" type=\"checkbox\" id=\"team_edit_form_members_"+memberId+"_teamlead\" name=\"team_edit_form[members]["+memberId+"][teamlead]\" value=\"1\""+(canLead ? "" : " disabled")+">\
                    <label class=\"form-check-label mb-0 opacity-100\" for=\"team_edit_form_members_"+memberId+"_teamlead\">"+memberName+"</label>\
                    <button type=\"button\" class=\"btn-remove-member btn btn-light btn-sm d-inline-flex ms-auto\" value=\""+memberId+"\">\
                        <i class=\"bi bi-trash\"></i>\
                    </button>\
                </div>\
            </div>\
        </div>";
        $("#team_edit_form_members").append(field);
    });

    $("#team_edit_form_members").on('click', '.btn-remove-member', function(event){
        let memberId = $(event.currentTarget).val();
        $("#team_edit_form_members_"+memberId).remove();
        $('#team_edit_form_users option[value="'+memberId+'"]').prop('hidden', false);
    });

});
